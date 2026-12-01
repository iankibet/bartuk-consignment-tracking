<?php

namespace App\Streams\Community;

use App\Models\Community\Report;
use App\Services\Community\Moderation;
use Iankibet\Streamline\Attributes\Permission;
use Iankibet\Streamline\Stream;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Members flag posts, answers and comments for moderators. */
#[Permission('community')]
class ReportsStream extends Stream
{
    /** @return array{status: string, message: string} */
    #[Permission('community.posts')]
    public function create(): array
    {
        $data = Validator::validate(request()->all(), [
            'target_type' => ['required', Rule::in(Report::TARGETS)],
            'target_id' => ['required', 'integer'],
            'reason' => ['required', Rule::in(array_keys(Report::REASONS))],
            'note' => ['nullable', 'string', 'max:500'],
        ], ['reason.required' => 'Pick what’s wrong.']);

        Moderation::report(request()->user(), $data['target_type'], (int) $data['target_id'], $data['reason'], $data['note'] ?? null);

        return ['status' => 'success', 'message' => 'Thanks. A moderator will take a look.'];
    }
}
