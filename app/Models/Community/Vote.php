<?php

namespace App\Models\Community;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/** A member marking a post or answer as helpful (votable_type post|answer). */
#[Table('community_votes')]
#[Fillable(['user_id', 'votable_type', 'votable_id'])]
class Vote extends Model
{
    public const TARGETS = ['post', 'answer'];
}
