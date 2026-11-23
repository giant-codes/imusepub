<?php

namespace App\Services\Realism;

/**
 * Deterministic SVG avatars for roster authors who have no uploaded image.
 *
 * The generated file lives under public/assets/avatars and is referenced from
 * realism_authors.avatar_ref, so the `users` row is never touched.
 */
class AvatarFactory
{
    public function ensure(string $username): string
    {
        $handle = $this->safeHandle($username);
        $relative = 'assets/avatars/'.$handle.'.svg';
        $path = public_path($relative);

        if (! is_file($path)) {
            @file_put_contents($path, $this->svg($username));
        }

        return $relative;
    }

    private function safeHandle(string $username): string
    {
        $handle = preg_replace('/[^A-Za-z0-9_.-]/', '', $username) ?: 'user';

        return $handle;
    }

    private function svg(string $username): string
    {
        $seed = crc32(mb_strtolower($username));
        $hue = $seed % 360;
        $hue2 = ($hue + 40) % 360;
        $initials = $this->initials($username);

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" width="96" height="96">'
            .'<defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1">'
            .'<stop offset="0" stop-color="hsl(%d, 52%%, 42%%)"/>'
            .'<stop offset="1" stop-color="hsl(%d, 58%%, 52%%)"/>'
            .'</linearGradient></defs>'
            .'<circle cx="48" cy="48" r="48" fill="url(#g)"/>'
            .'<text x="48" y="60" font-family="system-ui,Arial" font-size="30" font-weight="700" '
            .'fill="#f5f5f5" text-anchor="middle">%s</text></svg>',
            $hue,
            $hue2,
            htmlspecialchars($initials, ENT_QUOTES | ENT_XML1),
        );
    }

    private function initials(string $username): string
    {
        $name = ltrim(trim($username), '@');
        if ($name === '') {
            return 'U';
        }
        $parts = preg_split('/[\s._-]+|(?<=\p{Ll})(?=\p{Lu})|(?<=\d)(?=\p{L})/u', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $initials = implode('', array_map(static fn (string $p): string => mb_substr($p, 0, 1), array_slice($parts, 0, 2)));

        return mb_strtoupper($initials !== '' ? $initials : mb_substr($name, 0, 2));
    }
}
