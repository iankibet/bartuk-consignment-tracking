<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bookmarks (saved posts), follows (who hears about a thread) and private
 * attachments on posts and answers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('community_bookmarks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('post_id')->constrained('community_posts')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'post_id']);
        });

        // Following a post is what earns notifications about it. Authors and
        // repliers follow automatically; anyone can unfollow.
        Schema::create('community_follows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('post_id')->constrained('community_posts')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'post_id']);
            $table->index('post_id');
        });

        Schema::create('community_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('attachable_type', 20); // post | answer
            $table->unsignedBigInteger('attachable_id');
            $table->foreignId('post_id')->constrained('community_posts')->cascadeOnDelete();
            $table->string('disk', 40);
            $table->string('path', 255);
            $table->string('original_name', 200);
            $table->string('mime', 100);
            $table->unsignedInteger('size');
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->timestamps();
            $table->index(['attachable_type', 'attachable_id']);
        });

        // Existing threads: authors follow their posts; repliers and commenters follow what they joined.
        $now = now();
        foreach ([
            'select user_id, id as post_id from community_posts where deleted_at is null',
            'select distinct user_id, post_id from community_answers where deleted_at is null',
            'select distinct user_id, post_id from community_comments where deleted_at is null',
        ] as $sql) {
            foreach (DB::select($sql) as $row) {
                DB::table('community_follows')->insertOrIgnore([
                    'user_id' => $row->user_id, 'post_id' => $row->post_id, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('community_attachments');
        Schema::dropIfExists('community_follows');
        Schema::dropIfExists('community_bookmarks');
    }
};
