<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Prospect;
use App\Support\LeadExport;
use App\Support\ProspectExport;
use App\Support\Xlsx;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Hostings without PHP's zip extension: exports fall back to CSV and say so; multi-sheet reports explain instead of failing. */
class ExportWithoutZipTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Xlsx::$available = null;
        parent::tearDown();
    }

    private function body($response): string
    {
        ob_start();
        $response->sendContent();

        return (string) ob_get_clean();
    }

    public function test_lead_export_falls_back_to_csv_and_notifies(): void
    {
        Xlsx::$available = false;
        Lead::create(['type' => 'quote', 'name' => 'Ion Popescu', 'email' => 'ion@example.com', 'phone' => '0744000000']);
        $r = LeadExport::download(Lead::query());
        $this->assertStringEndsWith('.csv', $r->headers->get('content-disposition'));
        $csv = $this->body($r);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('Ion Popescu', $csv);
        Notification::assertNotified('Am exportat CSV în loc de Excel');
    }

    public function test_prospect_export_falls_back_to_csv(): void
    {
        Xlsx::$available = false;
        Prospect::create(['name' => 'Arhitect Test SRL', 'category' => 'builder', 'county' => 'Mureș']);
        $r = ProspectExport::download(Prospect::query());
        $this->assertStringEndsWith('.csv', $r->headers->get('content-disposition'));
        $csv = $this->body($r);
        $this->assertStringContainsString('Denumire;Categorie', $csv);
        $this->assertStringContainsString('Arhitect Test SRL', $csv);
    }

    public function test_multi_sheet_reports_explain_instead_of_failing(): void
    {
        Xlsx::$available = false;
        $this->assertFalse(Xlsx::guard());
        Notification::assertNotified('Raportul Excel nu se poate genera pe acest server');
        Xlsx::$available = true;
        $this->assertTrue(Xlsx::guard());
    }

    public function test_translator_workbook_explains_instead_of_failing(): void
    {
        Xlsx::$available = false;
        $this->assertNull((new \App\Filament\Pages\Translations)->download('en'));
        Notification::assertNotified('Fișierul Excel pentru traducător nu se poate genera pe acest server');
    }
}
