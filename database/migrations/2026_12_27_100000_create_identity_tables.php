<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->renameColumn('name', 'last_name');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('password')->nullable()->change();
            $table->string('first_name')->default('');
            $table->string('phone', 20)->nullable()->unique();
            $table->string('position')->nullable();
            $table->string('locale', 5)->default('fr');
            $table->string('status', 20)->default('active')->index();
            $table->boolean('two_factor_email')->default(false);
            $table->timestamp('consented_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamp('password_changed_at')->nullable();
            $table->string('invitation_token', 64)->nullable();
            $table->timestamp('invitation_expires_at')->nullable();
        });

        Schema::create('role_assignments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 30)->index();
            $table->string('scope_type', 20);
            // Club ou événement ; vide tant que le rattachement n'est pas fait.
            $table->ulid('scope_id')->nullable();
            $table->timestamps();
            $table->index(['scope_type', 'scope_id']);
        });

        Schema::create('verification_codes', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->string('purpose', 20);
            $table->string('code_hash', 64);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at')->index();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('trusted_devices', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamps();
        });

        // Pas de clé étrangère : la trace survit à la suppression du compte.
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('actor_id')->nullable()->index();
            $table->string('action', 60)->index();
            $table->string('subject_type', 60)->nullable();
            $table->string('subject_id', 40)->nullable();
            $table->json('details')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->index();
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('trusted_devices');
        Schema::dropIfExists('verification_codes');
        Schema::dropIfExists('role_assignments');

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['phone']);
            $table->dropIndex(['status']);
            $table->dropColumn([
                'first_name', 'phone', 'position', 'locale', 'status', 'two_factor_email', 'consented_at',
                'last_login_at', 'password_changed_at', 'invitation_token', 'invitation_expires_at',
            ]);
            $table->renameColumn('last_name', 'name');
        });
    }
};
