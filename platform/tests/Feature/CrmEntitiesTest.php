<?php

namespace Tests\Feature;

use App\Filament\Crm\RelationManagers\CommunicationsRelationManager;
use App\Filament\Resources\Contacts\Pages\ViewContact;
use App\Filament\Resources\CrmProjects\Pages\ViewCrmProject;
use App\Filament\Resources\Leads\Pages\ViewLead;
use App\Filament\Resources\Opportunities\Pages\ViewOpportunity;
use App\Models\Communication;
use App\Models\Company;
use App\Models\Contact;
use App\Models\CrmProject;
use App\Models\Lead;
use App\Models\LeadFile;
use App\Models\LeadTask;
use App\Models\Opportunity;
use App\Models\User;
use App\Support\CrmLink;
use Database\Seeders\CompanySettingsSeeder;
use Database\Seeders\LanguageSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class CrmEntitiesTest extends TestCase
{
    use RefreshDatabase;

    protected User $sales;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->seed([LanguageSeeder::class, RoleSeeder::class, CompanySettingsSeeder::class]);
        $this->sales = User::factory()->create(['name' => 'Ana Vânzări']);
        $this->sales->assignRole('sales');
    }

    private function lead(array $over = []): Lead
    {
        return Lead::create(array_merge(['type' => 'quote', 'name' => 'Ion Pop', 'email' => 'Ion@Example.com', 'phone' => '0744 000 111',
            'products' => ['pvc_windows'], 'city' => 'Reghin', 'county' => 'Mureș', 'ip_hash' => str_repeat('a', 64)], $over));
    }

    public function test_requests_from_the_same_person_land_on_one_contact_and_company(): void
    {
        $a = $this->lead(['company' => 'Delta Construct S.R.L.', 'client_type' => 'builder', 'assigned_to' => $this->sales->id]);
        $b = $this->lead(['email' => 'alt@example.com', 'phone' => '+40 744 000 111', 'company' => 'DELTA CONSTRUCT SRL']); // same phone, same firm
        $c = $this->lead(['email' => 'ion@example.com', 'phone' => null, 'company' => null, 'marketing_consent_at' => now(), 'marketing_consent_text' => 'Da']);
        $other = $this->lead(['name' => 'Maria', 'email' => 'maria@example.com', 'phone' => '0755 111 222', 'company' => null]);

        $this->assertSame(2, Contact::count());
        $this->assertSame(1, Company::count());
        $contact = $a->fresh()->contact;
        $this->assertSame([$contact->id, $contact->id, $contact->id], [$a->fresh()->contact_id, $b->fresh()->contact_id, $c->fresh()->contact_id]);
        $this->assertNotSame($contact->id, $other->fresh()->contact_id);
        $this->assertSame('ion@example.com', $contact->email);
        $this->assertSame('builder', Company::sole()->kind);
        $this->assertSame(Company::sole()->id, $contact->company_id);
        $this->assertSame(Company::sole()->id, $c->fresh()->company_id);   // firm follows the person
        $this->assertSame($this->sales->id, $b->fresh()->assigned_to);     // returning client → same salesperson
        $this->assertNotNull($contact->fresh()->marketing_consent_at);    // newest consent recorded on the person
        $this->assertSame(3, $contact->leads()->count());

        $this->assertSame('delta construct', CrmLink::companyKey('Delta Construct S.R.L.'));
        $this->assertSame('0744000111', CrmLink::phoneKey('0040 744 000 111'));
        $this->assertNull(CrmLink::phoneKey('123'));
    }

    public function test_spam_does_not_leave_a_contact_and_link_command_is_idempotent(): void
    {
        $spam = $this->lead(['email' => 'bot@example.com', 'phone' => null]);
        $this->assertSame(1, Contact::count());
        $spam->setStatus('spam', $this->sales);
        $this->assertSame(0, Contact::withTrashed()->count());
        $this->assertNull($spam->fresh()->contact_id);

        Lead::withoutEvents(fn () => Lead::create(['type' => 'contact', 'name' => 'Vechi', 'email' => 'vechi@example.com', 'message' => 'x', 'reference' => 'FP-2026-99999']));
        $this->artisan('fp:crm-link')->expectsOutput('Solicitări legate: 1')->assertSuccessful();
        $this->artisan('fp:crm-link')->expectsOutput('Solicitări legate: 0')->assertSuccessful();
        $this->assertSame(1, Contact::count());
    }

    public function test_communications_are_logged_on_every_related_record_and_count_as_first_answer(): void
    {
        $lead = $this->lead(['company' => 'Delta SRL']);
        $this->actingAs($this->sales);
        Livewire::test(ViewLead::class, ['record' => $lead->getRouteKey()])
            ->callAction('communication', ['channel' => 'call', 'direction' => 'out', 'occurred_at' => now()->toDateTimeString(),
                'subject' => 'Prima discuție', 'summary' => 'Vrea profile Salamander, revine cu planurile.'])
            ->assertHasNoActionErrors();
        $c = Communication::sole();
        $lead->refresh();
        $this->assertSame([$lead->id, $lead->contact_id, $lead->company_id, $this->sales->id], [$c->lead_id, $c->contact_id, $c->company_id, $c->user_id]);
        $this->assertSame('contacted', $lead->status);
        $this->assertNotNull($lead->first_contacted_at);
        $this->assertSame(1, $lead->contact->communications()->count());
        $this->assertSame(1, $lead->companyRecord->communications()->count());

        Livewire::test(CommunicationsRelationManager::class, ['ownerRecord' => $lead->contact, 'pageClass' => ViewContact::class])
            ->assertCanSeeTableRecords([$c])->assertSee('Prima discuție');
    }

    public function test_project_is_created_from_a_signed_request_and_moves_the_pipeline(): void
    {
        $lead = $this->lead(['estimated_value' => 42000]);
        $lead->setStatus('negotiation', $this->sales);
        $this->actingAs($this->sales);
        Livewire::test(ViewLead::class, ['record' => $lead->getRouteKey()])
            ->mountAction('project')->fillForm(['name' => 'Casa Pop – Reghin', 'value' => 45000, 'mark_contract' => true])->callMountedAction()
            ->assertHasNoActionErrors();
        $p = CrmProject::sole();
        $this->assertMatchesRegularExpression('/^PR-\d{4}-\d{4}$/', $p->reference);
        $this->assertSame(['Casa Pop – Reghin', '45000.00', $lead->contact_id, 'contract'], [$p->name, $p->value, $p->contact_id, $lead->fresh()->status]);

        Livewire::test(ViewCrmProject::class, ['record' => $p->getRouteKey()])
            ->callAction('status', ['status' => 'installation'])->assertHasNoActionErrors();
        $this->assertSame('installation', $lead->fresh()->status);
        Livewire::test(ViewCrmProject::class, ['record' => $p->getRouteKey()])->callAction('status', ['status' => 'completed']);
        $this->assertNotNull($p->fresh()->completed_on);
        $this->assertSame('completed', $lead->fresh()->status);
    }

    public function test_b2b_opportunity_stages_probability_and_won_project(): void
    {
        $firm = Company::create(['name' => 'Arhitect Studio', 'kind' => 'architect']);
        $o = Opportunity::create(['title' => 'Bloc P+4 – aluminiu', 'company_id' => $firm->id, 'value' => 300000]);
        $this->assertSame([10, 30000.0], [$o->probability, $o->weighted()]);
        $o->update(['stage' => 'proposal']);
        $this->assertSame(60, $o->probability);
        $o->update(['stage' => 'negotiation', 'probability' => 70]);   // the team's own estimate is kept
        $this->assertSame(70, $o->probability);

        $this->actingAs($this->sales);
        Livewire::test(ViewOpportunity::class, ['record' => $o->getRouteKey()])
            ->mountAction('stage')->fillForm(['stage' => 'won', 'project' => true])->callMountedAction()->assertHasNoActionErrors();
        $o->refresh();
        $this->assertSame([100, true], [$o->probability, (bool) $o->closed_at]);
        $this->assertSame($firm->id, $o->projects()->sole()->company_id);

        $lost = Opportunity::create(['title' => 'Licitație școală', 'company_id' => $firm->id, 'stage' => 'lost']);
        $this->assertSame(['other', 0], [$lost->lost_reason, $lost->probability]);
    }

    public function test_tasks_follow_their_record_and_name_it(): void
    {
        $lead = $this->lead();
        $o = Opportunity::create(['title' => 'Acord-cadru', 'contact_id' => $lead->contact_id]);
        $t = LeadTask::create(['opportunity_id' => $o->id, 'type' => 'meeting', 'title' => 'Prezentare', 'due_at' => now()->addDay(), 'assigned_to' => $this->sales->id]);
        $this->assertSame($lead->contact_id, $t->contact_id);
        $this->assertSame('Acord-cadru', $t->about()[0]);
        $this->assertSame(1, $lead->contact->tasks()->count());
    }

    public function test_screens_render_and_read_only_users_cannot_change(): void
    {
        $lead = $this->lead(['company' => 'Delta SRL']);
        $o = Opportunity::create(['title' => 'Acord-cadru', 'company_id' => $lead->company_id]);
        $p = CrmProject::fromLead($lead);
        Communication::create(['channel' => 'email', 'summary' => 'Ofertă trimisă', 'lead_id' => $lead->id]);
        $this->actingAs($this->sales);
        foreach (['contacte', 'companii', 'oportunitati', 'proiecte', 'comunicari', 'contacte/'.$lead->contact_id,
            'companii/'.$lead->company_id, 'oportunitati/'.$o->id, 'proiecte/'.$p->id, 'leads/'.$lead->id] as $path) {
            $this->get('/admin/'.$path)->assertOk();
        }
        $this->get('/admin/contacte/'.$lead->contact_id)->assertSee('Ion Pop')->assertSee('Delta SRL');

        $viewer = User::factory()->create();
        $viewer->assignRole('marketing'); // crm.view only
        $this->actingAs($viewer);
        $this->get('/admin/contacte/'.$lead->contact_id)->assertOk();
        $this->assertFalse($viewer->can('update', $lead->contact));
        $this->assertFalse($viewer->can('create', Opportunity::class));
        $this->assertFalse($this->sales->can('forceDelete', $lead->contact)); // GDPR erasure: admins only
    }

    public function test_calendar_shows_the_month_and_ticks_tasks_off(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-08 09:00', 'Europe/Bucharest'));
        $lead = $this->lead();
        $mine = LeadTask::create(['lead_id' => $lead->id, 'type' => 'measurement', 'title' => 'Măsurători Reghin', 'assigned_to' => $this->sales->id,
            'due_at' => \Carbon\Carbon::parse('2026-12-10 23:30', 'Europe/Bucharest')->utc()]); // late evening: still the 10th locally
        $other = User::factory()->create();
        LeadTask::create(['type' => 'call', 'title' => 'Sună furnizor', 'assigned_to' => $other->id, 'due_at' => now()->addDay()]);
        CrmProject::create(['name' => 'Casa Pop', 'installation_on' => '2026-12-15', 'assigned_to' => $this->sales->id]);

        $this->actingAs($this->sales);
        $c = Livewire::test(\App\Filament\Pages\Calendar::class)
            ->assertSee('Decembrie 2026')->assertSee('Măsurători Reghin')->assertSee('Casa Pop')->assertDontSee('Sună furnizor');
        $day = collect($c->instance()->getWeeks())->flatten(1)->first(fn ($d) => $d['date']->toDateString() === '2026-12-10');
        $this->assertSame(['Măsurători Reghin'], $day['tasks']->pluck('title')->all());
        $c->set('owner', '')->assertSee('Sună furnizor')
            ->set('appointments', true)->assertDontSee('Sună furnizor')
            ->call('toggleDone', $mine->id);
        $this->assertNotNull($mine->fresh()->done_at);
        $c->call('shift', 1)->assertSee('Ianuarie 2027')->assertDontSee('Măsurători Reghin');
        $this->get('/admin/calendar')->assertOk();
    }

    public function test_reports_include_b2b_pipeline_and_projects(): void
    {
        $firm = Company::create(['name' => 'Dev Imobiliar', 'kind' => 'developer']);
        Opportunity::create(['title' => 'A', 'company_id' => $firm->id, 'stage' => 'proposal', 'value' => 100000]);
        Opportunity::create(['title' => 'B', 'company_id' => $firm->id, 'stage' => 'won', 'value' => 50000]);
        CrmProject::create(['name' => 'P', 'status' => 'production', 'value' => 50000]);
        [$from, $to] = \App\Support\CrmReport::period('30');
        $b = (new \App\Support\CrmReport($from, $to))->b2b();
        $this->assertSame([1, 100000.0, 60000.0, 1, 50000.0, 1], [$b['open_count'], $b['open_value'], $b['open_weighted'], $b['won'], $b['won_value'], $b['projects_active']]);
    }

    public function test_retention_erases_orphan_and_trashed_contacts_only(): void
    {
        $old = Contact::create(['name' => 'Fără nimic', 'email' => 'old@example.com']);
        $trashed = Contact::create(['name' => 'La coș', 'email' => 'trash@example.com']);
        $kept = $this->lead()->contact;                                   // still has a request
        $partner = Contact::create(['name' => 'Arhitect', 'email' => 'arh@example.com']);
        Opportunity::create(['title' => 'Prescriere', 'contact_id' => $partner->id]);
        $trashed->delete();
        Contact::withTrashed()->whereKey([$old->id, $partner->id, $kept->id])->update(['updated_at' => now()->subMonths(25)]);
        Contact::withTrashed()->whereKey($trashed->id)->update(['deleted_at' => now()->subDays(31)]);

        $this->artisan('fp:prune-leads')->assertSuccessful();
        $this->assertEqualsCanonicalizing([$kept->id, $partner->id], Contact::withTrashed()->pluck('id')->all());
    }

    public function test_gdpr_erasure_of_a_contact_removes_requests_files_and_history(): void
    {
        Storage::fake('private');
        $lead = $this->lead();
        Storage::disk('private')->put('leads/x.pdf', 'plan');
        LeadFile::create(['lead_id' => $lead->id, 'path' => 'leads/x.pdf', 'original_name' => 'plan.pdf', 'mime' => 'application/pdf', 'size' => 4]);
        Communication::create(['channel' => 'call', 'summary' => 'x', 'contact_id' => $lead->contact_id]);
        $p = CrmProject::fromLead($lead);

        $lead->contact->forceDelete();
        $this->assertSame(0, Lead::withTrashed()->count());
        $this->assertSame(0, Communication::count());
        Storage::disk('private')->assertMissing('leads/x.pdf');
        $this->assertNull($p->fresh()->contact_id); // the project (business record) stays, without the person
    }
}
