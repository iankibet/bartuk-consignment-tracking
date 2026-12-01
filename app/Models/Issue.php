<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A clearance issue or hold on a BL (optionally one container), open until resolved. */
#[Fillable(['bl_id', 'container_id', 'kind', 'title', 'details', 'status', 'raised_at', 'raised_by', 'resolved_at', 'resolved_by', 'resolution'])]
class Issue extends Model
{
    public const KINDS = [
        'hold' => 'Hold',
        'query' => 'Customs query',
        'documents' => 'Missing documents',
        'issue' => 'Other issue',
    ];

    /** @return BelongsTo<Bl, $this> */
    public function bl(): BelongsTo
    {
        return $this->belongsTo(Bl::class);
    }

    /** @return BelongsTo<Container, $this> */
    public function container(): BelongsTo
    {
        return $this->belongsTo(Container::class);
    }

    /** @return BelongsTo<User, $this> */
    public function raiser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'raised_by');
    }

    /** @return BelongsTo<User, $this> */
    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    protected function casts(): array
    {
        return ['raised_at' => 'datetime', 'resolved_at' => 'datetime'];
    }
}
