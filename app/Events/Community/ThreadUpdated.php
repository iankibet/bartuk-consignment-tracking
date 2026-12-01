<?php

namespace App\Events\Community;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A hint that a post's thread changed. It carries no content: open pages
 * refetch the thread through PostsStream::get, which applies every access
 * rule (hidden items, membership) for that viewer.
 */
class ThreadUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public int $postId, public string $change) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('community.post.'.$this->postId);
    }

    public function broadcastAs(): string
    {
        return 'thread.updated';
    }

    /** @return array{post_id: int, change: string} */
    public function broadcastWith(): array
    {
        return ['post_id' => $this->postId, 'change' => $this->change];
    }
}
