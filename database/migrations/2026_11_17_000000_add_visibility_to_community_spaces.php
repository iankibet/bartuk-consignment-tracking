<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who can read a space without signing in. `members` (default) keeps it
 * private; `public` lets visitors read its posts. Taking part always needs
 * an account, and connected-access spaces can never be public.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('community_spaces', function (Blueprint $table) {
            $table->string('visibility', 20)->default('members')->after('access');
        });
    }

    public function down(): void
    {
        Schema::table('community_spaces', function (Blueprint $table) {
            $table->dropColumn('visibility');
        });
    }
};
