<?php

namespace App\Models\Community;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/** A member who hears about new activity on a post. */
#[Table('community_follows')]
#[Fillable(['user_id', 'post_id'])]
class Follow extends Model {}
