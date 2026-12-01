<?php

namespace App\Models\Community;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** A topic label shared across spaces. */
#[Table('community_tags')]
#[Fillable(['name', 'slug', 'posts_count'])]
class Tag extends Model
{
    /** @return BelongsToMany<Post, $this> */
    public function posts(): BelongsToMany
    {
        return $this->belongsToMany(Post::class, 'community_post_tag');
    }
}
