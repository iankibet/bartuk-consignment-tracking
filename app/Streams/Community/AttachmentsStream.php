<?php

namespace App\Streams\Community;

use App\Models\Community\Answer;
use App\Models\Community\Attachment;
use App\Models\Community\Post;
use App\Services\Community\Attachments;
use App\Services\Community\Content;
use App\Services\Community\Live;
use Iankibet\Streamline\Attributes\Permission;
use Iankibet\Streamline\Stream;

/** Removing a file from a post or answer. Files are added with the post/answer form itself. */
#[Permission('community')]
class AttachmentsStream extends Stream
{
    /** @return array{status: string, message: string} */
    #[Permission('community.posts')]
    public function destroy(?int $id = null): array
    {
        $attachment = Attachment::query()->findOrFail($id ?? request()->integer('id'));
        $item = $attachment->attachable_type === 'post'
            ? Post::query()->with('space')->findOrFail($attachment->attachable_id)
            : Answer::query()->with('post.space')->findOrFail($attachment->attachable_id);
        $space = $item instanceof Post ? $item->space : $item->post->space;
        Content::assertCanEdit(request()->user(), $item, $space);

        Attachments::delete($attachment);
        Live::thread($attachment->post_id, 'attachment.deleted');

        return ['status' => 'success', 'message' => 'File removed'];
    }
}
