@extends('admin.layout')
@section('title', 'Advertisements')
@section('content')
@php
    $activeCount = $creatives->where('active', true)->count();
    $enabledCount = $placements->where('enabled', true)->count();
    $previewWidths = [360, 390, 430, 768, 1366, 1440, 1920];
    $rotationPlacementKey = old('rotation_placement_key', request()->query('placement', $placements->first()->placement_key ?? ''));
    $rotationOrdinals = ['1st ad', '2nd ad', '3rd ad', '4th ad', '5th ad', '6th ad', '7th ad', '8th ad', '9th ad', '10th ad'];
@endphp
<header class="q-admin-heading dq-ads-heading">
    <p>FIRST-PARTY MARKETPLACE</p><h1>Advertisement manager</h1>
    <span>Ad images are private until an active creative with a valid destination is explicitly assigned to an enabled placement.</span>
</header>

<div class="q-admin-stats dq-ads-stats">
    <article class="q-admin-stat"><span>Library creatives</span><strong>{{ $creatives->count() }}</strong></article>
    <article class="q-admin-stat"><span>Active creatives</span><strong>{{ $activeCount }}</strong></article>
    <article class="q-admin-stat"><span>Enabled placements</span><strong>{{ $enabledCount }}</strong></article>
</div>

<section class="q-admin-panel dq-ads-panel dq-ads-quick-panel" aria-labelledby="dq-quick-upload-title">
    <div class="q-admin-panel-heading"><h2 id="dq-quick-upload-title">Place an image</h2><span class="dq-ads-note">Choose a placement, add a GIF, PNG, or WebP image and click destination.</span></div>
    <form class="dq-ads-quick-upload" method="post" enctype="multipart/form-data" action="{{ app_url('admin/advertisements/placements/'.old('placement_key', $placements->first()->placement_key ?? '').'/upload') }}" data-ad-quick-upload>
        @csrf
        <label>Placement
            <select name="placement_key" required data-ad-placement-select>
                @foreach($placements as $placement)
                    <option value="{{ $placement->placement_key }}" data-upload-url="{{ app_url('admin/advertisements/placements/'.$placement->placement_key.'/upload') }}" @selected(old('placement_key', request()->query('placement', '')) === $placement->placement_key)>{{ $placement->name }}</option>
                @endforeach
            </select>
        </label>
        <label>Destination URL<input type="url" name="destination_url" maxlength="2048" required value="{{ old('destination_url') }}" placeholder="https://"></label>
        <label>Ad image <small>GIF, PNG, or WebP · no app size or dimension cap</small><input type="file" name="gif" accept="image/gif,image/png,image/webp,.gif,.png,.webp" required data-ad-gif-input></label>
        <div class="dq-ads-upload-preview" data-ad-upload-preview hidden><strong>Upload preview</strong><div class="dq-ads-preview-frame"><img alt="Advertisement image upload preview" data-ad-upload-image></div><p data-ad-upload-info></p></div>
        <div class="dq-ads-upload-actions"><button class="q-admin-button" type="submit">Upload and enable placement</button><span>Uploads join that placement’s rotation. The file name is used as its label.</span></div>
    </form>
</section>

<section class="q-admin-panel dq-ads-panel dq-ads-rotation-panel" id="placement-rotation" aria-labelledby="dq-rotation-title">
    <div class="q-admin-panel-heading"><h2 id="dq-rotation-title">Placement rotation</h2><span class="dq-ads-note">Choose a placement and fill up to 10 ordered ad slots. Repeating feeds cycle back to ad 1 after the last filled slot.</span></div>
    <label class="dq-ads-rotation-placement">Placement
        <select data-rotation-placement-select>
            @foreach($placements as $placement)
                <option value="{{ $placement->placement_key }}" @selected($rotationPlacementKey === $placement->placement_key)>{{ $placement->name }}</option>
            @endforeach
        </select>
    </label>
    @foreach($placements as $placement)
        @php
            $rotationIds = $placement->rotation_creative_ids->all();
        @endphp
        <form method="post" action="{{ app_url('admin/advertisements/placements/'.$placement->placement_key.'/rotation') }}" class="dq-ads-rotation-form" data-rotation-placement-panel="{{ $placement->placement_key }}" @if($rotationPlacementKey !== $placement->placement_key) hidden @endif>
            @csrf @method('PUT')
            <input type="hidden" name="rotation_placement_key" value="{{ $placement->placement_key }}">
            <div class="dq-ads-rotation-slots">
                @for($slot = 0; $slot < 10; $slot++)
                    @php
                        $slotCreativeId = old('rotation_placement_key') === $placement->placement_key
                            ? old('creative_ids.'.$slot)
                            : ($rotationIds[$slot] ?? null);
                    @endphp
                    <label><span>{{ $rotationOrdinals[$slot] }}</span>
                        <select name="creative_ids[{{ $slot }}]">
                            <option value="">Empty slot</option>
                            @foreach($creatives as $creative)
                                <option value="{{ $creative->id }}" @selected((int) $slotCreativeId === (int) $creative->id)>{{ $creative->name }}{{ $creative->active ? '' : ' · inactive' }}</option>
                            @endforeach
                        </select>
                    </label>
                @endfor
            </div>
            <div class="dq-ads-upload-actions"><button class="q-admin-button" type="submit">Save 10-slot rotation and enable placement</button><span>Empty slots are skipped. Ads must be active and have a valid image and destination.</span></div>
        </form>
    @endforeach
</section>

<section class="q-admin-panel dq-ads-panel" aria-labelledby="dq-global-title">
    <div class="q-admin-panel-heading"><h2 id="dq-global-title">Global creative</h2><span class="dq-ads-note">Global assignment is opt-in per placement.</span></div>
    <form class="dq-ads-global-form" method="post" action="{{ app_url('admin/advertisements/global') }}">
        @csrf @method('PUT')
        <label>Global creative
            <select name="global_creative_id"><option value="">No global creative selected</option>@foreach($creatives as $creative)<option value="{{ $creative->id }}" @selected((int)($global->global_creative_id ?? 0)===(int)$creative->id)>{{ $creative->name }}{{ $creative->active ? '' : ' · inactive' }}</option>@endforeach</select>
        </label>
        <label class="dq-ads-check"><input type="hidden" name="global_enabled" value="0"><input type="checkbox" name="global_enabled" value="1" @checked($global->global_enabled ?? false)> Enable global creative</label>
        <button class="q-admin-button" type="submit">Save global settings</button>
    </form>
    <form class="dq-ads-apply-all" method="post" action="{{ app_url('admin/advertisements/global/apply-all') }}" onsubmit="return confirm('Apply the selected global creative to every compatible placement? Each placement will still need to be enabled, and individual assignments will take precedence.');">
        @csrf<input type="hidden" name="confirm_apply_all" value="1">
        <button class="q-admin-button q-admin-ghost" type="submit">Apply to All Placements</button>
        <span>Requires an active global creative. No placement is enabled by this action.</span>
    </form>
</section>

<section class="q-admin-panel dq-ads-panel" aria-labelledby="dq-library-title">
    <div class="q-admin-panel-heading"><h2 id="dq-library-title">Advertisement library</h2><span class="dq-ads-note">Uploads are active and unassigned until placed.</span></div>
    <form class="dq-ads-upload" method="post" enctype="multipart/form-data" action="{{ app_url('admin/advertisements/creatives') }}" data-ad-upload-form>
        @csrf
        <label>Accessible alternative text<input name="alt_text" maxlength="240" required value="{{ old('alt_text') }}"></label>
        <label>Destination URL<input type="url" name="destination_url" maxlength="2048" required value="{{ old('destination_url') }}" placeholder="https://"></label>
        <label>Ad image <small>GIF, PNG, or WebP · no app size or dimension cap</small><input type="file" name="gif" accept="image/gif,image/png,image/webp,.gif,.png,.webp" required data-ad-gif-input></label>
        <div class="dq-ads-upload-preview" data-ad-upload-preview hidden><strong>Upload preview</strong><div class="dq-ads-preview-frame"><img alt="Advertisement image upload preview" data-ad-upload-image></div><p data-ad-upload-info></p></div>
        <div class="dq-ads-upload-actions"><button class="q-admin-button" type="submit">Upload active ad</button><span>The file name is used as its label. Uploading does not assign it to a placement.</span></div>
    </form>

    @if($creatives->isEmpty())
        <p class="dq-ads-empty">No advertisements uploaded.</p>
    @else
        <div class="dq-ads-library">
            @foreach($creatives as $creative)
                @php
                    $ratio = $creative->gif_height ? $creative->gif_width / $creative->gif_height : 0;
                    $previewUrl = app_url('admin/advertisements/creatives/'.$creative->id.'/preview/gif?v='.urlencode((string) $creative->updated_at));
                    $warnings = [];
                    if ($creative->gif_bytes > 5 * 1024 * 1024) $warnings[] = 'Large file; optimize before production.';
                    if ($ratio && ($ratio < 0.65 || $ratio > 4.4)) $warnings[] = 'Unusual aspect ratio; review phone and desktop legibility. The public creative is never cropped.';
                    if (!$creative->destination_url || !filter_var($creative->destination_url, FILTER_VALIDATE_URL) || !in_array(strtolower((string)parse_url($creative->destination_url, PHP_URL_SCHEME)), ['http','https'], true)) $warnings[] = 'Missing or invalid HTTP(S) destination; this creative cannot be activated.';
                    if (!$creative->gif_path || !\Illuminate\Support\Facades\Storage::disk('local')->exists($creative->gif_path)) $warnings[] = 'Image file is missing; this creative cannot be displayed.';
                @endphp
                <article class="dq-ads-creative" id="creative-{{ $creative->id }}">
                    <div class="dq-ads-creative-preview">
                        <a href="{{ $previewUrl }}" target="_blank" rel="noopener" aria-label="Preview ad image for {{ $creative->name }}">
                            @if($creative->gif_path && \Illuminate\Support\Facades\Storage::disk('local')->exists($creative->gif_path))<img src="{{ $previewUrl }}" alt="{{ $creative->alt_text }}" loading="lazy">@else<span>Image missing</span>@endif
                        </a>
                    </div>
                    <div class="dq-ads-creative-main">
                        <div class="dq-ads-creative-title"><h3>{{ $creative->name }}</h3><span class="dq-ads-status {{ $creative->active ? 'is-active' : '' }}">{{ $creative->active ? 'Active' : 'Inactive' }}</span></div>
                        <p class="dq-ads-meta">{{ $creative->gif_width }}×{{ $creative->gif_height }} px · {{ number_format($creative->gif_frames) }} frames · {{ number_format($creative->gif_bytes / 1024, 0) }} KB · {{ $ratio ? number_format($ratio, 2).':1' : 'dimensions unavailable' }}@if($creative->webp_path ?? null) · WebP {{ number_format($creative->webp_bytes / 1024, 0) }} KB ({{ $creative->gif_bytes > 0 ? number_format(100 - 100 * $creative->webp_bytes / $creative->gif_bytes, 0) : 0 }}% smaller)@else · WebP not built@endif</p>
                        <p class="dq-ads-where"><strong>Displayed in:</strong> {{ $creative->displayed_at ? implode('; ', $creative->displayed_at) : 'Nowhere' }}</p>
                        @if($warnings)<ul class="dq-ads-warnings">@foreach($warnings as $warning)<li>{{ $warning }}</li>@endforeach</ul>@endif
                        @if($creative->webp_path ?? null)<p><a href="{{ app_url('admin/advertisements/creatives/'.$creative->id.'/preview/webp') }}" target="_blank" rel="noopener">Preview animated WebP</a></p>@endif
                        @if($creative->still_path ?? null)<p><a href="{{ app_url('admin/advertisements/creatives/'.$creative->id.'/preview/still') }}" target="_blank" rel="noopener">Preview reduced-motion still</a></p>@endif
                        @if($creative->fallback_path && \Illuminate\Support\Facades\Storage::disk('local')->exists($creative->fallback_path))<p><a href="{{ app_url('admin/advertisements/creatives/'.$creative->id.'/preview/fallback') }}" target="_blank" rel="noopener">Preview static reduced-motion fallback</a></p>@endif
                        <details class="dq-ads-preview-tools"><summary>Responsive preview widths</summary><div class="dq-ads-width-options">@foreach($previewWidths as $width)<button type="button" class="q-admin-button q-admin-ghost" data-preview-width="{{ $width }}">{{ $width }} px</button>@endforeach</div><div class="dq-ads-preview-frame" data-preview-frame style="--dq-preview-width: 390px"><a href="{{ $previewUrl }}" target="_blank" rel="noopener"><img src="{{ $previewUrl }}" alt="{{ $creative->alt_text }}" loading="lazy"></a><span>PROMOTION</span></div></details>
                        <details class="dq-ads-edit"><summary>Edit creative</summary>
                            <form method="post" action="{{ app_url('admin/advertisements/creatives/'.$creative->id) }}" class="dq-ads-edit-form">
                                @csrf @method('PUT')
                                <label>Name<input name="name" maxlength="120" required value="{{ $creative->name }}"></label>
                                <label>Alternative text<input name="alt_text" maxlength="240" required value="{{ $creative->alt_text }}"></label>
                                <label>Destination URL<input type="url" name="destination_url" maxlength="2048" value="{{ $creative->destination_url }}" placeholder="https://"></label>
                                <label class="dq-ads-check"><input type="hidden" name="active" value="0"><input type="checkbox" name="active" value="1" @checked($creative->active)> Activate creative</label>
                                <button class="q-admin-button" type="submit">Save creative</button>
                            </form>
                            <form method="post" enctype="multipart/form-data" action="{{ app_url('admin/advertisements/creatives/'.$creative->id.'/replace') }}" class="dq-ads-replace-form">
                                @csrf
                                <label>Replace image<input type="file" name="gif" accept="image/gif,image/png,image/webp,.gif,.png,.webp" required></label>
                                <label>Replace static fallback (optional; leave empty to keep current)<input type="file" name="fallback" accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp"></label>
                                <button class="q-admin-button q-admin-ghost" type="submit">Replace uploaded media</button>
                            </form>
                        </details>
                        <form method="post" action="{{ app_url('admin/advertisements/creatives/'.$creative->id) }}" class="dq-ads-delete-form">
                            @csrf @method('DELETE')<button class="q-admin-button q-admin-ghost" type="submit">Delete ad</button>
                        </form>
                    </div>
                </article>
            @endforeach
        </div>
    @endif
</section>

<section class="q-admin-panel dq-ads-panel" aria-labelledby="dq-placement-title">
    <div class="q-admin-panel-heading"><h2 id="dq-placement-title">Placement controls</h2><span class="dq-ads-note">Unconfigured and disabled placements produce no public markup or layout space.</span></div>
    <div class="q-admin-table-wrap dq-ads-placement-summary"><table><thead><tr><th>Placement</th><th>Page or template</th><th>Device</th><th>Assigned ad / destination</th><th>Status</th><th>Frequency</th><th>Preview</th><th>Edit / enable</th></tr></thead><tbody>
        @foreach($placements as $placement)
            @php
                $deviceNames = array_filter([$placement->mobile_supported ? 'Mobile' : null, $placement->desktop_supported ? 'Desktop' : null]);
                $assignedIds = array_filter(array_unique(array_merge([$placement->mobile_creative_id, $placement->desktop_creative_id, $placement->shared_creative_id, $placement->use_global ? ($global->global_creative_id ?? null) : null], $placement->rotation_creatives->pluck('id')->all())));
                $assigned = $creatives->whereIn('id', $assignedIds);
                $liveAssignment = count($placement->live_devices ?? []) > 0;
                $placementTemplate = match ($placement->placement_key) {
                    'homepage_feed' => 'Public landing · after full desktop question rows',
                    'topic_feed' => 'Mobile: after 2, then 3, then every 4 questions · desktop: full rows',
                    'public_profile' => 'After profile header, then 3 recent questions and every 4',
                    default => $placement->page_template,
                };
            @endphp
            <tr><td><strong>{{ $placement->name }}</strong><small>{{ $placement->placement_key }}</small></td><td>{{ $placementTemplate }}</td><td>{{ implode(' + ', $deviceNames) }}</td><td>@forelse($assigned as $creative)<span class="dq-ads-assignment">{{ $creative->name }}<small>{{ $creative->destination_url ?: 'Destination missing' }}</small></span>@empty<span class="dq-ads-unconfigured">Not configured</span>@endforelse</td><td><span class="dq-ads-status {{ $liveAssignment ? 'is-active' : '' }}">{{ !$placement->enabled ? 'Disabled' : ($liveAssignment ? 'Enabled' : 'Not configured') }}</span></td><td>Mobile: {{ $placement->first_mobile_after }} / {{ $placement->repeat_mobile_after ?: 'once' }}<small>Desktop: {{ $placement->first_desktop_after }} / {{ $placement->repeat_desktop_after ?: 'once' }}</small></td><td>@foreach($assigned as $creative)<a href="{{ app_url('admin/advertisements/creatives/'.$creative->id.'/preview/gif?v='.urlencode((string) $creative->updated_at)) }}" target="_blank" rel="noopener">{{ $creative->name }}</a>@if(!$loop->last), @endif @endforeach</td><td><a href="#placement-{{ $placement->placement_key }}">Edit controls</a></td></tr>
        @endforeach
    </tbody></table></div>

    <div class="dq-ads-placement-list">
    @foreach($placements as $placement)
        @php
            $placementTemplate = match ($placement->placement_key) {
                'homepage_feed' => 'Public landing · ads follow full desktop question rows',
                'topic_feed' => 'Mobile: after 2, then 3, then every 4 questions · desktop: full rows',
                'public_profile' => 'After profile header, then 3 recent questions and every 4',
                default => $placement->page_template,
            };
        @endphp
        <details class="dq-ads-placement" id="placement-{{ $placement->placement_key }}">
            <summary><span><strong>{{ $placement->name }}</strong><small>{{ $placementTemplate }}</small></span><span class="dq-ads-status {{ $placement->enabled ? 'is-active' : '' }}">{{ $placement->enabled ? 'Placement enabled' : 'Disabled' }}</span></summary>
            <form method="post" action="{{ app_url('admin/advertisements/placements/'.$placement->placement_key) }}" class="dq-ads-placement-form">
                @csrf @method('PUT')
                <div class="dq-ads-placement-toggles">
                    <label class="dq-ads-check"><input type="hidden" name="enabled" value="0"><input type="checkbox" name="enabled" value="1" @checked($placement->enabled)> Enable placement</label>
                    @if($placement->mobile_supported)<label class="dq-ads-check"><input type="hidden" name="mobile_enabled" value="0"><input type="checkbox" name="mobile_enabled" value="1" @checked($placement->mobile_enabled)> Mobile eligible</label>@endif
                    @if($placement->desktop_supported)<label class="dq-ads-check"><input type="hidden" name="desktop_enabled" value="0"><input type="checkbox" name="desktop_enabled" value="1" @checked($placement->desktop_enabled)> Desktop eligible</label>@endif
                    <label class="dq-ads-check"><input type="hidden" name="use_global" value="0"><input type="checkbox" name="use_global" value="1" @checked($placement->use_global)> Allow global creative fallback</label>
                </div>
                <div class="dq-ads-assignment-grid">
                    <label>Mobile ad image<select name="mobile_creative_id"><option value="">Not configured</option>@foreach($creatives as $creative)<option value="{{ $creative->id }}" @selected((int)$placement->mobile_creative_id===(int)$creative->id)>{{ $creative->name }}{{ $creative->active ? '' : ' · inactive' }}</option>@endforeach</select></label>
                    <label>Desktop ad image<select name="desktop_creative_id"><option value="">Not configured</option>@foreach($creatives as $creative)<option value="{{ $creative->id }}" @selected((int)$placement->desktop_creative_id===(int)$creative->id)>{{ $creative->name }}{{ $creative->active ? '' : ' · inactive' }}</option>@endforeach</select></label>
                    <label>Shared ad image<select name="shared_creative_id"><option value="">Not configured</option>@foreach($creatives as $creative)<option value="{{ $creative->id }}" @selected((int)$placement->shared_creative_id===(int)$creative->id)>{{ $creative->name }}{{ $creative->active ? '' : ' · inactive' }}</option>@endforeach</select></label>
                </div>
                <div class="dq-ads-placement-toggles">
                    <label class="dq-ads-check"><input type="hidden" name="mobile_shared_fallback" value="0"><input type="checkbox" name="mobile_shared_fallback" value="1" @checked($placement->mobile_shared_fallback)> Use shared image on mobile only when mobile image is unavailable</label>
                    <label class="dq-ads-check"><input type="hidden" name="desktop_shared_fallback" value="0"><input type="checkbox" name="desktop_shared_fallback" value="1" @checked($placement->desktop_shared_fallback)> Use shared image on desktop only when desktop image is unavailable</label>
                </div>
                <fieldset class="dq-ads-frequency"><legend>Display frequency · after question cards</legend>
                    <label>Mobile first<input type="number" name="first_mobile_after" min="0" max="100" value="{{ $placement->first_mobile_after }}"></label>
                    <label>Mobile repeat every<input type="number" name="repeat_mobile_after" min="0" max="100" value="{{ $placement->repeat_mobile_after }}"></label>
                    <label>Desktop first<input type="number" name="first_desktop_after" min="0" max="100" value="{{ $placement->first_desktop_after }}"></label>
                    <label>Desktop repeat every<input type="number" name="repeat_desktop_after" min="0" max="100" value="{{ $placement->repeat_desktop_after }}"></label>
                </fieldset>
                <button class="q-admin-button" type="submit">Save placement</button>
            </form>
        </details>
    @endforeach
    </div>
</section>

<aside class="dq-ads-policy-note"><strong>Before public launch:</strong> the existing Privacy page states that the site has no advertising pixel or advertising network, and Contact says Dark Quora does not sell products or handle third-party transactions. Review those statements and marketplace seller/support details before enabling advertisements publicly. This feature does not change either policy page.</aside>

@push('head')<link rel="stylesheet" href="{{ app_url('assets/css/marketplace-ads-admin.css?v='.filemtime(public_path('assets/css/marketplace-ads-admin.css'))) }}">@endpush
@push('scripts')<script src="{{ app_url('assets/js/marketplace-ads-admin.js?v='.filemtime(public_path('assets/js/marketplace-ads-admin.js'))) }}" defer></script>@endpush
@endsection
