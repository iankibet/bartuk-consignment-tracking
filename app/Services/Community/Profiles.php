<?php

namespace App\Services\Community;

use App\Models\Community\Profile;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Gives every member a persistent public alias the first time they touch the
 * community, so real names never leak into public content.
 */
class Profiles
{
    private const ADJECTIVES = [
        'bright', 'calm', 'curious', 'eager', 'gentle', 'keen', 'kind', 'lively', 'nimble',
        'patient', 'quiet', 'steady', 'sunny', 'swift', 'thoughtful', 'warm', 'wise', 'bold',
    ];

    private const NOUNS = [
        'otter', 'falcon', 'maple', 'river', 'comet', 'heron', 'cedar', 'fox', 'lark', 'harbor',
        'meadow', 'owl', 'pine', 'sparrow', 'summit', 'tide', 'willow', 'wren',
    ];

    public static function for(User $user): Profile
    {
        $existing = Profile::query()->where('user_id', $user->id)->first();
        if ($existing) {
            return $existing;
        }

        for ($attempt = 0; $attempt < 5; $attempt++) {
            try {
                return Profile::query()->create(['user_id' => $user->id, 'alias' => self::randomAlias()]);
            } catch (UniqueConstraintViolationException) {
                // Another request created this user's profile, or the alias was taken.
                $existing = Profile::query()->where('user_id', $user->id)->first();
                if ($existing) {
                    return $existing;
                }
            }
        }

        throw new \RuntimeException('Could not allocate a community alias.');
    }

    public static function randomAlias(): string
    {
        return self::ADJECTIVES[array_rand(self::ADJECTIVES)]
            .'-'.self::NOUNS[array_rand(self::NOUNS)]
            .'-'.random_int(1000, 9999);
    }
}
