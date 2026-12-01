<?php

namespace App\Models\Community;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/** A post a member saved to read later. */
#[Table('community_bookmarks')]
#[Fillable(['user_id', 'post_id'])]
class Bookmark extends Model {}
