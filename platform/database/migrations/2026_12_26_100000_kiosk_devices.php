<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The showroom tablets running the Android app: their key for the site, what they last reported, the panel's commands. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kiosk_devices', function (Blueprint $t) {
            $t->id();
            $t->string('uuid', 64)->unique();
            $t->string('name', 80);
            $t->char('token_hash', 64)->unique();
            $t->string('model', 80)->nullable();
            $t->string('android', 20)->nullable();
            $t->string('app_version', 20)->nullable();
            $t->unsignedInteger('app_code')->nullable();
            $t->unsignedTinyInteger('battery')->nullable();
            $t->boolean('charging')->nullable();
            $t->boolean('owner')->default(false);
            $t->string('state', 20)->nullable();
            $t->unsignedBigInteger('uptime')->nullable();
            $t->string('error', 255)->nullable();
            $t->timestamp('last_seen_at')->nullable();
            $t->timestamps();
        });

        Schema::create('kiosk_commands', function (Blueprint $t) {
            $t->id();
            $t->foreignId('kiosk_device_id')->constrained()->cascadeOnDelete();
            $t->string('type', 20);
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('done_at')->nullable();
            $t->timestamps();
            $t->index(['kiosk_device_id', 'done_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kiosk_commands');
        Schema::dropIfExists('kiosk_devices');
    }
};
