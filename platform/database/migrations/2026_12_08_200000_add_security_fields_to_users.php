<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->boolean('is_active')->default(true)->after('password');
            $t->text('app_authentication_secret')->nullable()->after('is_active');          // encrypted (APP_KEY)
            $t->text('app_authentication_recovery_codes')->nullable()->after('app_authentication_secret'); // encrypted, hashed codes
            $t->timestamp('last_login_at')->nullable()->after('remember_token');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['is_active', 'app_authentication_secret', 'app_authentication_recovery_codes', 'last_login_at']));
    }
};
