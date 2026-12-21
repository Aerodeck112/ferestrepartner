<?php

namespace Tests\Feature;

use App\Filament\Resources\Contacts\Pages\ManageContacts;
use App\Filament\Resources\Leads\Pages\ListLeads;
use App\Models\Contact;
use App\Models\Lead;
use App\Models\User;
use Database\Seeders\CompanySettingsSeeder;
use Database\Seeders\LanguageSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Tests\TestCase;

class SpamPanelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->seed([LanguageSeeder::class, RoleSeeder::class, CompanySettingsSeeder::class]);
    }

    private function user(string $role): User
    {
        $u = User::factory()->create(['is_active' => true]);
        $u->assignRole($role);

        return $u;
    }

    private function lead(string $email, string $name = 'Client'): Lead
    {
        return Lead::create(['type' => 'contact', 'status' => 'new', 'locale' => 'ro', 'name' => $name, 'email' => $email, 'message' => 'Mesaj', 'consent_at' => now()]);
    }

    public function test_spam_has_its_own_tab_and_is_marked_and_restored_from_the_list(): void
    {
        $this->actingAs($u = $this->user('sales'));
        $real = $this->lead('maria@example.com', 'Maria');
        $junk = $this->lead('seo@example.net', 'SEO offers');
        $this->assertNotNull($junk->fresh()->contact_id);

        Livewire::test(ListLeads::class)->callTableAction('spam', $junk)->assertHasNoTableActionErrors();
        $this->assertSame('spam', $junk->fresh()->status);
        $this->assertNull($junk->fresh()->contact_id);                       // its contact went with it
        $this->assertSame(['maria@example.com'], Contact::pluck('email')->all());

        Livewire::test(ListLeads::class)->assertCanSeeTableRecords([$real])->assertCanNotSeeTableRecords([$junk]);
        Livewire::test(ListLeads::class)->set('activeTab', 'spam')->assertCanSeeTableRecords([$junk])->assertCanNotSeeTableRecords([$real])
            ->callTableAction('notSpam', $junk);
        $this->assertSame('new', $junk->fresh()->status);
        $this->assertNotNull($junk->fresh()->contact_id);
    }

    public function test_all_spam_is_deleted_in_one_go(): void
    {
        $this->lead('a@example.net')->setStatus('spam');
        $this->lead('b@example.net')->setStatus('spam');
        $keep = $this->lead('maria@example.com');

        // the sales team sends it to the bin
        $this->actingAs($this->user('sales'));
        Livewire::test(ListLeads::class)->set('activeTab', 'spam')->callAction('emptySpam');
        $this->assertSame(0, Lead::where('status', 'spam')->count());
        $this->assertSame(2, Lead::onlyTrashed()->count());

        // an admin erases it for good
        Lead::onlyTrashed()->restore();
        $this->actingAs($this->user('admin'));
        Livewire::test(ListLeads::class)->set('activeTab', 'spam')->callAction('emptySpam');
        $this->assertSame([$keep->id], Lead::withTrashed()->pluck('id')->all());

        Livewire::test(ListLeads::class)->set('activeTab', 'all')->assertActionHidden('emptySpam');
    }

    public function test_contacts_are_deleted_as_spam_with_their_requests(): void
    {
        $this->actingAs($this->user('sales'));
        $junk = $this->lead('spam@example.net', 'Spammer');
        $real = $this->lead('maria@example.com', 'Maria');
        $spammer = $junk->fresh()->contact;

        Livewire::test(ManageContacts::class)->callTableBulkAction('spam', [$spammer->id])->assertHasNoTableBulkActionErrors();
        $this->assertSame('spam', $junk->fresh()->status);
        $this->assertNull(Contact::withTrashed()->find($spammer->id));
        $this->assertSame('new', $real->fresh()->status);
        $this->assertNotNull($real->fresh()->contact);
    }
}
