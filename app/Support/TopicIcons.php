<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * Presentation for topic slugs.
 *
 * Two problems this solves on the discovery surfaces: the rails used to fall back
 * to one identical grid glyph for every topic (the slug-keyed map only knew a
 * dozen generic names), and the rails took topics alphabetically, so the first
 * thing a visitor saw was "3ds, accounts, acquiring".
 *
 * An administrator can override any icon from Admin -> Topics. The stored value is
 * free text ("credit-card", "bi-credit-card" or "bi bi-credit-card") and wins over
 * the map below.
 */
final class TopicIcons
{
    /** Used when a slug is not in the map and no admin override exists. */
    public const DEFAULT = 'chat-square-text';

    /**
     * Topics the discovery rails lead with, in the order a newcomer should meet them.
     * Chosen for interest and volume from the live topic list; unknown slugs are skipped.
     */
    public const FEATURED = [
        'carding', 'crypto', 'banks', 'opsec', 'cashout', 'cards', 'cardex', 'dark-web',
        'tools', 'security', 'fraud', 'markets', 'payments', 'skimming', 'drops', 'shops',
        'bank-logs', 'wallets', 'cardable-sites', 'non-vbv-cards', 'gift-cards', 'beginners',
    ];

    /** Landing-page topic pills, ordered for a useful first impression. */
    public const HOME_PILLS = [
        'carding', 'crypto', 'banks', 'opsec', 'security', 'privacy', 'dark-web', 'fraud',
        'identity', 'tools', 'payments', 'cards', 'cashout', 'bank-logs', 'wallets',
        'gift-cards', 'markets', 'shops', 'beginners',
    ];

    /** How many curated topics a discovery rail should show before "All topics". */
    public const RAIL_LIMIT = 12;

    /** Full Bootstrap Icons class for a topic, honouring an admin override. */
    public static function for(?string $override, string $slug): string
    {
        $value = trim((string) $override);

        return $value !== '' ? self::normalise($value) : 'bi bi-'.(self::ICONS[$slug] ?? self::DEFAULT);
    }

    /** Curated order first, then admin-featured topics, then the rest alphabetically. */
    public static function order(Collection $topics): Collection
    {
        return $topics->sortBy(static function (object $topic): array {
            $slug = (string) ($topic->slug ?? '');
            $curated = array_search($slug, self::FEATURED, true);
            if ($curated !== false) {
                return [0, $curated, ''];
            }
            $featured = (int) ($topic->featured ?? 0);
            $name = strtolower((string) ($topic->name ?? $slug));
            if ($featured > 0) {
                return [1, 1000 - min($featured, 999), $name];
            }

            return [2, 0, $name];
        })->values();
    }

    /** True when a slug has a dedicated icon in the map. */
    public static function has(string $slug): bool
    {
        return isset(self::ICONS[$slug]);
    }

    /** Coerce "shield", "bi-shield" or "bi bi-shield" into a safe class pair. */
    private static function normalise(string $value): string
    {
        // Split on anything that cannot appear in a class name, so a stray quote or
        // angle bracket from a hand-typed admin value cannot leak into the attribute.
        $parts = preg_split('/[^a-z0-9-]+/i', trim($value)) ?: [];
        $icon = null;
        $firstValid = null;
        foreach ($parts as $part) {
            if ($part === '' || strtolower($part) === 'bi') {
                continue;
            }
            if (str_starts_with($part, 'bi-')) {
                $icon = $part;
                break;
            }
            $firstValid ??= $part;
        }

        return 'bi '.($icon ?? 'bi-'.($firstValid ?? self::DEFAULT));
    }

    /** Slug => Bootstrap Icons name (without the "bi-" prefix). */
    private const ICONS = [
        // Cards, bank logs, cashout — the carding core.
        '3ds' => 'shield-check', 'accounts' => 'person-badge', 'acquiring' => 'bank2',
        'attribution' => 'fingerprint', 'authentication' => 'shield-lock', 'avs' => 'geo-alt',
        'atm' => 'cash-stack', 'bank-logs' => 'journal-text', 'banks' => 'bank',
        'bin-checker' => 'upc-scan', 'bins' => 'credit-card-2-front', 'cardable-sites' => 'shop-window',
        'cardex' => 'journal', 'carding' => 'credit-card', 'cards' => 'credit-card-2-back',
        'cashout' => 'cash-coin', 'credit' => 'credit-card', 'crossborder' => 'arrow-left-right',
        'custody' => 'safe2', 'cvv' => 'credit-card-2-front', 'declines' => 'x-circle',
        'disputes' => 'chat-left-text', 'drop' => 'box-arrow-down', 'drops' => 'boxes',
        'dumps' => 'stack', 'emv' => 'sim', 'escrow' => 'shield-check', 'fees' => 'receipt',
        'fullz' => 'person-vcard', 'gift-cards' => 'gift', 'giftcards' => 'gift',
        'issuing' => 'credit-card', 'kyc' => 'person-check', 'loyalty' => 'star',
        'non-vbv-cards' => 'shield-slash', 'nonvbv' => 'shield-slash', 'pin' => 'pin-angle',
        'automation' => 'robot', 'fingerprint' => 'fingerprint',

        // Crypto, markets and money.
        'altcoins' => 'coin', 'bitcoin' => 'currency-bitcoin', 'chains' => 'link-45deg',
        'crypto' => 'currency-bitcoin', 'crypto-accounts' => 'wallet2', 'defi' => 'coin',
        'derivatives' => 'graph-up', 'economics' => 'graph-up', 'exchange' => 'arrow-left-right',
        'finance' => 'graph-up-arrow', 'gambling' => 'dice-5', 'markets' => 'graph-up',
        'mining' => 'hammer', 'money' => 'cash-stack', 'nodes' => 'share',
        'payments' => 'cash-coin', 'pricing' => 'tag', 'refunds' => 'arrow-counterclockwise',
        'resale' => 'tag', 'stablecoins' => 'currency-dollar', 'trading' => 'graph-up-arrow',
        'transfers' => 'send', 'trends' => 'graph-up', 'wallets' => 'wallet2', 'web3' => 'currency-bitcoin',

        // Security, privacy and reversing.
        'apt' => 'crosshair', 'bug-bounty' => 'bug', 'c2' => 'broadcast',
        'certifications' => 'patch-check', 'cracking' => 'key', 'ctf' => 'flag',
        'dark-web' => 'eye-slash', 'darknet' => 'moon-stars', 'defence' => 'shield',
        'detection' => 'radar', 'dfir' => 'search', 'evasion' => 'eye', 'exploitation' => 'bug',
        'forensics' => 'search', 'fraud' => 'shield-exclamation', 'hacking' => 'bug',
        'hsm' => 'shield-lock', 'identity' => 'person-badge', 'malware' => 'virus',
        'mitm' => 'arrow-left-right', 'observability' => 'activity', 'opsec' => 'shield-check',
        'osint' => 'binoculars', 'passwords' => 'key', 'persistence' => 'pin-angle',
        'privacy' => 'incognito', 'quality' => 'patch-check', 'recon' => 'binoculars',
        'research' => 'search', 'reversing' => 'cpu', 'risk' => 'exclamation-triangle',
        'scams' => 'shield-exclamation', 'secrets' => 'key', 'security' => 'shield-lock',
        'skimming' => 'credit-card-2-back', 'tls' => 'lock', 'webauthn' => 'fingerprint',

        // Networking, infrastructure and platforms.
        'active-directory' => 'diagram-3', 'api' => 'braces', 'architecture' => 'bounding-box',
        'aws' => 'cloud', 'azure' => 'clouds', 'ble' => 'bluetooth', 'caching' => 'lightning',
        'checklist' => 'check2-square', 'cicd' => 'arrow-repeat', 'cloud' => 'cloud',
        'concurrency' => 'shuffle', 'containers' => 'box-seam', 'data' => 'database',
        'databases' => 'database', 'dev' => 'code-slash', 'disk' => 'device-hdd', 'dns' => 'globe2',
        'docker' => 'box-seam', 'evm' => 'cpu', 'firmware' => 'cpu', 'gcp' => 'cloud',
        'git' => 'git', 'hardware' => 'cpu', 'host' => 'hdd-network', 'infra' => 'server',
        'infrastructure' => 'server', 'interop' => 'diagram-2', 'iot' => 'wifi',
        'javascript' => 'filetype-js', 'jwt' => 'shield-lock', 'kerberos' => 'key',
        'kubernetes' => 'box-seam', 'l2' => 'layers', 'lab' => 'cup-hot', 'labs' => 'cup-hot',
        'languages' => 'code', 'linux' => 'ubuntu', 'logging' => 'journal-text', 'logic' => 'signpost-split',
        'logs' => 'journal-text', 'macos' => 'apple', 'memory' => 'memory', 'messaging' => 'chat-dots',
        'ml' => 'robot', 'mysql' => 'database', 'network' => 'diagram-3', 'networking' => 'diagram-3',
        'oauth' => 'key', 'oidc' => 'key', 'otp' => 'shield-lock', 'platforms' => 'grid-3x3-gap',
        'postgres' => 'database', 'protocols' => 'diagram-2', 'redis' => 'database',
        'saml' => 'shield-lock', 'scale' => 'arrows-angle-expand', 'scripting' => 'terminal',
        'serverless' => 'cloud', 'servers' => 'server', 'sheets' => 'table', 'software' => 'code-square',
        'source' => 'code-slash', 'sqlite' => 'database', 'standards' => 'book', 'storage' => 'hdd-stack',
        'switching' => 'arrow-left-right', 'systems' => 'cpu', 'tcp' => 'diagram-2',
        'technology' => 'cpu', 'telecom' => 'broadcast', 'terminals' => 'terminal', 'testing' => 'bug',
        'theory' => 'book', 'usb' => 'usb-plug', 'virt' => 'pc-display', 'voip' => 'telephone',
        'web' => 'globe2', 'web-tools' => 'wrench', 'wifi' => 'wifi', 'windows' => 'windows',
        'wireless' => 'wifi', 'xml' => 'filetype-xml',

        // Devices, mobile, radio and field hardware.
        'android' => 'android', 'aviation' => 'airplane', 'devices' => 'phone', 'embedded' => 'cpu',
        'engines' => 'gear-wide-connected', 'flashing' => 'lightning', 'gear' => 'tools',
        'ics' => 'toggle-on', 'ios' => 'apple', 'lightning' => 'lightning-charge',
        'mobile' => 'phone', 'mpos' => 'credit-card', 'ot' => 'gear-wide-connected',
        'physical' => 'box', 'radio' => 'broadcast', 'rf' => 'broadcast', 'rfid' => 'broadcast',
        'sdr' => 'broadcast', 'travel' => 'airplane',

        // Commerce, work and operations.
        'auto' => 'lightning-charge', 'business' => 'briefcase', 'career' => 'briefcase',
        'careers' => 'briefcase', 'compare' => 'sliders', 'enterprise' => 'building',
        'facilities' => 'building-gear', 'legal' => 'file-earmark-text', 'logistics' => 'truck',
        'market' => 'shop', 'orders' => 'receipt', 'pickup' => 'geo-alt', 'placement' => 'pin-map',
        'practice' => 'trophy', 'regulation' => 'bank', 'services' => 'gear', 'shop' => 'shop',
        'shops' => 'shop-window', 'sites' => 'globe2', 'socks' => 'plug', 'sourcing' => 'basket',
        'sports' => 'trophy', 'start' => 'play-circle', 'stores' => 'shop', 'supply-chain' => 'diagram-3',
        'troubleshooting' => 'tools', 'utilities' => 'gear', 'vendors' => 'people',

        // People, place and culture.
        'africa' => 'globe-americas', 'arts' => 'palette', 'asia' => 'globe-asia-australia',
        'australia' => 'globe-asia-australia', 'brazil' => 'globe-americas', 'canada' => 'globe-americas',
        'comms' => 'chat-dots', 'countries' => 'flag', 'culture' => 'people', 'dating' => 'heart',
        'education' => 'book', 'eu' => 'flag', 'events' => 'calendar-event', 'fingertips' => 'hand-index',
        'green' => 'flower1', 'gulf' => 'globe', 'health' => 'heart-pulse', 'india' => 'globe-asia-australia',
        'inner-game' => 'lightbulb', 'japan' => 'globe-asia-australia', 'latam' => 'globe-americas',
        'learning' => 'mortarboard', 'lifestyle' => 'tree', 'na' => 'globe-americas',
        'online-dating' => 'heart', 'politics' => 'globe', 'property' => 'house',
        'psychology' => 'lightbulb', 'regional' => 'geo', 'regions' => 'globe',
        'relationships' => 'people', 'science' => 'eyedropper', 'space' => 'globe', 'uk' => 'flag',

        // Reference, meta and loose ends.
        'analytics' => 'bar-chart', 'archive' => 'archive', 'basics' => 'mortarboard',
        'beginner' => 'mortarboard', 'beginners' => 'mortarboard', 'behaviour' => 'activity',
        'brazil-extra' => 'globe', 'browsers' => 'globe2', 'case' => 'file-earmark-text',
        'case-study' => 'file-earmark-text', 'cms' => 'file-richtext', 'collectibles' => 'gem',
        'context' => 'info-circle', 'core' => 'bullseye', 'deep' => 'arrow-down-circle',
        'definitions' => 'book', 'diary' => 'journal', 'documents' => 'file-earmark',
        'email' => 'envelope', 'expectations' => 'clipboard-check', 'forwarding' => 'arrow-right-short',
        'fundamentals' => 'mortarboard', 'general' => 'grid', 'glossary' => 'book-half',
        'history' => 'hourglass-split', 'insurance' => 'shield-check', 'lists' => 'list-ul',
        'media' => 'image', 'method' => 'tools', 'methods' => 'tools', 'metrics' => 'speedometer2',
        'misc' => 'three-dots', 'nft' => 'image', 'ops' => 'gear', 'paperwork' => 'file-text',
        'rails' => 'signpost-2', 'records' => 'journal', 'reply-page-fixtures' => 'chat-square-text',
        'routes' => 'signpost-split', 'schemes' => 'diagram-3', 'search' => 'search',
        'seo' => 'graph-up-arrow', 'tax' => 'receipt', 'text-game' => 'chat-square-text',
        'tools' => 'wrench-adjustable', 'verticals' => 'grid',

    ];
}
