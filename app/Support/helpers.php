<?php

use Illuminate\Support\Facades\URL;

/**
 * Strips a leading `www.` so every generated absolute URL uses the apex host.
 * The .htaccess 301 is the primary enforcement; this keeps output apex-correct even
 * on a request that reaches PHP before/without the redirect.
 */
function apex_url(string $url): string
{
    return (string) preg_replace('#^(https?://)www\.#i', '$1', $url);
}

function app_url(string $path = ''): string
{
    $site = parse_url(config('app.url', 'http://localhost/imusepub'));
    $base = rtrim((string) ($site['path'] ?? ''), '/');
    $origin = ($site['scheme'] ?? 'http').'://'.($site['host'] ?? 'localhost').(isset($site['port']) ? ':'.$site['port'] : '');
    // Always use the configured origin, not the request host. On a copy (or behind a proxy
    // whose host differs) a request to localhost must still emit the production canonical,
    // otherwise every URL is a duplicate of the live one and the sitemap disagrees with the
    // pages. `config('app.url')` is the single source of truth for the public origin.
    $origin = apex_url($origin);
    $parts = parse_url($path);
    $route = (string) ($parts['path'] ?? '');
    foreach (array_unique([$base, '/giantpips']) as $prefix) {
        if ($prefix !== '' && ($route === $prefix || str_starts_with($route, $prefix.'/'))) {
            $route = substr($route, strlen($prefix));
            break;
        }
    }
    $segments = [];
    foreach (explode('/', trim($route, '/')) as $segment) {
        if ($segment === '' || $segment === '.') { continue; }
        if ($segment === '..') { array_pop($segments); continue; }
        $segments[] = $segment;
    }
    if (($segments[0] ?? '') === 'dashboard' && count($segments) > 1) { array_shift($segments); }
    $route = preg_replace('/\.php$/i', '', implode('/', $segments));
    $route = match ($route) { 'auth/logout' => 'logout', 'index' => '', 'communities/index' => 'communities', default => $route };
    return $origin.$base.'/'.$route.(isset($parts['query']) ? '?'.$parts['query'] : '').(isset($parts['fragment']) ? '#'.$parts['fragment'] : '');
}

/** Canonical member profile URL: /user/{username}. */
function user_url(?string $username, ?int $id = null): string
{
    $name = ltrim(trim((string) $username), '@');

    return app_url('user/'.rawurlencode($name !== '' ? $name : (string) $id));
}

function app_media_url(?string $url): string
{
    if (!$url || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) { return ''; }
    $parts = parse_url($url);
    if ($parts === false || isset($parts['user']) || isset($parts['pass'])) { return ''; }
    if (isset($parts['scheme']) && !in_array(strtolower($parts['scheme']), ['http', 'https'], true)) { return ''; }
    $siteHost = strtolower((string) parse_url(config('app.url'), PHP_URL_HOST));
    $currentHost = app()->runningInConsole() ? '' : strtolower(request()->getHost());
    $host = strtolower($parts['host'] ?? $siteHost);
    if (!in_array($host, array_filter([$siteHost, $currentHost, 'localhost', '127.0.0.1', '::1', '[::1]', 'giantpips.com', 'www.giantpips.com']), true)) { return $url; }
    $path = '/'.ltrim($parts['path'] ?? '', '/');
    foreach (explode('/', $path) as $segment) {
        $decoded = rawurldecode($segment);
        if ($decoded === '.' || $decoded === '..' || preg_match('/[\x00-\x1f\x7f\\\\\/]/', $decoded)) { return ''; }
    }
    $base = rtrim((string) parse_url(config('app.url'), PHP_URL_PATH), '/');
    foreach (array_unique([$base, '/giantpips', '']) as $prefix) {
        if ($prefix !== '' && !str_starts_with($path, $prefix.'/')) { continue; }
        $relative = substr($path, strlen($prefix));
        if (preg_match('#^/(?:assets/uploads|uploads|dashboard)(?:/|$)#', $relative)) {
            return app_url($relative.(isset($parts['query']) ? '?'.$parts['query'] : '').(isset($parts['fragment']) ? '#'.$parts['fragment'] : ''));
        }
    }
    return $url;
}

function format_compact_count(int $count): string
{
    foreach ([1000000000 => 'B', 1000000 => 'M', 1000 => 'K'] as $divisor => $suffix) {
        if ($count >= max($divisor, 5100)) { return rtrim(rtrim(number_format(floor($count/$divisor*10)/10, 1, '.', ''), '0'), '.').$suffix; }
    }
    return (string) $count;
}

/** Normalise a stored historical date ("2003-04-11" or "22 April 2015") to one human format. */
function historical_date_label(?string $value): ?string
{
    $value = trim((string) $value);
    if ($value === '') { return null; }
    foreach (['Y-m-d', 'j F Y', 'd F Y', 'j M Y', 'd M Y', 'F Y', 'Y'] as $format) {
        try {
            $date = \Illuminate\Support\Carbon::createFromFormat($format, $value);
            if ($date->format($format) === $value) {
                return $date->format('j F Y');
            }
        } catch (\Throwable) {
            // Format did not match; fall through to the next candidate.
        }
    }
    try {
        return \Illuminate\Support\Carbon::parse($value)->format('j F Y');
    } catch (\Throwable) {
        return $value;
    }
}

function user_avatar_initials(?string $username): string
{
    $name = ltrim(trim((string) $username), '@');
    if ($name === '') { return 'U'; }

    $parts = preg_split('/[\s._-]+|(?<=\p{Ll})(?=\p{Lu})|(?<=\d)(?=\p{L})/u', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $initials = implode('', array_map(
        static fn (string $part): string => mb_substr($part, 0, 1),
        array_slice($parts, 0, 2),
    ));

    return mb_strtoupper($initials !== '' ? $initials : mb_substr($name, 0, 1));
}

/** Normalises a question title the way the duplicate check compares them: case, whitespace, punctuation. */
function normalize_question_title(?string $title): string
{
    $lower = mb_strtolower(trim((string) $title));
    $spaced = preg_replace('/[^a-z0-9]+/u', ' ', $lower) ?? '';

    return trim(preg_replace('/\s+/', ' ', $spaced) ?? '');
}

/**
 * Keeps question titles unique on their normalised form so a save can never
 * create a duplicate. Only live (non-hidden) threads are considered, because a
 * merged loser keeps its twin's title on purpose and is 301'd and out of the sitemap.
 */
function unique_question_title(?string $title, ?int $ignoreId = null): string
{
    $base = trim((string) $title);
    if ($base === '') {
        return $base;
    }

    $taken = static function (string $candidate) use ($ignoreId): bool {
        return \Illuminate\Support\Facades\DB::table('questions')
            ->whereNull('hidden_at')
            ->when($ignoreId !== null, static fn ($q) => $q->where('id', '<>', $ignoreId))
            ->whereRaw("LOWER(REGEXP_REPLACE(title, '[^A-Za-z0-9]+', ' ')) = ?", [normalize_question_title($candidate)])
            ->exists();
    };

    if (! $taken($base)) {
        return $base;
    }
    for ($n = 2; $n <= 50; $n++) {
        $candidate = $base.' ('.$n.')';
        if (! $taken($candidate)) {
            return $candidate;
        }
    }

    return $base.' ('.uniqid().')';
}

/** A plain day-month-year label, e.g. 14 Mar 2023. Never reads historical_source_date. */
function short_date(mixed $value): ?string
{
    if ($value === null || $value === '') {
        return null;
    }
    try {
        return \Illuminate\Support\Carbon::parse($value)->format('d M Y');
    } catch (\Throwable) {
        return null;
    }
}

/** A day-month-year label with the time, e.g. 14 Mar 2023 · 09:07. */
function datetime_label(mixed $value): ?string
{
    if ($value === null || $value === '') {
        return null;
    }
    try {
        return \Illuminate\Support\Carbon::parse($value)->format('d M Y · H:i');
    } catch (\Throwable) {
        return null;
    }
}

function app_json_request(?\Illuminate\Http\Request $request = null): bool
{
    $request ??= request();
    return $request->expectsJson() || $request->ajax()
        || preg_match('#(?:_poll|_feed|_more|_comments|_like|_media_upload|/posts_poll)$#', $request->path()) === 1;
}

/** Formats a verification score out of 10: 7.0 -> "7", 6.5 -> "6.5", 10.0 -> "10". */
function verify_score_label(mixed $score): string
{
    $value = (float) ($score ?? 0);
    if ($value <= 0) {
        return '0';
    }

    return rtrim(rtrim(number_format(min(10.0, $value), 1, '.', ''), '0'), '.');
}
