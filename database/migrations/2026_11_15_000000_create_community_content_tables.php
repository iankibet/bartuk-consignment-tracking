<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Community content: posts (questions, discussions, tips, wins, announcements),
 * answers/replies, short comments, helpful votes and tags.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('community_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('space_id')->constrained('community_spaces')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20)->default('discussion')->index(); // question | discussion | tip | win | announcement
            $table->string('title', 200);
            $table->text('body_html');
            $table->text('body_text');
            $table->unsignedInteger('score')->default(0);
            $table->unsignedInteger('answers_count')->default(0);
            $table->unsignedInteger('comments_count')->default(0);
            $table->unsignedBigInteger('accepted_answer_id')->nullable();
            $table->timestamp('edited_at')->nullable();
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->timestamp('pinned_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['space_id', 'last_activity_at']);
            $table->index('last_activity_at');
        });

        // Answers to questions; replies to every other post type.
        Schema::create('community_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained('community_posts')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body_html');
            $table->text('body_text');
            $table->unsignedInteger('score')->default(0);
            $table->timestamp('edited_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['post_id', 'created_at']);
        });

        // Short plain-text comments on a post or an answer.
        Schema::create('community_comments', function (Blueprint $table) {
            $table->id();
            $table->string('commentable_type', 20); // post | answer
            $table->unsignedBigInteger('commentable_id');
            $table->foreignId('post_id')->constrained('community_posts')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('body', 1000);
            $table->timestamp('edited_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['commentable_type', 'commentable_id']);
        });

        // "Helpful" votes: upvote only, one per member per item.
        Schema::create('community_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('votable_type', 20); // post | answer
            $table->unsignedBigInteger('votable_id');
            $table->timestamps();
            $table->unique(['user_id', 'votable_type', 'votable_id']);
            $table->index(['votable_type', 'votable_id']);
        });

        Schema::create('community_tags', function (Blueprint $table) {
            $table->id();
            $table->string('name', 40);
            $table->string('slug', 50)->unique();
            $table->unsignedInteger('posts_count')->default(0);
            $table->timestamps();
        });

        Schema::create('community_post_tag', function (Blueprint $table) {
            $table->foreignId('post_id')->constrained('community_posts')->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained('community_tags')->cascadeOnDelete();
            $table->primary(['post_id', 'tag_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('community_post_tag');
        Schema::dropIfExists('community_tags');
        Schema::dropIfExists('community_votes');
        Schema::dropIfExists('community_comments');
        Schema::dropIfExists('community_answers');
        Schema::dropIfExists('community_posts');
    }
};
