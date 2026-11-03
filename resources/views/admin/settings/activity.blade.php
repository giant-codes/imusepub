@extends('admin.layout')
@section('title', 'Activity popup settings')
@section('content')
<header class="q-admin-heading">
    <p>WEBSITE</p>
    <h1>Activity popup</h1>
    <span>Control the timing, placement, and sound for recent community activity across the website.</span>
</header>
<section class="q-admin-panel">
    <h2>Display settings</h2>
    <form method="post" action="{{ app_url('admin/settings/activity') }}">
        @csrf
        <label class="q-admin-check"><input type="checkbox" name="enabled" value="1" @checked($values['enabled'])>Show activity popups across the website</label>
        <div class="q-admin-form-grid">
            <label>Position on laptops and desktops
                <select name="desktop_position" required>
                    @foreach(['top-left'=>'Top left','top-center'=>'Top center','top-right'=>'Top right','bottom-left'=>'Bottom left','bottom-center'=>'Bottom center','bottom-right'=>'Bottom right'] as $key=>$label)
                        <option value="{{ $key }}" @selected($values['desktop_position'] === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label>Position on phones <small>Used on screens 600px wide or narrower; tablets use the laptop/desktop position.</small>
                <select name="mobile_position" required>
                    @foreach(['top-left'=>'Top left','top-center'=>'Top center','top-right'=>'Top right','bottom-left'=>'Bottom left','bottom-center'=>'Bottom center','bottom-right'=>'Bottom right'] as $key=>$label)
                        <option value="{{ $key }}" @selected($values['mobile_position'] === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label>Initial delay (seconds)<input type="number" name="initial_delay" min="1" max="60" required value="{{ old('initial_delay', $values['initial_delay']) }}"></label>
            <label>Visible duration (seconds)<input type="number" name="display_duration" min="4" max="30" required value="{{ old('display_duration', $values['display_duration']) }}"></label>
            <label>Seconds hidden between popups<input type="number" name="interval" min="0" max="120" step="1" required value="{{ old('interval', $values['interval']) }}"><small>The hide takes 1 second; leave this at 1 so the next one slides straight back in.</small></label>
            <label>Cards in rotation<input type="number" name="cards" min="1" max="20" required value="{{ old('cards', $values['cards']) }}"><small>The pool cycles for as long as the page is open. More cards means it takes longer to repeat.</small></label>
        </div>
        <label class="q-admin-check"><input type="checkbox" name="show_mobile" value="1" @checked($values['show_mobile'])>Show on phones and tablets</label>
        <label class="q-admin-check"><input type="checkbox" name="sound_enabled" value="1" @checked($values['sound_enabled'])>Allow notification sound (visitors can mute it)</label>
        <label class="q-admin-check"><input type="checkbox" name="skip_current_page" value="1" @checked($values['skip_current_page'])>Skip an event that points at the page the visitor is already on</label>
        <button class="q-admin-button" type="submit">Save popup settings</button>
    </form>
</section>
@endsection
