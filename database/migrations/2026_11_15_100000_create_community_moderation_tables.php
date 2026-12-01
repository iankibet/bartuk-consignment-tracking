<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Community moderation: hiding content (reversible, unlike delete), member
 * reports, and an audit trail of every moderator action.
 */
return new class extends Migration
{
    private const CONTENT = ['community_posts', 'community_answers', 'community_comments'];

    public function up(): void
    {
        foreach (self::CONTENT as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->timestamp('hidden_at')->nullable();
                $table->string('hidden_reason', 200)->nullable();
            });
        }

        Schema::create('community_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete(); // reporter
            $table->string('reportable_type', 20); // post | answer | comment
            $table->unsignedBigInteger('reportable_id');
            $table->foreignId('post_id')->constrained('community_posts')->cascadeOnDelete();
            $table->foreignId('space_id')->constrained('community_spaces')->cascadeOnDelete();
            $table->string('reason', 20); // spam | unkind | off_topic | unsafe | other
            $table->string('note', 500)->nullable();
            $table->string('status', 20)->default('open'); // open | resolved
            $table->string('resolution', 20)->nullable(); // hidden | dismissed
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'reportable_type', 'reportable_id']);
            $table->index(['status', 'space_id']);
            $table->index(['reportable_type', 'reportable_id']);
        });

        Schema::create('community_moderation_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete(); // null = automatic
            $table->string('action', 40);
            $table->string('target_type', 20); // post | answer | comment | member | report
            $table->unsignedBigInteger('target_id');
            $table->foreignId('space_id')->nullable()->constrained('community_spaces')->nullOnDelete();
            $table->foreignId('subject_user_id')->nullable()->constrained('users')->nullOnDelete(); // whose content/account
            $table->string('reason', 500)->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
            $table->index(['space_id', 'created_at']);
            $table->index('subject_user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('community_moderation_actions');
        Schema::dropIfExists('community_reports');
        foreach (self::CONTENT as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn(['hidden_at', 'hidden_reason']);
            });
        }
    }
};
