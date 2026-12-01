<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Community foundation: member profiles (persistent aliases), links to external
 * identity providers and their access grants (filled by SSO providers later),
 * spaces and space memberships.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('community_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('alias', 40)->unique();
            $table->string('bio', 280)->nullable();
            $table->timestamp('restricted_until')->nullable();
            $table->string('restriction_reason')->nullable();
            $table->timestamps();
        });

        // One row per external account linked to a local user (e.g. provider
        // "prepsaret", subject "1234"). Local-only accounts have none.
        Schema::create('community_identities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 50);
            $table->string('subject', 191);
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();
            $table->unique(['provider', 'subject']);
            $table->index(['user_id', 'provider']);
        });

        // Access granted by a provider, e.g. provider "prepsaret", key "course:5500".
        Schema::create('community_entitlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 50);
            $table->string('key', 191);
            $table->timestamp('granted_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'provider', 'key']);
            $table->index(['provider', 'key']);
        });

        Schema::create('community_spaces', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 140)->unique();
            $table->string('description', 1000)->nullable();
            $table->string('access', 20)->default('open');      // open | request | entitlement
            $table->json('entitlement_keys')->nullable();        // ["prepsaret:course:5500", ...]
            $table->string('status', 20)->default('active')->index(); // active | archived
            $table->unsignedInteger('position')->default(0);
            $table->unsignedInteger('members_count')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('community_space_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('space_id')->constrained('community_spaces')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('active');  // active | pending
            $table->string('role', 20)->default('member');    // member | moderator
            $table->timestamp('joined_at')->nullable();
            $table->timestamps();
            $table->unique(['space_id', 'user_id']);
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('community_space_members');
        Schema::dropIfExists('community_spaces');
        Schema::dropIfExists('community_entitlements');
        Schema::dropIfExists('community_identities');
        Schema::dropIfExists('community_profiles');
    }
};
