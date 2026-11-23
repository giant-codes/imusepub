<?php

namespace App\Services\Realism;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Resolves the avatar and bio a roster author should render with, without writing
 * the `users` row. Used by the thread, card and profile render paths.
 */
class ProfilePresenter
{
    /** @var array<int,object|null> */
    private array $memo = [];

    public function avatar(?string $profileImage, ?int $userId, ?string $username = null): ?string
    {
        if (is_string($profileImage) && trim($profileImage) !== '') {
            return $profileImage;
        }
        if ($userId === null) {
            return null;
        }

        $ref = $this->row($userId)->avatar_ref ?? null;
        if (is_string($ref) && $ref !== '') {
            return $ref;
        }
        if ($username !== null && $username !== '') {
            return app(AvatarFactory::class)->ensure($username);
        }

        return null;
    }

    public function bio(?string $bio, ?int $userId): ?string
    {
        if (is_string($bio) && trim($bio) !== '') {
            return $bio;
        }
        if ($userId === null) {
            return $bio;
        }

        $override = $this->row($userId)->bio_override ?? null;

        return is_string($override) && $override !== '' ? $override : $bio;
    }

    private function row(int $userId): object
    {
        if (! array_key_exists($userId, $this->memo)) {
            $this->memo[$userId] = Schema::hasTable('realism_authors')
                ? DB::table('realism_authors')->where('user_id', $userId)->first()
                : null;
        }

        return $this->memo[$userId] ?? (object) [];
    }
}
