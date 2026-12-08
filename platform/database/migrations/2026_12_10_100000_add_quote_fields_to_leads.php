<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Quote form after brief §12: project stage, approximate sizes, indicative budget, separate marketing consent. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $t) {
            $t->string('project_stage', 24)->nullable()->after('project_type');
            $t->text('dimensions')->nullable()->after('openings');
            $t->string('budget', 16)->nullable()->after('timeline');
            $t->timestamp('marketing_consent_at')->nullable()->after('consent_text'); // optional, separate from the privacy consent
            $t->text('marketing_consent_text')->nullable()->after('marketing_consent_at');
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $t) {
            $t->dropColumn(['project_stage', 'dimensions', 'budget', 'marketing_consent_at', 'marketing_consent_text']);
        });
    }
};
