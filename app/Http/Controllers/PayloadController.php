<?php

namespace App\Http\Controllers;

use App\Services\ActivityPopupPayload;
use App\Services\AdminSettings;
use App\Services\MarketplaceAdService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The two payloads that used to be inlined into every response, now small cacheable JSON so a
 * cached page and a fetched payload can be cached independently.
 */
class PayloadController extends Controller
{
    private const CACHE = 'public, max-age=60';

    /** The popup's event pool, trimmed to the fields the popup reads. */
    public function activityPopup(AdminSettings $settings): JsonResponse
    {
        $payload = app(ActivityPopupPayload::class)->build($settings) ?? ['events' => [], 'options' => []];

        return response()->json($payload)->header('Cache-Control', self::CACHE);
    }

    /** The ad rotation pools for the placements a page actually rendered, keyed by their ref. */
    public function adRotations(Request $request, MarketplaceAdService $ads): JsonResponse
    {
        $keys = array_values(array_filter(array_map('trim', explode(',', (string) $request->query('placements', '')))));

        return response()->json($ads->registryForKeys($keys))->header('Cache-Control', self::CACHE);
    }
}
