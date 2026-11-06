<?php

namespace App\Http\Controllers;

use App\Services\MarketplaceAdService;
use App\Services\MarketplaceAdWebp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AdminAdvertisementsController extends Controller
{
    public function index(): View
    {
        $placements = DB::table('marketplace_ad_placements')->orderBy('id')->get();
        $creatives = DB::table('marketplace_ad_creatives')->orderByDesc('created_at')->get();
        $global = DB::table('marketplace_ad_settings')->where('id', 1)->first();
        $ads = app(MarketplaceAdService::class);

        $placements->each(function (object $placement) use ($ads): void {
            $placement->rotation_creatives = DB::table('marketplace_ad_placement_creatives as pc')
                ->join('marketplace_ad_creatives as c', 'c.id', '=', 'pc.creative_id')
                ->where('pc.placement_id', $placement->id)
                ->select('c.id', 'c.name', 'c.destination_url', 'pc.device', 'pc.sort_order')
                ->orderBy('pc.device')->orderBy('pc.sort_order')->get();
            $desktopRotation = $placement->rotation_creatives->where('device', 'desktop')->sortBy('sort_order')->pluck('id')->unique()->values();
            $mobileRotation = $placement->rotation_creatives->where('device', 'mobile')->sortBy('sort_order')->pluck('id')->unique()->values();
            $placement->rotation_creative_ids = ($desktopRotation->isNotEmpty() ? $desktopRotation : $mobileRotation)->take(10);
            $resolved = $placement->enabled ? $ads->forPlacement($placement->placement_key) : null;
            $placement->live_devices = array_values(array_filter(['mobile', 'desktop'], fn (string $device): bool => ! empty($resolved[$device])));
        });

        $creatives->each(function (object $creative) use ($placements, $ads): void {
            $creative->displayed_at = [];
            foreach ($placements as $placement) {
                if (! $placement->enabled) {
                    continue;
                }
                foreach ($placement->rotation_creatives->where('id', (int) $creative->id) as $rotationAssignment) {
                    $creative->displayed_at[] = $placement->name.' · '.$rotationAssignment->device.' rotation';
                }
                $resolved = $ads->forPlacement($placement->placement_key);
                foreach (['mobile', 'desktop'] as $device) {
                    if ((int) ($resolved[$device]['creative']->id ?? 0) === (int) $creative->id) {
                        $creative->displayed_at[] = $placement->name.' · '.$device;
                    }
                }
            }
            $creative->displayed_at = array_values(array_unique($creative->displayed_at));
        });

        return view('admin.advertisements.index', compact('placements', 'creatives', 'global'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'alt_text' => ['required', 'string', 'max:240'],
            'destination_url' => ['required', 'string', 'max:2048', 'url'],
            'gif' => ['required', 'file'],
        ]);
        if (! app(MarketplaceAdService::class)->validDestination($data['destination_url'])) {
            return back()->withErrors(['destination_url' => 'Enter a valid HTTP(S) destination URL.'])->withInput();
        }

        $imageInfo = $this->validateAdImage($request->file('gif'));
        $fileName = pathinfo($request->file('gif')->getClientOriginalName(), PATHINFO_FILENAME);
        $name = Str::limit(trim(preg_replace('/[^\\pL\\pN _.-]+/u', '', $fileName) ?: 'Advertisement'), 120, '');
        $imagePath = $this->storePrivate($request->file('gif'), $imageInfo['extension']);
        [$webpPath, $webpBytes, $stillPath] = $this->makeWebpSiblings($imagePath, $imageInfo['extension']);

        DB::table('marketplace_ad_creatives')->insert([
            'public_id' => (string) Str::uuid(),
            'name' => $name,
            'alt_text' => $data['alt_text'],
            'destination_url' => $data['destination_url'],
            'gif_path' => $imagePath,
            'webp_path' => $webpPath,
            'still_path' => $stillPath,
            'fallback_path' => null,
            'gif_width' => $imageInfo['width'],
            'gif_height' => $imageInfo['height'],
            'gif_frames' => $imageInfo['frames'],
            'gif_bytes' => $imageInfo['bytes'],
            'webp_bytes' => $webpBytes,
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return back()->with('status', 'Ad image uploaded active. Assign it to a placement to display it.');
    }

    public function uploadForPlacement(Request $request, string $key): RedirectResponse
    {
        $placement = DB::table('marketplace_ad_placements')->where('placement_key', $key)->firstOrFail();
        $data = $request->validate([
            'destination_url' => ['required', 'string', 'max:2048', 'url'],
            'gif' => ['required', 'file'],
        ]);
        abort_unless(app(MarketplaceAdService::class)->validDestination($data['destination_url']), 422, 'Enter a valid HTTP(S) destination URL.');

        $imageInfo = $this->validateAdImage($request->file('gif'));
        $fileName = pathinfo($request->file('gif')->getClientOriginalName(), PATHINFO_FILENAME);
        $name = Str::limit(trim(preg_replace('/[^\\pL\\pN _.-]+/u', '', $fileName) ?: $placement->name), 120, '');
        $imagePath = $this->storePrivate($request->file('gif'), $imageInfo['extension']);
        [$webpPath, $webpBytes, $stillPath] = $this->makeWebpSiblings($imagePath, $imageInfo['extension']);

        $addedToRotation = false;
        try {
            DB::transaction(function () use ($placement, $data, $imageInfo, $imagePath, $name, $webpPath, $webpBytes, $stillPath, &$addedToRotation): void {
                $creativeId = DB::table('marketplace_ad_creatives')->insertGetId([
                    'public_id' => (string) Str::uuid(),
                    'name' => $name,
                    'alt_text' => $name,
                    'destination_url' => $data['destination_url'],
                    'gif_path' => $imagePath,
                    'webp_path' => $webpPath,
                    'still_path' => $stillPath,
                    'fallback_path' => null,
                    'gif_width' => $imageInfo['width'],
                    'gif_height' => $imageInfo['height'],
                    'gif_frames' => $imageInfo['frames'],
                    'gif_bytes' => $imageInfo['bytes'],
                    'webp_bytes' => $webpBytes,
                    'active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                DB::table('marketplace_ad_placements')->where('id', $placement->id)->update([
                    'enabled' => true,
                    'mobile_enabled' => (bool) $placement->mobile_supported,
                    'desktop_enabled' => (bool) $placement->desktop_supported,
                    'shared_enabled' => true,
                    'updated_at' => now(),
                ]);

                $devices = array_values(array_filter(['mobile', 'desktop'], fn (string $device): bool => (bool) $placement->{$device.'_supported'}));
                $hasRotationRoom = collect($devices)->every(fn (string $device): bool => DB::table('marketplace_ad_placement_creatives')
                    ->where('placement_id', $placement->id)->where('device', $device)->count() < 10);
                if ($hasRotationRoom) {
                    foreach ($devices as $device) {
                        $sortOrder = (int) DB::table('marketplace_ad_placement_creatives')
                            ->where('placement_id', $placement->id)->where('device', $device)->max('sort_order');
                        DB::table('marketplace_ad_placement_creatives')->insertOrIgnore([
                            'placement_id' => $placement->id,
                            'creative_id' => $creativeId,
                            'device' => $device,
                            'sort_order' => $sortOrder + 1,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                    $addedToRotation = true;
                }
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($imagePath);
            throw $exception;
        }

        return redirect()->to(app_url('admin/advertisements').'?placement='.$key.'#placement-rotation')
            ->with('status', $addedToRotation
                ? 'Ad image added to the '.$placement->name.' rotation. The placement is enabled.'
                : 'Ad image uploaded to the library. This placement already has 10 rotation slots; replace or clear a slot to add it.');
    }

    public function updateRotation(Request $request, string $key): RedirectResponse
    {
        $placement = DB::table('marketplace_ad_placements')->where('placement_key', $key)->firstOrFail();
        $data = $request->validate([
            'creative_ids' => ['nullable', 'array', 'max:10'],
            'creative_ids.*' => ['nullable', 'integer', 'exists:marketplace_ad_creatives,id'],
        ]);
        $creativeIds = array_values(array_unique(array_filter(array_map('intval', $data['creative_ids'] ?? []))));
        if ($creativeIds) {
            $ads = app(MarketplaceAdService::class);
            foreach ($creativeIds as $creativeId) {
                $creative = DB::table('marketplace_ad_creatives')->where('id', $creativeId)->first();
                if (! $creative || ! $creative->active || ! $ads->validDestination($creative->destination_url)
                    || ! $creative->gif_path || ! Storage::disk('local')->exists($creative->gif_path)) {
                    return back()->withErrors(['rotation' => 'Each selected slot needs an active ad with an existing image and valid destination.'])->withInput();
                }
            }
        }

        $repeatableFeeds = ['homepage_feed', 'topic_feed', 'search_feed', 'member_feed', 'question_answers'];
        $mobileRepeat = (int) $placement->repeat_mobile_after;
        $desktopRepeat = (int) $placement->repeat_desktop_after;
        if ($creativeIds && in_array($key, $repeatableFeeds, true)) {
            if ($mobileRepeat < 1) {
                $mobileRepeat = max(3, (int) $placement->first_mobile_after);
            }
            if ($desktopRepeat < 1) {
                $desktopRepeat = max(3, (int) $placement->first_desktop_after);
                $desktopRepeat = (int) (ceil($desktopRepeat / 3) * 3);
            }
        }

        DB::transaction(function () use ($placement, $creativeIds, $mobileRepeat, $desktopRepeat): void {
            DB::table('marketplace_ad_placement_creatives')->where('placement_id', $placement->id)->delete();
            $firstCreative = $creativeIds[0] ?? null;
            DB::table('marketplace_ad_placements')->where('id', $placement->id)->update([
                'enabled' => count($creativeIds) > 0,
                'mobile_enabled' => (bool) $placement->mobile_supported && count($creativeIds) > 0,
                'desktop_enabled' => (bool) $placement->desktop_supported && count($creativeIds) > 0,
                'mobile_creative_id' => $placement->mobile_supported ? $firstCreative : null,
                'desktop_creative_id' => $placement->desktop_supported ? $firstCreative : null,
                'shared_creative_id' => null,
                'repeat_mobile_after' => $mobileRepeat,
                'repeat_desktop_after' => $desktopRepeat,
                'updated_at' => now(),
            ]);

            foreach (['mobile', 'desktop'] as $device) {
                if (! $placement->{$device.'_supported'}) {
                    continue;
                }
                foreach ($creativeIds as $sortOrder => $creativeId) {
                    DB::table('marketplace_ad_placement_creatives')->insert([
                        'placement_id' => $placement->id,
                        'creative_id' => $creativeId,
                        'device' => $device,
                        'sort_order' => $sortOrder,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        });

        return redirect()->to(app_url('admin/advertisements').'?placement='.$key.'#placement-rotation')
            ->with('status', $creativeIds
                ? 'Saved '.count($creativeIds).' ad slots and enabled the '.$placement->name.' placement. The rotation returns to ad 1 after ad 10.'
                : 'Cleared the '.$placement->name.' ad rotation.');
    }

    public function update(Request $request, int $creative): RedirectResponse
    {
        $row = DB::table('marketplace_ad_creatives')->where('id', $creative)->firstOrFail();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'alt_text' => ['required', 'string', 'max:240'],
            'destination_url' => ['nullable', 'string', 'max:2048'],
            'active' => ['nullable', 'boolean'],
        ]);
        $active = $request->boolean('active');
        $destination = $data['destination_url'] ?: null;
        if ($active && (! app(MarketplaceAdService::class)->validDestination($destination) || ! $row->gif_path || ! Storage::disk('local')->exists($row->gif_path))) {
            return back()->withErrors(['active' => 'To activate this ad, provide a valid HTTP(S) destination and an existing image file.'])->withInput();
        }

        DB::table('marketplace_ad_creatives')->where('id', $creative)->update([
            'name' => $data['name'],
            'alt_text' => $data['alt_text'],
            'destination_url' => $destination,
            'active' => $active,
            'updated_at' => now(),
        ]);

        return back()->with('status', $active ? 'Advertisement activated.' : 'Advertisement details saved; it is inactive.');
    }

    public function replace(Request $request, int $creative): RedirectResponse
    {
        $row = DB::table('marketplace_ad_creatives')->where('id', $creative)->firstOrFail();
        $request->validate([
            'gif' => ['required', 'file'],
            'fallback' => ['nullable', 'file', 'max:'.config('marketplace_ads.max_upload_kb')],
        ]);
        $imageInfo = $this->validateAdImage($request->file('gif'));
        $fallbackInfo = $request->file('fallback') ? $this->validateFallback($request->file('fallback')) : null;
        $imagePath = $this->storePrivate($request->file('gif'), $imageInfo['extension']);
        [$webpPath, $webpBytes, $stillPath] = $this->makeWebpSiblings($imagePath, $imageInfo['extension']);
        $fallbackPath = $request->file('fallback') ? $this->storePrivate($request->file('fallback'), $fallbackInfo['extension']) : $row->fallback_path;

        DB::table('marketplace_ad_creatives')->where('id', $creative)->update([
            'gif_path' => $imagePath,
            'webp_path' => $webpPath,
            'still_path' => $stillPath,
            'fallback_path' => $fallbackPath,
            'gif_width' => $imageInfo['width'],
            'gif_height' => $imageInfo['height'],
            'gif_frames' => $imageInfo['frames'],
            'gif_bytes' => $imageInfo['bytes'],
            'webp_bytes' => $webpBytes,
            'updated_at' => now(),
        ]);
        if ($row->gif_path && $row->gif_path !== $imagePath) {
            Storage::disk('local')->delete($row->gif_path);
        }
        if (($row->webp_path ?? null) && $row->webp_path !== $webpPath) {
            Storage::disk('local')->delete($row->webp_path);
        }
        if (($row->still_path ?? null) && $row->still_path !== $stillPath) {
            Storage::disk('local')->delete($row->still_path);
        }
        if ($request->file('fallback') && $row->fallback_path) {
            Storage::disk('local')->delete($row->fallback_path);
        }

        return back()->with('status', 'Ad image replaced. Existing assignments remain in place.');
    }

    public function destroy(int $creative): RedirectResponse
    {
        $row = DB::transaction(function () use ($creative) {
            $row = DB::table('marketplace_ad_creatives')->where('id', $creative)->lockForUpdate()->firstOrFail();

            DB::table('marketplace_ad_placement_creatives')->where('creative_id', $creative)->delete();
            DB::table('marketplace_ad_placements')
                ->where(function ($query) use ($creative): void {
                    $query->where('mobile_creative_id', $creative)
                        ->orWhere('desktop_creative_id', $creative)
                        ->orWhere('shared_creative_id', $creative);
                })
                ->update([
                    'mobile_creative_id' => DB::raw('IF(mobile_creative_id = '.(int) $creative.', NULL, mobile_creative_id)'),
                    'desktop_creative_id' => DB::raw('IF(desktop_creative_id = '.(int) $creative.', NULL, desktop_creative_id)'),
                    'shared_creative_id' => DB::raw('IF(shared_creative_id = '.(int) $creative.', NULL, shared_creative_id)'),
                ]);
            DB::table('marketplace_ad_settings')->where('global_creative_id', $creative)->update([
                'global_creative_id' => null,
                'global_enabled' => false,
                'updated_at' => now(),
            ]);
            DB::table('marketplace_ad_creatives')->where('id', $creative)->delete();

            return $row;
        });
        Storage::disk('local')->delete(array_filter([$row->gif_path, $row->webp_path ?? null, $row->still_path ?? null, $row->fallback_path]));

        return back()->with('status', 'Advertisement deleted from placements and global settings.');
    }

    public function updatePlacement(Request $request, string $key): RedirectResponse
    {
        $placement = DB::table('marketplace_ad_placements')->where('placement_key', $key)->firstOrFail();
        $data = $request->validate([
            'mobile_creative_id' => ['nullable', 'integer', 'exists:marketplace_ad_creatives,id'],
            'desktop_creative_id' => ['nullable', 'integer', 'exists:marketplace_ad_creatives,id'],
            'shared_creative_id' => ['nullable', 'integer', 'exists:marketplace_ad_creatives,id'],
            'first_mobile_after' => ['required', 'integer', 'min:0', 'max:100'],
            'first_desktop_after' => ['required', 'integer', 'min:0', 'max:100'],
            'repeat_mobile_after' => ['required', 'integer', 'min:0', 'max:100'],
            'repeat_desktop_after' => ['required', 'integer', 'min:0', 'max:100'],
        ]);

        if (in_array($key, ['homepage_feed', 'member_feed'], true)) {
            foreach (['first_desktop_after', 'repeat_desktop_after'] as $field) {
                if ($data[$field] > 0) {
                    $data[$field] = (int) (ceil($data[$field] / 3) * 3);
                }
            }
        }

        $changedDeviceAssignments = array_filter(['mobile', 'desktop'], function (string $device) use ($placement, $data): bool {
            $field = $device.'_creative_id';
            return (int) ($placement->{$field} ?? 0) !== (int) ($data[$field] ?? 0);
        });

        DB::table('marketplace_ad_placements')->where('id', $placement->id)->update([
            'enabled' => $request->boolean('enabled'),
            'mobile_enabled' => $request->boolean('mobile_enabled'),
            'desktop_enabled' => $request->boolean('desktop_enabled'),
            'shared_enabled' => $request->boolean('shared_enabled'),
            'mobile_shared_fallback' => $request->boolean('mobile_shared_fallback'),
            'desktop_shared_fallback' => $request->boolean('desktop_shared_fallback'),
            'use_global' => $request->boolean('use_global'),
            'mobile_creative_id' => $data['mobile_creative_id'] ?: null,
            'desktop_creative_id' => $data['desktop_creative_id'] ?: null,
            'shared_creative_id' => $data['shared_creative_id'] ?: null,
            'first_mobile_after' => $data['first_mobile_after'],
            'first_desktop_after' => $data['first_desktop_after'],
            'repeat_mobile_after' => $data['repeat_mobile_after'],
            'repeat_desktop_after' => $data['repeat_desktop_after'],
            'updated_at' => now(),
        ]);

        foreach ($changedDeviceAssignments as $device) {
            DB::table('marketplace_ad_placement_creatives')->where('placement_id', $placement->id)->where('device', $device)->delete();
            if ($placement->{$device.'_supported'} && $request->boolean($device.'_enabled') && $data[$device.'_creative_id']) {
                DB::table('marketplace_ad_placement_creatives')->insert([
                    'placement_id' => $placement->id,
                    'creative_id' => (int) $data[$device.'_creative_id'],
                    'device' => $device,
                    'sort_order' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        return back()->with('status', 'Placement configuration saved. Ads show only when an active, valid creative resolves for that device.');
    }

    public function updateGlobal(Request $request): RedirectResponse
    {
        $data = $request->validate(['global_creative_id' => ['nullable', 'integer', 'exists:marketplace_ad_creatives,id']]);
        $creativeId = $data['global_creative_id'] ?: null;
        if ($request->boolean('global_enabled')) {
            $creative = $creativeId ? DB::table('marketplace_ad_creatives')->where('id', $creativeId)->first() : null;
            if (! $creative || ! $creative->active || ! app(MarketplaceAdService::class)->validDestination($creative->destination_url) || ! $creative->gif_path || ! Storage::disk('local')->exists($creative->gif_path)) {
                return back()->withErrors(['global_creative_id' => 'Select an active creative with an existing image and valid HTTP(S) destination before enabling the global creative.']);
            }
        }

        DB::table('marketplace_ad_settings')->where('id', 1)->update([
            'global_creative_id' => $creativeId,
            'global_enabled' => $request->boolean('global_enabled'),
            'updated_at' => now(),
        ]);

        return back()->with('status', 'Global creative settings saved. Global use remains opt-in per placement.');
    }

    public function applyGlobal(Request $request): RedirectResponse
    {
        $request->validate(['confirm_apply_all' => ['accepted']]);
        $global = DB::table('marketplace_ad_settings')->where('id', 1)->first();
        $creative = $global?->global_creative_id ? DB::table('marketplace_ad_creatives')->where('id', $global->global_creative_id)->first() : null;
        if (! $global?->global_enabled || ! $creative || ! $creative->active || ! app(MarketplaceAdService::class)->validDestination($creative->destination_url) || ! $creative->gif_path || ! Storage::disk('local')->exists($creative->gif_path)) {
            return back()->withErrors(['global_creative_id' => 'Choose and enable a valid global creative before applying it to placements.']);
        }

        DB::table('marketplace_ad_placements')->where('mobile_supported', true)->orWhere('desktop_supported', true)->update([
            'use_global' => true,
            'updated_at' => now(),
        ]);

        return back()->with('status', 'Global creative enabled as an explicit fallback for compatible placements. Individual assignments still take precedence.');
    }

    public function publicMedia(string $publicId, string $variant, MarketplaceAdService $ads): BinaryFileResponse
    {
        $creative = $ads->publicCreative($publicId, $variant);
        abort_unless($creative, 404);
        $path = $this->variantPath($creative, $variant);
        abort_unless($path, 404);

        // `s-maxage` is the shared/edge directive and `max-age` the browser directive, so the
        // edge TTL is named explicitly instead of being inferred from max-age. The browser
        // window stays at an hour because this URL is keyed by public_id and is reused when
        // an admin replaces the image, so `immutable` only holds inside that window; the
        // stale-while-revalidate lets the edge answer instantly while it refreshes.
        return response()->file(Storage::disk('local')->path($path), [
            'Content-Type' => $this->adImageMime($path),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=3600, s-maxage=3600, stale-while-revalidate=600, immutable',
            'Content-Disposition' => 'inline; filename="'.$publicId.'-'.$variant.'.'.pathinfo($path, PATHINFO_EXTENSION).'"',
        ]);
    }

    public function adminPreview(int $creative, string $variant): BinaryFileResponse
    {
        abort_unless(in_array($variant, ['gif', 'webp', 'still', 'fallback'], true), 404);
        $row = DB::table('marketplace_ad_creatives')->where('id', $creative)->firstOrFail();
        $path = $this->variantPath($row, $variant);
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        $response = response()->file(Storage::disk('local')->path($path), [
            'Content-Type' => $this->adImageMime($path),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline; filename="preview.'.pathinfo($path, PATHINFO_EXTENSION).'"',
        ]);
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');

        return $response;
    }

    private function fallbackMime(string $path): string
    {
        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => 'application/octet-stream',
        };
    }

    private function adImageMime(string $path): string
    {
        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'gif' => 'image/gif',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'jpg', 'jpeg' => 'image/jpeg',
            default => 'application/octet-stream',
        };
    }

    /** Resolve the stored path for a media variant, so all four are served the same way. */
    private function variantPath(object $creative, string $variant): ?string
    {
        return match ($variant) {
            'gif' => $creative->gif_path,
            'webp' => $creative->webp_path ?? null,
            'still' => $creative->still_path ?? null,
            default => $creative->fallback_path,
        };
    }

    /**
     * Best effort: transcode a stored GIF into an animated WebP (primary, much lighter) and a
     * single frame still WebP (reduced motion). Returns [webpPath, webpBytes, stillPath]; any
     * entry is null when no converter is available, so the GIF stays the only source.
     *
     * @return array{0:?string,1:int,2:?string}
     */
    private function makeWebpSiblings(string $gifRelPath, string $extension): array
    {
        if ($extension !== '.gif') {
            return [null, 0, null];
        }
        $disk = Storage::disk('local');
        $gifAbs = $disk->path($gifRelPath);
        if (! is_file($gifAbs)) {
            return [null, 0, null];
        }
        $converter = app(MarketplaceAdWebp::class);

        $webpRel = null;
        $webpBytes = 0;
        if ($converter->animatedDriver() !== null) {
            $candidate = 'marketplace-ads/'.Str::uuid().'.webp';
            $candidateAbs = $disk->path($candidate);
            if ($converter->writeAnimated($gifAbs, $candidateAbs) && $converter->smallerThan($candidateAbs, $gifAbs)) {
                $webpRel = $candidate;
                $webpBytes = (int) filesize($candidateAbs);
            } else {
                @unlink($candidateAbs);
            }
        }

        $stillRel = null;
        if ($converter->stillAvailable()) {
            $candidate = 'marketplace-ads/'.Str::uuid().'.webp';
            $candidateAbs = $disk->path($candidate);
            if ($converter->writeStill($gifAbs, $candidateAbs)) {
                $stillRel = $candidate;
            } else {
                @unlink($candidateAbs);
            }
        }

        return [$webpRel, $webpBytes, $stillRel];
    }

    private function storePrivate(\Illuminate\Http\UploadedFile $file, string $extension): string
    {
        $path = 'marketplace-ads/'.Str::uuid().$extension;
        Storage::disk('local')->putFileAs('marketplace-ads', $file, basename($path));

        return $path;
    }

    /** Validate file content and animation blocks, not the user supplied extension. */
    private function validateAdImage(\Illuminate\Http\UploadedFile $file): array
    {
        $path = $file->getRealPath();
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        $image = @getimagesize($path);
        $imageTypes = [
            'image/gif' => ['type' => IMAGETYPE_GIF, 'extension' => '.gif'],
            'image/png' => ['type' => IMAGETYPE_PNG, 'extension' => '.png'],
            'image/webp' => ['type' => IMAGETYPE_WEBP, 'extension' => '.webp'],
        ];
        if (! isset($imageTypes[$mime]) || ! $image || ($image[2] ?? null) !== $imageTypes[$mime]['type']) {
            abort(422, 'Upload a valid GIF, PNG, or WebP image.');
        }
        $width = (int) $image[0];
        $height = (int) $image[1];
        if ($width < 1 || $height < 1) {
            abort(422, 'Image dimensions are invalid.');
        }
        $frames = 1;
        if ($mime === 'image/gif') {
            $frames = $this->gifFrameCount($path);
            if ($frames < 2) {
                abort(422, 'Upload an animated GIF with at least two image frames.');
            }
        }

        return ['width' => $width, 'height' => $height, 'frames' => $frames, 'bytes' => (int) $file->getSize(), 'extension' => $imageTypes[$mime]['extension']];
    }

    private function validateFallback(\Illuminate\Http\UploadedFile $file): array
    {
        $path = $file->getRealPath();
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        $image = @getimagesize($path);
        $mimeExtension = ['image/jpeg' => '.jpg', 'image/png' => '.png', 'image/webp' => '.webp'][$mime] ?? null;
        if (! $mimeExtension || ! $image || $image[0] > config('marketplace_ads.max_width') || $image[1] > config('marketplace_ads.max_height')) {
            abort(422, 'Fallback must be a valid JPEG, PNG, or WebP image within configured dimension limits.');
        }

        return ['extension' => $mimeExtension];
    }

    /** Parse GIF data sub-blocks, counting frames without mistaking compressed bytes for separators. */
    private function gifFrameCount(string $path): int
    {
        $data = @file_get_contents($path);
        if (! is_string($data) || strlen($data) < 14 || ! in_array(substr($data, 0, 6), ['GIF87a', 'GIF89a'], true)) {
            return 0;
        }
        $length = strlen($data);
        $packed = ord($data[10]);
        $offset = 13 + (($packed & 0x80) ? 3 * (1 << (($packed & 0x07) + 1)) : 0);
        $frames = 0;
        while ($offset < $length) {
            $marker = ord($data[$offset++]);
            if ($marker === 0x3B) {
                break;
            }
            if ($marker === 0x21) {
                if ($offset >= $length) return 0;
                $offset++;
                if (! $this->skipGifSubBlocks($data, $offset)) return 0;
                continue;
            }
            if ($marker !== 0x2C || $offset + 9 > $length) {
                return 0;
            }
            $framePacked = ord($data[$offset + 8]);
            $offset += 9;
            if ($framePacked & 0x80) {
                $offset += 3 * (1 << (($framePacked & 0x07) + 1));
            }
            if ($offset >= $length) return 0;
            $offset++;
            if (! $this->skipGifSubBlocks($data, $offset)) return 0;
            $frames++;
        }

        return $frames;
    }

    private function skipGifSubBlocks(string $data, int &$offset): bool
    {
        $length = strlen($data);
        while ($offset < $length) {
            $blockLength = ord($data[$offset++]);
            if ($blockLength === 0) return true;
            $offset += $blockLength;
            if ($offset > $length) return false;
        }

        return false;
    }
}
