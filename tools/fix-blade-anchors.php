<?php

declare(strict_types=1);

/**
 * Repair blade anchor tags that were rewritten as <p ...href=...>.
 *
 * An earlier scripted replace turned every "a" into "p", so <a href="..."> became
 * <p href="...">. Browsers ignore href on a paragraph, so those links are dead. This tool
 * converts an opening <p ...href=...> back to <a ...>, and converts the matching </p>
 * closer back to </a> with a stack scan so paragraphs stay paragraphs. It also restores a
 * standalone "p" in text back to "a" ("This is p comment on an answer").
 *
 * Usage: C:/xampp/php/php.exe tools/fix-blade-anchors.php [--dry]
 */

$root = dirname(__DIR__);
$dry = in_array('--dry', $argv, true);

$files = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/resources/views'));
foreach ($it as $file) {
    if (! $file->isFile() || ! str_ends_with((string) $file->getFilename(), '.blade.php')) {
        continue;
    }
    $body = (string) file_get_contents($file->getPathname());
    if (preg_match('/<p\s[^>]*href=/', $body) === 1 || preg_match('/(?<![\w<\-\/])p(?![\w>])/', $body) === 1) {
        $files[] = $file->getPathname();
    }
}
sort($files);
echo 'candidate files: ', count($files), PHP_EOL;

$tagPattern = '/(<(\/?)([A-Za-z][A-Za-z0-9]*)((?:"[^"]*"|\'[^\']*\'|[^>"\'])*)>)/';
$totalAnchors = 0;
$totalClosers = 0;
$totalWords = 0;

foreach ($files as $path) {
    $body = (string) file_get_contents($path);
    preg_match_all($tagPattern, $body, $matches, PREG_OFFSET_CAPTURE);

    $out = '';
    $cursor = 0;
    $stack = [];
    $anchors = 0;
    $closers = 0;
    $words = 0;

    foreach ($matches[0] as $index => [$tag, $offset]) {
        // Text between the previous tag and this one: restore a standalone "p" back to "a".
        $text = substr($body, $cursor, $offset - $cursor);
        $text = preg_replace('/(?<![\w\-\/])p(?![\w])/', 'a', $text, -1, $count) ?? $text;
        $words += (int) $count;
        $out .= $text;
        $cursor = $offset + strlen($tag);

        $closing = $matches[2][$index][0] === '/';
        $name = strtolower($matches[3][$index][0]);
        $attrs = $matches[4][$index][0];

        if (! $closing) {
            if ($name === 'p' && str_contains($attrs, 'href=')) {
                // Two anchors can open before one closer when Blade writes an @if/@elseif
                // pair (only one branch renders), so a second open supersedes the first.
                if (end($stack) === 'a') {
                    array_pop($stack);
                }
                $out .= '<a'.$attrs.'>';
                $stack[] = 'a';
                $anchors++;
                continue;
            }
            if ($name === 'p') {
                $stack[] = 'p';
            }
            $out .= $tag;
            continue;
        }

        if ($name === 'p') {
            $open = array_pop($stack);
            if ($open === 'a') {
                $out .= '</a>';
                $closers++;
                continue;
            }
            if ($open === 'p') {
                $stack[] = 'p';
            }
        }
        $out .= $tag;
    }

    $out .= preg_replace('/(?<![\w\-\/])p(?![\w])/', 'a', substr($body, $cursor), -1, $count) ?? substr($body, $cursor);
    $words += (int) $count;

    if ($anchors > 0 || $words > 0) {
        printf("%-28s anchors=%d closers=%d words=%d\n", basename($path), $anchors, $closers, $words);
    }
    $totalAnchors += $anchors;
    $totalClosers += $closers;
    $totalWords += $words;

    if (! $dry) {
        file_put_contents($path, $out);
    }
}

echo 'anchors restored: ', $totalAnchors, ' closers matched: ', $totalClosers, ' words restored: ', $totalWords, PHP_EOL;
echo $dry ? "DRY RUN\n" : '';
