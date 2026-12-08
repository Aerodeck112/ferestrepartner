<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CRM slice 2 (brief §13): the 12-stage sales pipeline, priority, tags, lead score, loss reason,
 * tasks / appointments with reminders, and the bookkeeping the alerts need.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $t) {
            $t->string('priority', 12)->default('normal')->after('status')->index(); // low | normal | high | urgent
            $t->json('tags')->nullable()->after('priority');
            $t->unsignedTinyInteger('score')->nullable()->after('tags')->index();   // 0..100, App\Support\LeadScore
            $t->json('score_reasons')->nullable()->after('score');
            $t->string('lost_reason', 32)->nullable()->after('closed_at');
            $t->timestamp('stage_changed_at')->nullable()->after('lost_reason');
            $t->timestamp('alerted_at')->nullable()->after('stage_changed_at');      // last "needs attention" alert
            $t->unsignedInteger('board_order')->default(0)->after('alerted_at');      // position inside a Kanban column
        });

        // old 7-state model -> brief pipeline
        DB::table('leads')->where('status', 'qualified')->update(['status' => 'qualifying']);
        DB::table('leads')->where('status', 'won')->update(['status' => 'contract']);
        DB::table('leads')->update(['stage_changed_at' => DB::raw('COALESCE(updated_at, created_at)')]);
        DB::table('lead_activities')->where('type', 'status')->get(['id', 'meta'])->each(function ($a) {
            $m = json_decode((string) $a->meta, true) ?: [];
            $map = ['qualified' => 'qualifying', 'won' => 'contract'];
            foreach (['from', 'to'] as $k) {
                if (isset($m[$k], $map[$m[$k]])) {
                    $m[$k] = $map[$m[$k]];
                }
            }
            DB::table('lead_activities')->where('id', $a->id)->update(['meta' => json_encode($m)]);
        });

        Schema::create('lead_tasks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lead_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('type', 16)->default('follow_up'); // call | follow_up | measurement | meeting | offer | other
            $t->string('title');
            $t->text('notes')->nullable();
            $t->string('location')->nullable();          // appointments (measurements, showroom meetings)
            $t->timestamp('due_at')->index();
            $t->timestamp('done_at')->nullable()->index();
            $t->timestamp('reminded_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_tasks');
        DB::table('leads')->where('status', 'qualifying')->update(['status' => 'qualified']);
        DB::table('leads')->whereIn('status', ['contract', 'production', 'installation', 'completed'])->update(['status' => 'won']);
        DB::table('leads')->whereIn('status', ['measurement', 'offer_prep', 'negotiation'])->update(['status' => 'qualified']);
        Schema::table('leads', function (Blueprint $t) {
            $t->dropColumn(['priority', 'tags', 'score', 'score_reasons', 'lost_reason', 'stage_changed_at', 'alerted_at', 'board_order']);
        });
    }
};
