<?php

namespace App\Models\Community;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/** A private file (image or PDF) on a post or answer, served only through signed URLs. */
#[Table('community_attachments')]
#[Fillable(['user_id', 'attachable_type', 'attachable_id', 'post_id', 'disk', 'path', 'original_name', 'mime', 'size', 'width', 'height'])]
class Attachment extends Model
{
    public function isImage(): bool
    {
        return str_starts_with($this->mime, 'image/');
    }

    protected function casts(): array
    {
        return ['size' => 'integer', 'width' => 'integer', 'height' => 'integer'];
    }
}
