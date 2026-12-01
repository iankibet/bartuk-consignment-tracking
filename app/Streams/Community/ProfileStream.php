<?php

namespace App\Streams\Community;

use App\Models\Community\Profile;
use App\Services\Community\Profiles;
use Iankibet\Shbackend\App\Repositories\ShRepository;
use Iankibet\Streamline\Attributes\Permission;
use Iankibet\Streamline\Stream;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** The signed-in member's own community profile (alias and short bio). */
#[Permission('community')]
class ProfileStream extends Stream
{
    public ?Profile $profile = null;

    public function __construct()
    {
        if (request()->user()) {
            $this->profile = Profiles::for(request()->user());
        }
    }

    /** @return array{status: string, profile: Profile} */
    #[Permission('community.profile')]
    public function update(): array
    {
        $profile = Profiles::for(request()->user());
        $data = Validator::validate(request()->all(), [
            'alias' => [
                'required', 'string', 'min:3', 'max:40', 'regex:/^[a-z0-9]+(?:[-_][a-z0-9]+)*$/i',
                Rule::unique('community_profiles', 'alias')->ignore($profile->id),
            ],
            'bio' => ['nullable', 'string', 'max:280'],
        ], [
            'alias.regex' => 'Use letters and numbers, separated by single dashes or underscores.',
        ]);

        $profile->update($data);
        ShRepository::storeLog('community_profile_updated', 'Updated their community profile', $profile);

        return ['status' => 'success', 'profile' => $profile->fresh()];
    }
}
