<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $t) {
            $t->string('reference', 24)->nullable()->unique()->after('id');   // FP-2026-00042, given to the client
            $t->string('client_type', 24)->nullable()->after('company');
            $t->string('country', 8)->nullable()->after('county');
            $t->string('timeline', 16)->nullable()->after('country');
            $t->json('items')->nullable()->after('message');                   // configurator elements
            $t->char('fingerprint', 64)->nullable()->index()->after('ip_hash'); // duplicate submissions
        });
        foreach (DB::table('leads')->whereNull('reference')->orderBy('id')->get(['id', 'created_at']) as $l) {
            DB::table('leads')->where('id', $l->id)->update(['reference' => sprintf('FP-%s-%05d', substr((string) $l->created_at, 0, 4) ?: date('Y'), $l->id)]);
        }
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $t) {
            $t->dropUnique(['reference']);
            $t->dropIndex(['fingerprint']);
            $t->dropColumn(['reference', 'client_type', 'country', 'timeline', 'items', 'fingerprint']);
        });
    }
};
