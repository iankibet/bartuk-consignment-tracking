<?php

namespace App\Streams\Community;

use App\Models\Community\Tag;
use Iankibet\Streamline\Attributes\Permission;
use Iankibet\Streamline\Stream;

/** Tag suggestions for the composer. */
#[Permission('community')]
class TagsStream extends Stream
{
    /** @return array<int, array{value: string, label: string}> */
    #[Permission('community.posts')]
    public function options(): array
    {
        return Tag::query()->where('posts_count', '>', 0)->orderByDesc('posts_count')->orderBy('name')->limit(200)->get()
            ->map(fn (Tag $tag) => ['value' => $tag->name, 'label' => $tag->name])->all();
    }
}
