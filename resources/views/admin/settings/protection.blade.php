@extends('admin.layout')
@section('title', 'Content protection')
@section('content')
<header class="q-admin-heading">
    <p>SECURITY</p>
    <h1>Content protection</h1>
    <span>Control browser copying and media saving across visitor pages.</span>
</header>
<section class="q-admin-panel">
    <h2>Website protection</h2>
    <form method="post" action="{{ app_url('admin/settings/protection') }}">
        @csrf
        <input type="hidden" name="enabled" value="0">
        <label class="q-admin-check"><input type="checkbox" role="switch" name="enabled" value="1" @checked(old('enabled', $enabled))>Enable content protection</label>
        <p>Enabled by default. Restricts text selection and copying, right clicks, media dragging, media download controls, and common save and inspection shortcuts. Explicit attachment downloads are disabled while protection is on.</p>
        <p>Forms and link sharing stay usable. Page text and search metadata remain readable by search crawlers.</p>
        <p>Browser controls discourage casual copying. Visitors can still inspect or save public content using browser tools or scripts. Cloudflare bot filtering is configured separately.</p>
        <button class="q-admin-button" type="submit">Save protection settings</button>
        <p>Refresh open website pages after changing this setting.</p>
    </form>
</section>
@endsection
