<?php

namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMNode;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Shared member uploads. upload()/uploadMany() return type/url/name/path records;
 * persist encode($items), and rollback($items) if the database save fails.
 * storeAvatar() returns a URL; removeLocal() removes only a locally stored avatar.
 */
class MediaService
{
    private const IMAGES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
    private const VIDEOS = ['video/mp4' => 'mp4', 'video/webm' => 'webm', 'video/ogg' => 'ogg'];

    public function uploadMany(array $files, string $kind, int $userId): array
    {
        Validator::make(['media' => $files], ['media' => ['array', 'max:8']])->validate();
        $saved = [];
        try {
            foreach ($files as $file) {
                if (! $file instanceof UploadedFile) {
                    throw ValidationException::withMessages(['media' => 'Please select valid attachments.']);
                }
                $saved[] = $this->upload($file, $kind, $userId);
            }
        } catch (Throwable $exception) {
            $this->rollback($saved);
            throw $exception;
        }
        return $saved;
    }

    public function upload(UploadedFile $file, string $kind, int $userId): array
    {
        abort_unless(in_array($kind, ['questions', 'answers', 'trading_ideas', 'avatars'], true), 400);
        $allowed = self::IMAGES + (in_array($kind, ['questions', 'trading_ideas'], true) ? self::VIDEOS : []);
        Validator::make(['media' => $file], ['media' => ['required', 'file', 'mimetypes:'.implode(',', array_keys($allowed)), 'max:'.($kind === 'avatars' ? 5120 : 51200)]])->validate();
        $mime = (string) $file->getMimeType();
        if (isset(self::IMAGES[$mime]) && (@getimagesize($file->getRealPath()) === false || $file->getSize() > 10 * 1024 * 1024)) {
            throw ValidationException::withMessages(['media' => 'Images must be valid JPG, PNG, GIF or WebP files up to 10 MB.']);
        }
        $filename = $kind.'_'.$userId.'_'.bin2hex(random_bytes(16)).'.'.$allowed[$mime];
        $directory = public_path('assets/uploads/'.$kind);
        if (! is_dir($directory) && ! mkdir($directory, 0755, true) && ! is_dir($directory)) {
            throw new \RuntimeException('The attachment directory could not be created.');
        }
        $file->move($directory, $filename);
        $path = $directory.DIRECTORY_SEPARATOR.$filename;
        @chmod($path, 0644);
        return [
            'type' => isset(self::IMAGES[$mime]) ? 'image' : 'video',
            'url' => app_url('assets/uploads/'.$kind.'/'.$filename),
            'name' => basename(str_replace('\\', '/', $file->getClientOriginalName())),
            'path' => $path,
        ];
    }

    public function storeAvatar(UploadedFile $file, int $userId): string
    {
        return $this->upload($file, 'avatars', $userId)['url'];
    }

    public function removeLocal(string $url): void
    {
        $path = parse_url(app_media_url($url), PHP_URL_PATH);
        if (! is_string($path) || ! preg_match('~(?:^|/)assets/uploads/avatars/([a-zA-Z0-9_.-]+)$~D', $path, $match)) {
            return;
        }
        $this->rollback([['path' => public_path('assets/uploads/avatars/'.$match[1])]]);
    }

    public function rollback(array $items): void
    {
        $root = realpath(public_path('assets/uploads'));
        if ($root === false) { return; }
        $prefix = rtrim(str_replace('\\', '/', $root), '/').'/';
        foreach ($items as $item) {
            $path = is_array($item) ? ($item['path'] ?? '') : '';
            $resolved = is_string($path) ? realpath($path) : false;
            if ($resolved !== false && str_starts_with(str_replace('\\', '/', $resolved), $prefix) && is_file($resolved)) {
                @unlink($resolved);
            }
        }
    }

    public function encode(array $items): ?string
    {
        if ($items === []) { return null; }
        return json_encode(array_map(fn ($item) => array_intersect_key($item, array_flip(['type', 'url', 'name'])), $items), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function decode(?string $json): array
    {
        $decoded = json_decode($json ?? '', true);
        if (! is_array($decoded)) { return []; }
        $items = [];
        foreach ($decoded as $item) {
            if (! is_array($item)) { continue; }
            $url = $this->safeUrl((string) ($item['url'] ?? ''));
            if ($url !== '' && in_array($item['type'] ?? '', ['image', 'video', 'pdf', 'file'], true)) {
                $items[] = ['type' => $item['type'], 'url' => $url, 'name' => (string) ($item['name'] ?? 'Attachment')];
            }
        }
        return $items;
    }

    public function hasContent(string $html): bool
    {
        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')) !== '' || preg_match('/<(?:img|video|iframe)\b/i', $html) === 1;
    }

    public function sanitizeHtml(?string $html): string
    {
        if (trim($html ?? '') === '') { return ''; }
        // Plain prose stays byte-identical unless it contains a link that needs conversion.
        if (! str_contains($html, '<')) { return $this->linkifyPlainText($html); }
        // A `<` never followed by a letter, slash or bang is prose: "profit < 5%", "<3 this".
        // Browsers render a stray `<` as text, so these can pass through untouched.
        if (preg_match('/<[a-zA-Z\/!]/', $html) !== 1) { return $this->linkifyPlainText($html); }
        // Looks like a tag but has no `>` anywhere, e.g. "if a<b then return" — escape the
        // fence so the browser cannot eat the rest of the sentence as tag attributes.
        if (! str_contains($html, '>')) { return $this->linkifyPlainText(str_replace('<', '&lt;', $html)); }
        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument('1.0', 'UTF-8');
        $document->loadHTML('<?xml encoding="UTF-8"><div id="member-content-root">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $root = $document->getElementById('member-content-root');
        if (! $root) { return ''; }
        $this->cleanChildren($root);
        $this->linkifyTextNodes($root);
        $clean = '';
        foreach ($root->childNodes as $node) { $clean .= $document->saveHTML($node); }
        return trim($clean);
    }

    /** Convert plain URL and Markdown-style URL text into safe links. */
    private function linkifyPlainText(string $text): string
    {
        $text = trim($text);
        if (preg_match($this->linkPattern(), $text) !== 1) { return $text; }
        $document = new DOMDocument('1.0', 'UTF-8');
        $root = $document->createElement('div');
        $document->appendChild($root);
        $root->appendChild($document->createTextNode($text));
        $this->linkifyTextNodes($root);
        $clean = '';
        foreach ($root->childNodes as $node) { $clean .= $document->saveHTML($node); }
        return trim($clean);
    }

    private function linkifyTextNodes(DOMNode $parent): void
    {
        foreach (iterator_to_array($parent->childNodes) as $node) {
            if ($node->nodeType === XML_TEXT_NODE) {
                $this->linkifyTextNode($node);
                continue;
            }
            if ($node instanceof DOMElement && ! in_array(strtolower($node->tagName), ['a', 'code', 'pre'], true)) {
                $this->linkifyTextNodes($node);
            }
        }
    }

    private function linkifyTextNode(DOMNode $textNode): void
    {
        $text = $textNode->nodeValue ?? '';
        if (preg_match_all($this->linkPattern(), $text, $matches, PREG_OFFSET_CAPTURE) === 0) { return; }

        $document = $textNode->ownerDocument;
        $fragment = $document->createDocumentFragment();
        $cursor = 0;
        foreach ($matches[0] as $index => [$whole, $offset]) {
            if ($offset > $cursor) { $fragment->appendChild($document->createTextNode(substr($text, $cursor, $offset - $cursor))); }

            // Group 1/2 are markdown link text/target, group 3 is a bare URL, group 4 is an email.
            $label = ($matches[1][$index][1] ?? -1) >= 0 ? $matches[1][$index][0] : '';
            $email = ($matches[4][$index][1] ?? -1) >= 0 ? $matches[4][$index][0] : '';
            $url = '';
            $tail = '';
            $safeHref = '';

            if ($email !== '') {
                $url = $email;
                $safeHref = filter_var($url, FILTER_VALIDATE_EMAIL) ? 'mailto:'.$url : '';
            } else {
                $rawUrl = ($matches[2][$index][1] ?? -1) >= 0
                    ? $matches[2][$index][0]
                    : ((($matches[3][$index][1] ?? -1) >= 0 ? $matches[3][$index][0] : ($matches[5][$index][0] ?? '')));
                // Trailing sentence punctuation stays in the prose, not inside the link.
                $url = rtrim($rawUrl, '.,!?;:)]}');
                $tail = substr($rawUrl, strlen($url));
                $href = preg_match('~^https?://~i', $url) === 1 ? $url : 'https://'.$url;
                $safeHref = $this->safeUrl($href, true);
            }

            if ($safeHref === '') {
                $fragment->appendChild($document->createTextNode($label !== '' ? $label : $whole));
            } else {
                $anchor = $document->createElement('a');
                $anchor->setAttribute('href', $safeHref);
                $anchor->setAttribute('target', '_blank');
                $anchor->setAttribute('rel', 'noopener noreferrer');
                $anchor->appendChild($document->createTextNode($label !== '' ? $label : $url));
                $fragment->appendChild($anchor);
                if ($tail !== '') { $fragment->appendChild($document->createTextNode($tail)); }
            }
            $cursor = $offset + strlen($whole);
        }
        if ($cursor < strlen($text)) { $fragment->appendChild($document->createTextNode(substr($text, $cursor))); }
        $textNode->parentNode?->replaceChild($fragment, $textNode);
    }

    private function linkPattern(): string
    {
        // Order matters: markdown, then scheme/www, then email, then bare domain.
        // Email must precede the bare-domain branch, otherwise the local part of
        // "bob.smith+1@x.co" is consumed as the domain "bob.smith".
        return '~(?<![\w@])(?:'
            .'\[([^\]\r\n]{1,200})\]\(((?:https?://|www\.)[^\s<>)]*)\)'      // 1 label, 2 target
            .'|((?:https?://|www\.)[^\s<>]+)'                                // 3 scheme or www
            .'|([a-z0-9._%+\-]+@(?:[a-z0-9\-]+\.)+[a-z]{2,63})'              // 4 email
            .'|((?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}(?:/[^\s<>]*)?)' // 5 bare domain
            .')~iux';
    }

    /**
     * Sanitize a reply body for raw rendering and mark it done.
     *
     * Replies used to render escaped, so markup showed verbatim. They now go through the
     * same allowlist as answers. Existing rows carry sanitized_at = NULL and are cleaned
     * on first render and persisted, so the cost is paid once per row.
     */
    public function sanitizeReply(object $comment): string
    {
        $clean = $this->sanitizeHtml($comment->body ?? '');
        if (property_exists($comment, 'sanitized_at') && $comment->sanitized_at === null) {
            DB::table('answer_comments')->where('id', $comment->id)->update(['body' => $clean, 'sanitized_at' => now()]);
            $comment->sanitized_at = now();
        }
        $comment->body = $clean;

        return $clean;
    }

    /** Sanitize a body destined for a new reply (write path). */
    public function sanitizeReplyBody(?string $body): string
    {
        return $this->sanitizeHtml($body);
    }

    private function cleanChildren(DOMNode $parent): void
    {
        $allowed = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'span', 'ul', 'ol', 'li', 'h2', 'h3', 'h4', 'blockquote', 'code', 'pre', 'a', 'img', 'video', 'source', 'table', 'thead', 'tbody', 'tr', 'td', 'th', 'iframe'];
        foreach (iterator_to_array($parent->childNodes) as $node) {
            if ($node->nodeType === XML_COMMENT_NODE || $node->nodeType === XML_PI_NODE) { $parent->removeChild($node); continue; }
            if (! $node instanceof DOMElement) { continue; }
            $tag = strtolower($node->tagName);
            if (in_array($tag, ['object', 'embed'], true)) {
                $parent->removeChild($node); continue;
            }
            $this->cleanChildren($node);
            if ($tag === 'iframe') {
                // An embed is only as good as its origin, so the host is allowlisted rather
                // than trusted. Everything else on the tag (onload, frameborder, style,
                // referrerpolicy, stray width/height) is dropped and re-stamped.
                $frame = $this->safeIframeSrc($node->getAttribute('src'));
                if ($frame === '') { $parent->removeChild($node); continue; }
                foreach (iterator_to_array($node->attributes) as $attribute) { $node->removeAttribute($attribute->name); }
                $node->setAttribute('src', $frame);
                $node->setAttribute('loading', 'lazy');
                $node->setAttribute('width', '560');
                $node->setAttribute('height', '315');
                continue;
            }
            if (! in_array($tag, $allowed, true)) {
                while ($node->firstChild) { $parent->insertBefore($node->firstChild, $node); }
                $parent->removeChild($node); continue;
            }
            $href = $tag === 'a' ? $this->safeUrl($node->getAttribute('href'), true) : '';
            // An anchor with no usable href is invisible to readers. Unwrap it so its text
            // can be re-detected by the linkifier — this is how every cardexmarket.shop link
            // was stored while the host was being dropped from hrefs.
            if ($tag === 'a' && $href === '') { $this->unwrap($node); continue; }
            $src = in_array($tag, ['img', 'source', 'video'], true) ? $this->safeUrl($node->getAttribute('src')) : '';
            $alt = $tag === 'img' ? $node->getAttribute('alt') : '';
            // Class names are kept: they are the only way content can ask for styling without
            // a style attribute. Values are restricted to a harmless charset.
            $class = $this->safeClass($node->getAttribute('class'));
            foreach (iterator_to_array($node->attributes) as $attribute) { $node->removeAttribute($attribute->name); }
            if ($class !== '') { $node->setAttribute('class', $class); }
            if ($href !== '') { $node->setAttribute('href', $href); $node->setAttribute('target', '_blank'); $node->setAttribute('rel', 'noopener noreferrer'); }
            if ($src !== '') { $node->setAttribute('src', $src); }
            if ($tag === 'img') { $node->setAttribute('alt', $alt); $node->setAttribute('loading', 'lazy'); }
            if ($tag === 'video') { $node->setAttribute('controls', 'controls'); $node->setAttribute('preload', 'metadata'); }
            if (in_array($tag, ['img', 'source'], true) && $src === '') { $parent->removeChild($node); }
        }
    }

    /** Replace an element with its children, keeping the text in place. */
    private function unwrap(DOMElement $node): void
    {
        $parent = $node->parentNode;
        if (! $parent) { return; }
        foreach (iterator_to_array($node->childNodes) as $child) { $parent->insertBefore($child, $node); }
        $parent->removeChild($node);
    }

    private function safeUrl(string $url, bool $link = false): string
    {
        $url = html_entity_decode(trim($url), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if ($url === '' || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) { return ''; }
        if ($link && str_starts_with(strtolower($url), 'mailto:')) { return filter_var(substr($url, 7), FILTER_VALIDATE_EMAIL) ? $url : ''; }
        if (! preg_match('~^(?:https?://|/[^/])~i', $url)) { return ''; }
        $parts = parse_url($url);
        if ($parts === false || isset($parts['user']) || isset($parts['pass'])) { return ''; }
        $host = strtolower((string) ($parts['host'] ?? ''));
        // cardexmarket.shop is a mirror host: keep the absolute URL instead of rewriting it
        // to the local app URL. This used to return '' and silently dropped the href, which
        // made every cardexmarket.shop link render as dead text.
        if ($host === 'cardexmarket.shop' || str_ends_with($host, '.cardexmarket.shop')) { return $url; }
        return app_media_url($url);
    }

    /** Sanitise a class attribute: word chars, dashes, underscores and spaces only. */
    private function safeClass(string $class): string
    {
        $class = trim($class);
        if ($class === '' || strlen($class) > 160) {
            return '';
        }

        return preg_match('/^[A-Za-z0-9_\- ]+$/', $class) === 1 ? $class : '';
    }

    /**
     * Validate an iframe src against a strict https host allowlist.
     *
     * The site ships `video` support, so a YouTube/Vimeo pasted from the share dialog
     * should survive; anything else originating elsewhere is dropped rather than framed.
     * Returns the normalised absolute URL, or '' to drop the element.
     */
    private function safeIframeSrc(string $url): string
    {
        $url = html_entity_decode(trim($url), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if ($url === '') { return ''; }
        if (str_starts_with($url, '//')) { $url = 'https:'.$url; }
        $parts = parse_url($url);
        if ($parts === false || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) { return ''; }
        if (strtolower($parts['scheme'] ?? '') !== 'https') { return ''; }
        $host = strtolower($parts['host']);
        foreach (['youtube.com', 'youtube-nocookie.com', 'vimeo.com'] as $domain) {
            if ($host === $domain || str_ends_with($host, '.'.$domain)) { return $url; }
        }
        return '';
    }
}
