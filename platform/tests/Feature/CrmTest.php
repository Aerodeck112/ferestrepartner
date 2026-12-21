<?php

namespace Tests\Feature;

use App\Filament\Pages\Kanban;
use App\Filament\Pages\Reports;
use App\Jobs\SendLeadMail;
use App\Mail\CrmAlerts;
use App\Models\Lead;
use App\Models\LeadTask;
use App\Models\User;
use App\Support\CrmReport;
use App\Support\LeadExport;
use Carbon\CarbonImmutable;
use Database\Seeders\CompanySettingsSeeder;
use Database\Seeders\LanguageSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\TestCase;

class CrmTest extends TestCase
{
    use RefreshDatabase;

    protected User $boss;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->seed([LanguageSeeder::class, RoleSeeder::class, CompanySettingsSeeder::class]);
        $this->boss = User::factory()->create(['name' => 'Ana Vânzări']);
        $this->boss->assignRole('sales');
    }

    private function lead(array $over = []): Lead
    {
        return Lead::create(array_merge(['type' => 'quote', 'name' => 'Client Test', 'email' => 'c@example.com', 'phone' => '0744000000',
            'products' => ['pvc_windows'], 'openings' => 4, 'city' => 'Reghin', 'county' => 'Mureș', 'ip_hash' => str_repeat('a', 64)], $over));
    }

    public function test_pipeline_stages_record_response_time_closing_and_loss_reason(): void
    {
        $l = $this->lead();
        $this->assertSame('new', $l->status);
        $this->assertNotNull($l->stage_changed_at);

        $l->setStatus('measurement', $this->boss);        // skipping "contacted" still counts as the first answer
        $this->assertNotNull($l->first_contacted_at);
        $this->assertNull($l->closed_at);
        $first = $l->first_contacted_at;

        $l->setStatus('lost', $this->boss, 'a ales PVC mai ieftin', 'price');
        $this->assertSame('price', $l->lost_reason);
        $this->assertNotNull($l->closed_at);
        $this->assertEquals($first, $l->first_contacted_at);
        $this->assertSame(['from' => 'measurement', 'to' => 'lost', 'reason' => 'price'], $l->activities()->first()->meta);

        $l->setStatus('contract', $this->boss);           // reopened deal: loss reason cleared
        $this->assertNull($l->lost_reason);
        $this->assertNull($l->closed_at);
        $l->setStatus('bogus', $this->boss);              // unknown stages are ignored
        $this->assertSame('contract', $l->fresh()->status);
    }

    public function test_score_is_explained_and_follows_the_data(): void
    {
        $cfg = $this->lead(['type' => 'configurator', 'products' => null, 'openings' => null, 'client_type' => 'architect', 'timeline' => 'asap',
            'items' => [['kind' => 'window', 'qty' => 12]], 'services' => ['installation']]);
        $plain = $this->lead(['type' => 'contact', 'products' => null, 'openings' => null, 'phone' => null, 'county' => 'Cluj', 'city' => 'Cluj']);
        $this->assertGreaterThan($plain->score, $cfg->score);
        $this->assertContains('Client firmă / profesionist', array_column($cfg->score_reasons, 1));
        $this->assertSame($cfg->score, array_sum(array_column($cfg->score_reasons, 0)));

        $before = $plain->score;
        $plain->update(['estimated_value' => 60000]);
        $this->assertSame($before + 10, $plain->score);
        $this->assertLessThanOrEqual(100, $cfg->score);
    }

    public function test_alerts_for_tasks_uncontacted_requests_and_unanswered_offers(): void
    {
        Mail::fake();
        Carbon::setTestNow(CarbonImmutable::parse('2026-12-09 10:00', 'Europe/Bucharest'));
        $fresh = $this->lead(['name' => 'Recent']);
        $old = $this->lead(['name' => 'Uitat']);
        $old->forceFill(['created_at' => now()->subHours(6)])->saveQuietly();
        $offer = $this->lead(['name' => 'Ofertat', 'assigned_to' => $this->boss->id]);
        $offer->setStatus('offer_sent', $this->boss);
        $offer->forceFill(['stage_changed_at' => now()->subDays(8)])->saveQuietly();
        $offer->activities()->update(['created_at' => now()->subDays(8)]);
        $task = LeadTask::create(['lead_id' => $fresh->id, 'assigned_to' => $this->boss->id, 'type' => 'call', 'title' => 'Sună: Recent', 'due_at' => now()->addMinutes(10)]);
        LeadTask::create(['assigned_to' => $this->boss->id, 'type' => 'call', 'title' => 'Mâine', 'due_at' => now()->addDay()]);

        $this->artisan('fp:crm-alerts')->assertSuccessful();

        $titles = $this->boss->notifications()->get()->map(fn ($n) => $n->data['title'])->all();
        $this->assertContains('În curând: Sună: Recent', $titles);
        $this->assertContains('Necontactată: Uitat', $titles);       // nobody assigned -> CRM managers
        $this->assertContains('Ofertă fără răspuns: Ofertat', $titles);
        $this->assertNotContains('Necontactată: Recent', $titles);
        $this->assertCount(3, $titles);
        Mail::assertQueued(CrmAlerts::class, fn ($m) => $m->hasTo($this->boss->email)
            && count($m->groups['tasks']) === 1 && count($m->groups['uncontacted']) === 1 && count($m->groups['offers']) === 1);
        $this->assertNotNull($task->fresh()->reminded_at);

        // same run again: nothing repeats; a call logged on the offer stops its alert for good
        $this->artisan('fp:crm-alerts')->expectsOutput('Nimic de semnalat.');
        Carbon::setTestNow(now()->addDay()->addHour());
        $offer->activities()->create(['type' => 'call', 'body' => 'a cerut o săptămână']);
        $this->artisan('fp:crm-alerts')->assertSuccessful();
        $this->assertSame(1, $this->boss->notifications()->where('data->title', 'Ofertă fără răspuns: Ofertat')->count());

        // at night only task reminders go out
        Carbon::setTestNow(CarbonImmutable::parse('2026-12-11 23:30', 'Europe/Bucharest'));
        $this->artisan('fp:crm-alerts')->expectsOutput('Nimic de semnalat.');
        Carbon::setTestNow();
    }

    public function test_a_failing_mail_server_never_loses_the_request_and_is_retried(): void
    {
        Queue::fake([SendLeadMail::class]);
        Mail::extend('broken', fn () => new class extends AbstractTransport
        {
            protected function doSend(SentMessage $message): void
            {
                throw new \RuntimeException('SMTP indisponibil');
            }

            public function __toString(): string
            {
                return 'broken://';
            }
        });
        config(['mail.mailers.broken' => ['transport' => 'broken'], 'mail.default' => 'broken']);
        $this->withoutExceptionHandling();

        $this->postJson('http://localhost/formular/contact', ['name' => 'Ion', 'email' => 'ion@example.com', 'message' => 'Salut',
            'privacy' => '1', 'locale' => 'ro', ...$this->human(), 'ts' => Crypt::encryptString((string) (time() - 30))])->assertOk();

        $lead = Lead::sole();
        $this->assertStringContainsString('se reîncearcă automat', $lead->activities()->pluck('body')->implode(' '));
        Queue::assertPushed(SendLeadMail::class, 2);
        Queue::assertPushed(SendLeadMail::class, fn ($j) => $j->kind === 'confirmation' && $j->to === ['ion@example.com']);

        (new SendLeadMail($lead->id, 'notification', ['office@ferestrepartner.ro']))->failed(new \RuntimeException('SMTP indisponibil'));
        $this->assertStringContainsString('NU a putut fi trimis', $lead->activities()->latest('id')->value('body'));
    }

    public function test_kanban_moves_cards_and_asks_why_a_deal_was_lost(): void
    {
        $a = $this->lead(['name' => 'Alfa']);
        $b = $this->lead(['name' => 'Beta']);
        $this->actingAs($this->boss)->get('/admin/kanban')->assertOk()->assertSee('Alfa')->assertSee('Lead nou');

        Livewire::actingAs($this->boss)->test(Kanban::class)
            ->call('move', $b->id, 'contacted', [$b->id])
            ->assertHasNoErrors()
            ->call('move', $a->id, 'lost')
            ->assertActionMounted('lose')
            ->fillForm(['lost_reason' => 'competitor'])
            ->callMountedAction();

        $this->assertSame('contacted', $b->fresh()->status);
        $this->assertSame(['lost', 'competitor'], [$a->fresh()->status, $a->fresh()->lost_reason]);

        $viewer = User::factory()->create();
        $viewer->assignRole('marketing'); // crm.view only
        Livewire::actingAs($viewer)->test(Kanban::class)->call('move', $b->id, 'offer_sent')->assertForbidden();
        $this->assertSame('contacted', $b->fresh()->status);
    }

    public function test_reports_and_exports(): void
    {
        $won = $this->lead(['name' => 'Câștigat', 'estimated_value' => 30000, 'utm' => ['utm_source' => 'Google', 'utm_medium' => 'cpc']]);
        $won->setStatus('contract', $this->boss);
        $lost = $this->lead(['name' => 'Pierdut', 'county' => 'jud. Cluj', 'country' => 'RO']);
        $lost->setStatus('lost', $this->boss, null, 'price');
        $this->lead(['name' => 'Spam'])->setStatus('spam', $this->boss);
        $this->lead(['type' => 'configurator', 'name' => 'Ext', 'country' => 'AT', 'county' => null, 'products' => null,
            'items' => [['kind' => 'sliding_door', 'material' => 'alu', 'qty' => 1], ['kind' => 'window', 'material' => 'alu', 'qty' => 3]]]);

        $r = new CrmReport(...CrmReport::period('30'));
        $k = $r->kpis();
        $this->assertSame([3, 1, 1, 33.3, 30000.0], [$k['total'], $k['won'], $k['lost'], $k['conversion'], $k['won_value']]);
        $this->assertSame(['jud. Mureș', 'jud. Cluj', 'Austria'], array_column($r->byCounty(), 'label'));
        $this->assertContains('google / cpc', array_column($r->bySource(), 'label'));
        $products = collect($r->byProduct())->pluck('count', 'label');
        $this->assertSame([2, 1, 1], [$products['Ferestre PVC'], $products['Ferestre aluminiu'], $products['Uși culisante']]);
        $this->assertSame([['label' => 'Preț', 'count' => 1, 'share' => 100.0]], $r->byLostReason());

        $this->actingAs($this->boss)->get('/admin/rapoarte')->assertOk()->assertSee('33,3 %')->assertSee('Austria');
        $this->actingAs($this->boss)->get('/admin/sarcini')->assertOk();
        $this->actingAs($this->boss)->get('/admin')->assertOk();
        Livewire::actingAs($this->boss)->test(\App\Filament\Widgets\LeadsNeedingAttention::class)->assertSee('Totul e la zi');
        Lead::where('name', 'Ext')->update(['created_at' => now()->subDay()]);
        Livewire::actingAs($this->boss)->test(\App\Filament\Widgets\LeadsNeedingAttention::class)->assertSee('Necontactată')->assertSee('Ext');

        $xlsx = LeadExport::download(Lead::query());
        ob_start();
        $xlsx->sendContent();
        $bin = ob_get_clean();
        $this->assertStringStartsWith('PK', $bin); // zip container
        $path = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($path, $bin);
        $zip = new \ZipArchive;
        $zip->open($path);
        $strings = $zip->getFromName('xl/sharedStrings.xml').$zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('Câștigat', $strings);
        $this->assertStringContainsString('Contract semnat', $strings);
        $this->assertStringContainsString('google / cpc', $strings);
        unlink($path);

        $csv = LeadExport::download(Lead::query(), 'csv');
        ob_start();
        $csv->sendContent();
        $this->assertStringContainsString('Motivul pierderii', ob_get_clean());

        Livewire::actingAs($this->boss)->test(Reports::class)->set('period', 'year')->assertOk()->call('download')->assertFileDownloaded();
    }
}
