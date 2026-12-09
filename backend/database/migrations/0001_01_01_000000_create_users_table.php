<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80);
            $t->string('username', 20)->unique();
            $t->string('email')->unique();
            $t->string('password');                 // Argon2id hash
            $t->string('role', 10)->default('user');
            $t->text('totp_secret');                // encrypted with APP_KEY
            $t->boolean('totp_enabled')->default(false);
            $t->unsignedBigInteger('totp_counter')->default(0);
            $t->json('public_key');
            $t->text('private_key');                // AES-wrapped by password
            $t->text('private_key_recovery');       // AES-wrapped by recovery key
            $t->timestamp('password_changed_at')->nullable();
            $t->timestamps();
        });

        Schema::create('sessions', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->foreignId('user_id')->nullable()->index();
            $t->string('ip_address', 45)->nullable();
            $t->text('user_agent')->nullable();
            $t->longText('payload');
            $t->integer('last_activity')->index();
        });

        Schema::create('devices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('token_hash', 64);
            $t->string('label');
            $t->string('ip', 45);
            $t->timestamp('last_seen_at');
            $t->timestamps();
            $t->unique(['user_id', 'token_hash']);
        });

        Schema::create('login_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('result', 40);
            $t->string('device');
            $t->string('ip', 45);
            $t->timestamps();
        });

        Schema::create('vault_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('title', 120);
            $t->string('filename', 160)->nullable();
            $t->string('mime', 100);
            $t->unsignedInteger('size');
            $t->text('wrapped_key');                // AES key encrypted with RSA
            $t->longText('ciphertext');             // AES-256-GCM
            $t->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->string('action', 60);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('ip', 45);
            $t->string('details')->default('');
            $t->string('stamp', 40);
            $t->string('prev_hash', 64);
            $t->string('hash', 64);
            $t->text('signature');
        });

        Schema::create('throttles', function (Blueprint $t) {
            $t->id();
            $t->string('key')->unique();
            $t->unsignedSmallInteger('attempts')->default(0);
            $t->unsignedSmallInteger('level')->default(0);
            $t->timestamp('locked_until')->nullable();
            $t->timestamps();
        });

        Schema::create('reset_codes', function (Blueprint $t) {
            $t->string('email')->primary();
            $t->string('code_hash', 64);
            $t->timestamp('expires_at');
        });

        Schema::create('demo_mails', function (Blueprint $t) {
            $t->id();
            $t->string('to');
            $t->string('subject');
            $t->text('body');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['demo_mails', 'reset_codes', 'throttles', 'audit_logs', 'vault_items', 'login_events', 'devices', 'sessions', 'users'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
