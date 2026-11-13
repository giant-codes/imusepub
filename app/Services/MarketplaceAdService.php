<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class MarketplaceAdService
{
    /**
     * Rotation payloads emitted once per page, keyed by a short ref.
     *
     * The same payload is attached to the mobile and desktop anchor of a slot, so inlining the
     * JSON on both doubled it (151 KB of one 350 KB page). The anchors now carry `ref:<hash>`
     * and the page emits the registry once, at the end of the body.
     *
     * @var array<string, array>
     */
    /** @var array<string, list<array<string, mixed>>> */
    private array $rotationRegistry = [];

    /**
     * Register a payload and return its ref. Identical payloads share one ref.
     *
     * @param  list<array<string, mixed>>  $options
     */
    public function registerRotation(array $options): string
    {
        $options = array_values($options);
        $ref = substr(md5((string) json_encode($options, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG)), 0, 10);
        $this->rotationRegistry[$ref] = $options;

        return $ref;
    }

    /** @var array<string, array{mobile: list<array<string,mixed>>, desktop: list<array<string,mixed>>}> */
    private array $poolCache = [];

    /** @var array<string, true> placement keys whose pool this page rendered */
    private array $usedPlacements = [];

    /** @return list<string> */
    public function usedPlacements(): array
    {
        return array_keys($this->usedPlacements);
    }

    /**
     * Rebuild the registry for the given placement keys.
     *
     * Refs are content hashes, so a payload fetched later carries exactly the refs the page's
     * anchors point at.
     *
     * @param  list<string>  $keys
     * @return array<string, list<array<string, mixed>>>
     */
    public function registryForKeys(array $keys): array
    {
        foreach ($keys as $key) {
            foreach ($this->rotationPool($key) as $pool) {
                $this->registerPool($pool);
            }
        }

        return $this->rotationRegistry;
    }

    /**
     * The placement's full eligible rotation, unrotated.
     *
     * A slot's payload is this list rotated to that slot's index — and every slot on a page
     * shares the list, so the page can emit it once and give each anchor an offset instead of
     * repeating the JSON per anchor.
     *
     * @return array{mobile: list<array<string,mixed>>, desktop: list<array<string,mixed>>}
     */
    public function rotationPool(string $key): array
    {
        $this->usedPlacements[$key] = true;

        if (isset($this->poolCache[$key])) {
            return $this->poolCache[$key];
        }

        $placement = DB::table('marketplace_ad_placements')->where('placement_key', $key)->first();
        if (! $placement || ! $placement->enabled) {
            return $this->poolCache[$key] = ['mobile' => [], 'desktop' => []];
        }

        return $this->poolCache[$key] = $this->rotationWindow($placement, $key, ['mobile' => 0, 'desktop' => 0]);
    }

    /**
     * Register a pool and return its ref.
     *
     * @param  list<array<string, mixed>>  $pool
     */
    public function registerPool(array $pool): string
    {
        return $this->registerRotation($pool);
    }

    /** The registry as one JSON object, or null when the page rendered no ad at all. */
    public function rotationRegistryJson(): ?string
    {
        return $this->rotationRegistry === []
            ? null
            : (string) json_encode($this->rotationRegistry, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG);
    }

    /**
     * @param  array<string, int>  $rotationIndexes
     * @return array{mobile: array<string, mixed>|null, desktop: array<string, mixed>|null, mode: string}|null
     */
    public function forPlacement(string $key, int $rotationPosition = 0, ?array $rotationIndexes = null): ?array
    {
        $placement = DB::table('marketplace_ad_placements')->where('placement_key', $key)->first();
        if (! $placement || ! $placement->enabled) {
            return null;
        }

        $global = DB::table('marketplace_ad_settings')->where('id', 1)->first();
        $mobile = $placement->mobile_supported && $placement->mobile_enabled
            ? $this->resolve($placement, $global, 'mobile', $rotationIndexes['mobile'] ?? $this->rotationIndex($placement, 'mobile', $rotationPosition))
            : null;
        $desktop = $placement->desktop_supported && $placement->desktop_enabled
            ? $this->resolve($placement, $global, 'desktop', $rotationIndexes['desktop'] ?? $this->rotationIndex($placement, 'desktop', $rotationPosition))
            : null;

        if (! $mobile && ! $desktop) {
            return null;
        }

        return [
            'mobile' => $mobile,
            'desktop' => $desktop,
            'mode' => $mobile && $desktop ? 'both' : ($mobile ? 'mobile-only' : 'desktop-only'),
        ];
    }

    /**
     * Return the eligible creatives in a placement's rotation, beginning with the
     * creative selected for this slot. The browser uses these options to avoid
     * showing a visitor the same campaign repeatedly across placements.
     *
     * @return array{mobile:list<array<string,mixed>>,desktop:list<array<string,mixed>>}
     */
    public function rotationOptions(string $key, int $rotationPosition = 0): array
    {
        $placement = DB::table('marketplace_ad_placements')->where('placement_key', $key)->first();
        if (! $placement || ! $placement->enabled) {
            return ['mobile' => [], 'desktop' => []];
        }

        $startIndexes = [];
        foreach (['mobile', 'desktop'] as $device) {
            if ($placement->{$device.'_supported'} && $placement->{$device.'_enabled'}) {
                $startIndexes[$device] = $this->rotationIndex($placement, $device, $rotationPosition);
            }
        }

        return $this->rotationWindow($placement, $key, $startIndexes, $rotationPosition);
    }

    /**
     * One window of the rotation, starting at the given per-device index.
     *
     * @param  array<string, int>  $startIndexes
     * @return array{mobile:list<array<string,mixed>>,desktop:list<array<string,mixed>>}
     */
    private function rotationWindow(object $placement, string $key, array $startIndexes, int $rotationPosition = 0): array
    {
        $max = 1;
        foreach (['mobile', 'desktop'] as $device) {
            if ($placement->{$device.'_supported'} && $placement->{$device.'_enabled'}) {
                $max = max($max, count($this->rotationCreativeIds($placement, $device)));
            }
        }

        $options = ['mobile' => [], 'desktop' => []];
        $seen = ['mobile' => [], 'desktop' => []];
        foreach (range(0, $max - 1) as $step) {
            $rotationIndexes = [];
            foreach ($startIndexes as $device => $startIndex) {
                $rotationIndexes[$device] = $startIndex + $step;
            }
            $resolved = $this->forPlacement($key, $rotationPosition, $rotationIndexes);
            foreach (['mobile', 'desktop'] as $device) {
                $ad = $resolved[$device] ?? null;
                if (! $ad) {
                    continue;
                }

                $creative = $ad['creative'];
                // A campaign can have several distinct creatives that share one destination.
                // Use the creative ID so rotations can vary the artwork while still recognizing
                // the same creative when it is assigned to another placement.
                $campaign = (string) $creative->id;
                $option = [
                    'id' => (int) $creative->id,
                    'campaign' => $campaign,
                    'name' => (string) $creative->name,
                    'destination' => (string) $creative->destination_url,
                    'alt' => (string) $creative->alt_text,
                    'width' => (int) $creative->gif_width,
                    'height' => (int) $creative->gif_height,
                    'gif' => $ad['gif'],
                    'webp' => $ad['webp'] ?? null,
                    'still' => $ad['still'] ?? null,
                    'fallback' => $ad['fallback'] ?? null,
                ];
                if (! isset($seen[$device][$campaign])) {
                    $seen[$device][$campaign] = true;
                    $options[$device][] = $option;
                }
            }
        }

        return $options;
    }

    private function rotationIndex(object $placement, string $device, int $position): int
    {
        $first = (int) $placement->{'first_'.$device.'_after'};
        $repeat = (int) $placement->{'repeat_'.$device.'_after'};

        if ($placement->placement_key === 'question_detail_sidebar') {
            return max(0, $position);
        }

        if ($placement->placement_key === 'public_profile' || $placement->placement_key === 'topic_feed' && $device === 'mobile') {
            $second = $first + 3;
            if ($position <= $first) {
                return 0;
            }
            if ($position <= $second) {
                return 1;
            }

            return $repeat > 0 ? 2 + intdiv(max(0, $position - ($second + $repeat)), $repeat) : 1;
        }

        return $repeat > 0 && $position >= $first ? intdiv($position - $first, $repeat) : 0;
    }

    /** @return array{creative:object,gif:string,fallback:?string}|null */
    private function resolve(object $placement, ?object $global, string $device, int $rotation = 0): ?array
    {
        $creativeColumn = $device.'_creative_id';
        $enabledColumn = $device.'_enabled';
        $rotationIds = $this->rotationCreativeIds($placement, $device);
        $candidate = null;

        if ($rotationIds) {
            $eligible = array_values(array_filter($rotationIds, fn (int $id): bool => $this->eligible($id) !== null));
            if ($eligible) {
                $candidate = $this->eligible($eligible[$rotation % count($eligible)]);
            }
        } else {
            if ($placement->{$enabledColumn} && $placement->{$creativeColumn}) {
                $candidate = $this->eligible((int) $placement->{$creativeColumn});
            }

        }

        if (! $candidate && $placement->shared_enabled && $placement->{$device.'_shared_fallback'} && $placement->shared_creative_id) {
            $candidate = $this->eligible((int) $placement->shared_creative_id);
        }

        if (! $candidate && $placement->use_global && $global?->global_enabled && $global->global_creative_id) {
            $candidate = $this->eligible((int) $global->global_creative_id);
        }

        if (! $candidate) {
            return null;
        }

        $imageVersion = substr(hash('sha256', (string) $candidate->updated_at.'|'.$candidate->gif_path), 0, 12);
        $fallbackVersion = $candidate->fallback_path
            ? substr(hash('sha256', (string) $candidate->updated_at.'|'.$candidate->fallback_path), 0, 12)
            : null;
        $webpVersion = ($candidate->webp_path ?? null)
            ? substr(hash('sha256', (string) $candidate->updated_at.'|'.$candidate->webp_path), 0, 12)
            : null;
        $stillVersion = ($candidate->still_path ?? null)
            ? substr(hash('sha256', (string) $candidate->updated_at.'|'.$candidate->still_path), 0, 12)
            : null;

        return [
            'creative' => $candidate,
            'gif' => route('marketplace-ads.media', [$candidate->public_id, 'gif']).'?v='.$imageVersion,
            'webp' => ($candidate->webp_path ?? null) && Storage::disk('local')->exists($candidate->webp_path)
                ? route('marketplace-ads.media', [$candidate->public_id, 'webp']).'?v='.$webpVersion
                : null,
            'still' => ($candidate->still_path ?? null) && Storage::disk('local')->exists($candidate->still_path)
                ? route('marketplace-ads.media', [$candidate->public_id, 'still']).'?v='.$stillVersion
                : null,
            'fallback' => $candidate->fallback_path && Storage::disk('local')->exists($candidate->fallback_path)
                ? route('marketplace-ads.media', [$candidate->public_id, 'fallback']).'?v='.$fallbackVersion
                : null,
        ];
    }

    /** @return array<int, int> */
    private function rotationCreativeIds(object $placement, string $device): array
    {
        $enabledColumn = $device.'_enabled';

        return DB::table('marketplace_ad_placement_creatives')
            ->where('placement_id', $placement->id)->where('device', $device)
            ->orderBy('sort_order')->orderBy('id')->pluck('creative_id')
            ->map(fn ($id): int => (int) $id)
            ->filter(fn (int $id): bool => $id !== (int) ($placement->shared_creative_id ?? 0)
                || ((int) ($placement->{$device.'_creative_id'} ?? 0) === $id && $placement->{$enabledColumn})
                || ($placement->shared_enabled && $placement->{$device.'_shared_fallback'}))
            ->values()->all();
    }

    private function eligible(int $id): ?object
    {
        $creative = DB::table('marketplace_ad_creatives')->where('id', $id)->first();
        if (! $creative || ! $creative->active || ! $this->validDestination($creative->destination_url)) {
            return null;
        }
        if (! $creative->gif_path || ! Storage::disk('local')->exists($creative->gif_path)) {
            return null;
        }

        return $creative;
    }

    public function validDestination(?string $url): bool
    {
        if (! $url || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }
        $parts = parse_url($url);

        return is_array($parts)
            && isset($parts['scheme'], $parts['host'])
            && in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            && ! isset($parts['user']);
    }

    public function publicCreative(string $publicId, string $variant): ?object
    {
        if (! in_array($variant, ['gif', 'webp', 'still', 'fallback'], true)) {
            return null;
        }

        $creative = DB::table('marketplace_ad_creatives')->where('public_id', $publicId)->first();
        if (! $creative || ! $this->eligible((int) $creative->id)) {
            return null;
        }

        $referenced = false;
        foreach (DB::table('marketplace_ad_placements')->where('enabled', true)->get() as $placement) {
            foreach (['mobile', 'desktop'] as $device) {
                if ($placement->{$device.'_supported'} && $placement->{$device.'_enabled'}
                    && in_array((int) $creative->id, $this->rotationCreativeIds($placement, $device), true)) {
                    $referenced = true;
                    break 2;
                }
            }
            $resolved = $this->forPlacement($placement->placement_key);
            if (! $resolved) {
                continue;
            }
            foreach (['mobile', 'desktop'] as $device) {
                if ((int) ($resolved[$device]['creative']->id ?? 0) === (int) $creative->id) {
                    $referenced = true;
                    break 2;
                }
            }
        }

        if (! $referenced) {
            return null;
        }

        $path = match ($variant) {
            'gif' => $creative->gif_path,
            'webp' => $creative->webp_path ?? null,
            'still' => $creative->still_path ?? null,
            default => $creative->fallback_path,
        };
        if (! $path || ! Storage::disk('local')->exists($path)) {
            return null;
        }

        return $creative;
    }

    /** @return array<string,mixed> */
    public function placementFrequencies(object $placement): array
    {
        return [
            'mobile' => ['first' => (int) $placement->first_mobile_after, 'repeat' => (int) $placement->repeat_mobile_after],
            'desktop' => ['first' => (int) $placement->first_desktop_after, 'repeat' => (int) $placement->repeat_desktop_after],
        ];
    }

    /**
     * Return local card numbers for eligible feed slots; empty slots never affect card counts.
     *
     * @return array<int, array<string, bool>>
     */
    public function feedInsertions(string $key, int $offset, int $cardCount): array
    {
        $placement = DB::table('marketplace_ad_placements')->where('placement_key', $key)->first();
        $profileHeroSlot = $key === 'public_profile' && $offset === 0;
        if (! $placement || ! $placement->enabled || ($cardCount < 1 && ! $profileHeroSlot)) {
            return [];
        }
        $eligible = $this->forPlacement($key);
        if (! $eligible) {
            return [];
        }
        $positions = [];
        foreach (['mobile', 'desktop'] as $device) {
            if (! $eligible[$device]) {
                continue;
            }
            $first = (int) $placement->{'first_'.$device.'_after'};
            $repeat = (int) $placement->{'repeat_'.$device.'_after'};
            if ($key === 'public_profile') {
                if ($offset === 0) {
                    $positions[0][$device] = true;
                }
                if ($repeat > 0) {
                    for ($position = $repeat; $position <= $offset + $cardCount; $position += $repeat) {
                        if ($position > $offset) {
                            $positions[$position - $offset][$device] = true;
                        }
                    }
                }

                continue;
            }

            if ($key === 'topic_feed' && $device === 'mobile') {
                $second = $first + 3;
                $customPositions = [$first, $second];
                if ($repeat > 0) {
                    for ($next = $second + $repeat; $next <= $offset + $cardCount; $next += $repeat) {
                        $customPositions[] = $next;
                    }
                }
                foreach ($customPositions as $position) {
                    // Inside this branch the key is always topic_feed, so the profile hero slot
                    // this flag used to test for is already handled by the generic path below.
                    $isInitialProfileSlot = $position === 0 && $offset === 0;
                    if (($position > $offset || $isInitialProfileSlot) && $position <= $offset + $cardCount) {
                        $positions[$position - $offset][$device] = true;
                    }
                }

                continue;
            }

            if ($device === 'desktop' && in_array($key, ['homepage_feed', 'topic_feed', 'search_feed', 'member_feed'], true)) {
                if ($first > 0) {
                    $first = (int) (ceil($first / 3) * 3);
                }
                if ($repeat > 0) {
                    $repeat = (int) (ceil($repeat / 3) * 3);
                }
            }
            if ($first < 1) {
                continue;
            }
            $next = $first;
            if ($offset >= $next && $repeat > 0) {
                $next += (int) (ceil(($offset + 1 - $next) / $repeat) * $repeat);
            }
            while ($next <= $offset + $cardCount) {
                if ($next > $offset) {
                    $local = $next - $offset;
                    $positions[$local][$device] = true;
                }
                if ($repeat < 1) {
                    break;
                }
                $next += $repeat;
            }
        }

        return $positions;
    }

    public function isRelevantTopic(?object $topic): bool
    {
        if (! $topic) {
            return false;
        }
        $text = strtolower(($topic->slug ?? '').' '.($topic->name ?? ''));

        return (bool) preg_match('/\b(phone|phones|smartphone|smartphones|mobile|electronics|technology|tech|accessories)\b/', $text);
    }

    public function isRelevantSearch(string $query): bool
    {
        return (bool) preg_match('/\b(phone|phones|smartphone|smartphones|mobile|electronics|technology|tech|accessories|device|devices)\b/i', $query);
    }
}
