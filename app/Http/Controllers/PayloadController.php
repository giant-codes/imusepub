<?php

namespace App\Http\Controllers;

use App\Services\ActivityPopupPayload;
use App\Services\AdminSettings;
use App\Services\MarketplaceAdService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The two payloads that used to be inlined into every response, now small cacheable JSON so a
 * cached page and a fetched payload can be cached independently.
 */
class PayloadController extends Controller
{
    private const CACHE = 'public, max-age=60';

    /** Placements the client may ask for in one go; more than this is a caller bug. */
    private const MAX_PLACEMENTS = 12;

    /**
     * The popup's event pool, trimmed to the fields the popup reads.
     *
     * Public and cacheable for 60 s; the payload is visitor-independent, which is what makes the
     * public cache safe. If ad or event selection ever becomes per-user (frequency capping), the
     * visitor has to enter the cache key and this header has to drop `public`.
     */
    public function activityPopup(ActivityPopupPayload $payload, AdminSettings $settings): JsonResponse
    {
        /** @var array{events: mixed, options: mixed} $data */
        $data = Cache::remember(
            'activity.popup.json',
            60,
            static fn (): array => $payload->build($settings) ?? ['events' => [], 'options' => []],
        );

        return response()->json($data)->header('Cache-Control', self::CACHE);
    }

    /**
     * The ad rotation pools for the placements a page actually rendered, keyed by their ref.
     *
     * Public and cacheable for 60 s; keyed by the `placements` list (validated, capped at 12).
     * A public cache breaks the moment ad selection becomes per-user (frequency capping): the
     * payload would stop being visitor-independent and need the visitor in the cache key.
     */
    public function adRotations(Request $request, MarketplaceAdService $ads): JsonResponse
    {
        $keys = array_values(array_unique(array_filter(
            array_map('trim', explode(',', (string) $request->query('placements', ''))),
            static fn (string $key): bool => preg_match('/^[a-z0-9_-]{1,64}$/i', $key) === 1,
        )));

        $known = DB::table('marketplace_ad_placements')->whereIn('placement_key', $keys)->pluck('placement_key')->all();
        $unknown = array_values(array_diff($keys, $known));

        if ($unknown !== []) {
            return response()->json(['message' => 'Unknown placement: '.implode(', ', $unknown)], 400);
        }

        $keys = array_slice($keys, 0, self::MAX_PLACEMENTS);

        /** @var array<string, list<array<string, mixed>>> $registry */
        $registry = Cache::remember(
            'ads.rotations.'.md5(implode(',', $keys)),
            60,
            static fn (): array => $ads->registryForKeys($keys),
        );

        return response()->json($registry)->header('Cache-Control', self::CACHE);
    }
}
