<?php

namespace Tests\Feature;

use App\Filament\Resources\JobApplications\JobApplicationResource;
use App\Mail\JobApplicationReceived;
use App\Models\JobApplication;
use App\Models\Page;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\CompanySettingsSeeder;
use Database\Seeders\LanguageSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CareersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->seed([LanguageSeeder::class, RoleSeeder::class, CompanySettingsSeeder::class]);
        // the page is created by its migration; RefreshDatabase ran it before the languages existed, so make sure it is there
        if (! Page::where('template', 'careers')->exists()) {
            (require database_path('migrations/2026_12_19_090000_job_applications.php'))->seedPage();
        }
        Storage::fake('private');
        Mail::fake();
    }

    protected function form(array $over = []): array
    {
        return array_merge(['name' => 'Ion Popescu', 'phone' => '0740 123 456', 'email' => 'ion@example.ro', 'city' => 'Reghin',
            'experience' => '1-3', 'message' => 'Am lucrat la montaj ferestre.', 'privacy' => '1', 'locale' => 'ro',
            ...$this->human(), 'ts' => Crypt::encryptString((string) (time() - 30))], $over);
    }

    public function test_the_page_shows_the_job_the_form_and_a_job_posting_without_invented_terms(): void
    {
        $html = $this->get('http://localhost/cariera/?x=1')->assertOk()->getContent();   // (the test client drops a bare trailing slash)
        $this->assertStringContainsString('Angajăm montator tâmplărie PVC și aluminiu', $html);
        $this->assertStringContainsString('action="'.route('career.apply').'"', $html);
        $this->assertStringContainsString('name="cv"', $html);
        $this->assertStringContainsString('"@type":"JobPosting"', $html);
        $this->assertStringNotContainsString('baseSalary', $html);
        $this->assertStringNotContainsString('employmentType', $html);
        // linked from every page's footer
        $this->assertStringContainsString('/cariera/', $this->get('http://localhost/?x=1')->getContent());
    }

    public function test_the_hiring_poster_is_shown_and_the_page_is_in_the_top_menu(): void
    {
        $html = $this->get('http://localhost/cariera/?x=1')->getContent();
        $this->assertStringNotContainsString('careers-poster', $html);   // no poster uploaded: nothing empty is shown
        $this->assertMatchesRegularExpression('#class="nav__link" href="[^"]*/cariera/"\s+aria-current="page"#', $html);

        \App\Models\Media::create(['disk' => 'media', 'path' => 'cariera/afis.jpg', 'folder' => 'cariera', 'original_name' => 'afis.jpg',
            'mime' => 'image/jpeg', 'size' => 1, 'width' => 1200, 'height' => 1200, 'alt' => ['ro' => 'Afiș: Căutăm coleg! Montator tâmplărie PVC']]);
        $html = $this->get('http://localhost/cariera/?x=2')->getContent();
        $this->assertStringContainsString('class="careers-poster"', $html);
        $this->assertStringContainsString('alt="Afiș: Căutăm coleg! Montator tâmplărie PVC"', $html);
        // the menu link is on every page, not only on the careers page
        $this->assertMatchesRegularExpression('#class="nav__link" href="[^"]*/cariera/"#', $this->get('http://localhost/?x=1')->getContent());
    }

    public function test_an_application_is_saved_with_its_cv_and_the_office_is_told(): void
    {
        Setting::put('leads', 'notify_emails', 'birou@example.ro');
        $cv = UploadedFile::fake()->create('CV Ion.pdf', 300, 'application/pdf');
        $this->from('/cariera/')->post(route('career.apply'), $this->form(['cv' => $cv]))
            ->assertRedirect('/cariera#aplica')->assertSessionHas('job_sent');

        $a = JobApplication::sole();
        $this->assertSame('Angajăm montator tâmplărie PVC și aluminiu', $a->position);
        $this->assertSame('new', $a->status);
        $this->assertSame('CV Ion.pdf', $a->cv_name);
        Storage::disk('private')->assertExists($a->cv_path);
        $this->assertStringContainsString('12 luni', $a->consent_text);
        Mail::assertSent(JobApplicationReceived::class, fn ($m) => $m->hasTo('birou@example.ro'));

        // the success message replaces the form
        $this->withSession(['job_sent' => true])->get('http://localhost/cariera/?x=1')->assertSee('Am primit aplicarea ta');
    }

    public function test_bad_or_robot_applications_are_not_saved(): void
    {
        $this->from('/cariera/')->post(route('career.apply'), $this->form(['phone' => '', 'privacy' => null]))
            ->assertRedirect('/cariera#aplica')->assertSessionHasErrors(['phone', 'privacy']);
        $this->from('/cariera/')->post(route('career.apply'), $this->form(['cv' => UploadedFile::fake()->create('x.exe', 10)]))
            ->assertSessionHasErrors('cv');
        $this->from('/cariera/')->post(route('career.apply'), $this->form([...$this->human(), 'ts' => Crypt::encryptString((string) time())]))
            ->assertSessionHasErrors('form');
        $this->from('/cariera/')->post(route('career.apply'), $this->form(['website' => 'http://spam']))->assertSessionHas('job_sent');
        $this->postJson(route('career.apply'), $this->form(['experience' => 'x']))->assertStatus(422)->assertJsonValidationErrors('experience');
        $this->assertSame(0, JobApplication::count());
        Mail::assertNothingSent();
    }

    public function test_the_cv_is_private_and_old_applications_are_erased(): void
    {
        $this->from('/cariera/')->post(route('career.apply'), $this->form(['cv' => UploadedFile::fake()->create('cv.pdf', 20, 'application/pdf')]));
        $a = JobApplication::sole();

        $this->get(route('career.cv', $a))->assertRedirect();               // guests are sent to sign in
        $editor = User::factory()->create();
        $editor->assignRole('editor');
        $this->actingAs($editor)->get(route('career.cv', $a))->assertForbidden();
        $sales = User::factory()->create();
        $sales->assignRole('sales');
        $this->actingAs($sales)->get(route('career.cv', $a))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->actingAs($sales)->get(JobApplicationResource::getUrl('index', panel: 'admin'))->assertOk()->assertSee('Ion Popescu');
        $this->actingAs($sales)->get(JobApplicationResource::getUrl('view', ['record' => $a], panel: 'admin'))->assertOk()->assertSee('Reghin');

        $path = $a->cv_path;
        $a->forceFill(['created_at' => now()->subMonths(13)])->save();
        $this->artisan('fp:prune-job-applications')->assertSuccessful();
        $this->assertSame(0, JobApplication::count());
        Storage::disk('private')->assertMissing($path);
    }
}
