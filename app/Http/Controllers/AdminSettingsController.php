<?php

namespace App\Http\Controllers;

use App\Services\AdminAudit;
use App\Services\AdminSettings;
use App\Services\MailDelivery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AdminSettingsController extends Controller
{
    private const ACTIVITY_POPUP_POSITIONS = ['top-left', 'top-center', 'top-right', 'bottom-left', 'bottom-center', 'bottom-right'];

    public function activity(AdminSettings $settings)
    {
        $maxPerSession = max(1, min(20, (int) $settings->get('activity_popup_max_per_session', 5)));
        $legacyPosition = (string) $settings->get('activity_popup_position', 'bottom-right');
        $desktopPosition = (string) $settings->get('activity_popup_desktop_position', $legacyPosition);
        $mobilePosition = (string) $settings->get('activity_popup_mobile_position', $legacyPosition);
        $values = [
            'enabled' => $settings->enabled('activity_popup_enabled', true),
            'desktop_position' => in_array($desktopPosition, self::ACTIVITY_POPUP_POSITIONS, true) ? $desktopPosition : 'bottom-right',
            'mobile_position' => in_array($mobilePosition, self::ACTIVITY_POPUP_POSITIONS, true) ? $mobilePosition : 'bottom-right',
            'initial_delay' => (int) $settings->get('activity_popup_initial_delay', 6),
            'display_duration' => (int) $settings->get('activity_popup_display_duration', 9),
            'interval' => max(0, min(120, (int) $settings->get('activity_popup_interval', 1))),
            'cards' => max(1, min(20, (int) $settings->get('activity_popup_max_per_session', 5))),
            'max_per_session' => $maxPerSession,
            'show_mobile' => $settings->enabled('activity_popup_show_mobile', true),
            'sound_enabled' => $settings->enabled('activity_popup_sound_enabled', true),
            'skip_current_page' => $settings->enabled('activity_popup_skip_current_page', true),
            // What the card is claiming right now, from the live feed.
            'window' => app(\App\Services\CommunityActivityFeed::class)->latest()['windowLabel'],
        ];

        return view('admin.settings.activity', compact('values'));
    }

    public function updateActivity(Request $request, AdminSettings $settings, AdminAudit $audit)
    {
        $maxPerSession = max(1, min(20, (int) $settings->get('activity_popup_max_per_session', 5)));
        $data = $request->validate([
            'desktop_position' => ['required', 'in:top-left,top-center,top-right,bottom-left,bottom-center,bottom-right'],
            'mobile_position' => ['required', 'in:top-left,top-center,top-right,bottom-left,bottom-center,bottom-right'],
            'initial_delay' => ['required', 'integer', 'between:1,60'],
            'display_duration' => ['required', 'integer', 'between:4,30'],
            'interval' => ['required', 'integer', 'between:0,120'],
            'cards' => ['required', 'integer', 'between:1,20'],
        ]);
        $values = [
            'activity_popup_enabled' => $request->boolean('enabled') ? '1' : '0',
            'activity_popup_position' => $data['desktop_position'],
            'activity_popup_desktop_position' => $data['desktop_position'],
            'activity_popup_mobile_position' => $data['mobile_position'],
            'activity_popup_initial_delay' => (string) $data['initial_delay'],
            'activity_popup_display_duration' => (string) $data['display_duration'],
            'activity_popup_interval' => (string) $data['interval'],
            // The card cycles this many events before repeating, so it sets the pool size.
            'activity_popup_max_per_session' => (string) $data['cards'],
            'activity_popup_show_mobile' => $request->boolean('show_mobile') ? '1' : '0',
            'activity_popup_sound_enabled' => $request->boolean('sound_enabled') ? '1' : '0',
            'activity_popup_skip_current_page' => $request->boolean('skip_current_page') ? '1' : '0',
        ];
        $before = [];
        foreach ($values as $key => $value) {
            $before[$key] = $settings->get($key);
            $settings->set($key, $value);
        }
        $audit->record((int) Auth::guard('admin')->id(), 'activity_popup.settings_updated', 'activity_popup', 'global', $before, $values, 'Administrator updated homepage activity popup settings.');

        return redirect(app_url('admin/settings/activity'))->with('status', 'Homepage activity popup settings saved.');
    }

    public function protection(AdminSettings $settings)
    {
        return view('admin.settings.protection', ['enabled' => $settings->contentProtectionEnabled()]);
    }

    public function updateProtection(Request $request, AdminSettings $settings, AdminAudit $audit)
    {
        $request->validate(['enabled' => ['required', 'boolean']]);
        $enabled = $request->boolean('enabled');
        DB::transaction(function () use ($settings, $audit, $enabled): void {
            $before = ['content_protection_enabled' => $settings->contentProtectionEnabled() ? '1' : '0'];
            $after = ['content_protection_enabled' => $enabled ? '1' : '0'];
            $settings->set('content_protection_enabled', $after['content_protection_enabled']);
            $audit->record((int) Auth::guard('admin')->id(), 'content_protection.settings_updated', 'content_protection', 'global', $before, $after, 'Administrator updated website content protection.');
        });

        return redirect(app_url('admin/settings/protection'))->with('status', 'Content protection '.($enabled ? 'enabled' : 'disabled').'. Refresh open website pages to apply the change.');
    }

    public function seo(AdminSettings $settings)
    {
        $values = [];
        foreach (['site_name', 'site_title_template', 'default_meta_description', 'canonical_domain', 'default_social_image', 'robots_directives', 'gsc_verification', 'bing_verification'] as $key) {
            $values[$key] = $settings->get($key, '');
        }
        $values['site_name'] = str_ireplace('Quesvi', 'iMusePub', (string) ($values['site_name'] ?: 'iMusePub'));
        $values['site_title_template'] = str_ireplace('Quesvi', 'iMusePub', (string) ($values['site_title_template'] ?: '{page} · iMusePub'));
        $values['default_meta_description'] = str_ireplace('Quesvi', 'iMusePub', (string) $values['default_meta_description']);
        $values['public_indexing'] = $settings->enabled('public_indexing', (bool) config('quesvi.indexing'));
        $values['sitemap_enabled'] = $settings->enabled('sitemap_enabled', true);
        $health = [
            'questions' => DB::table('questions')->whereNotNull('published_at')->whereNull('hidden_at')->count(),
            'missing_titles' => DB::table('questions as q')->leftJoin('question_seo as s', 's.question_id', '=', 'q.id')->whereNotNull('q.published_at')->whereNull('q.hidden_at')->whereNull('s.seo_title')->count(),
            'missing_descriptions' => DB::table('questions as q')->leftJoin('question_seo as s', 's.question_id', '=', 'q.id')->whereNotNull('q.published_at')->whereNull('q.hidden_at')->whereNull('s.meta_description')->count(),
            'without_topics' => DB::table('questions as q')->whereNotNull('q.published_at')->whereNull('q.hidden_at')->whereNotExists(fn ($query) => $query->selectRaw('1')->from('question_topics as qt')->whereColumn('qt.question_id', 'q.id'))->count(),
            'sitemap_urls' => $settings->publicIndexingAllowed() && $settings->enabled('sitemap_enabled', true) ? DB::table('questions')->where('audience', 'public')->whereNotNull('published_at')->whereNull('hidden_at')->count() : 0,
        ];
        $duplicates = DB::table('questions')->whereNotNull('published_at')->whereNull('hidden_at')->select('title', DB::raw('COUNT(*) as duplicate_count'))->groupBy('title')->having('duplicate_count', '>', 1)->orderByDesc('duplicate_count')->limit(20)->get();

        return view('admin.settings.seo', compact('values', 'health', 'duplicates'));
    }

    public function updateSeo(Request $request, AdminSettings $settings, AdminAudit $audit)
    {
        $data = $request->validate(['site_name' => ['required', 'string', 'max:100'], 'site_title_template' => ['required', 'string', 'max:200'], 'default_meta_description' => ['nullable', 'string', 'max:320'], 'canonical_domain' => ['nullable', 'url', 'max:500'], 'default_social_image' => ['nullable', 'url', 'max:500'], 'robots_directives' => ['nullable', 'in:index,follow;index,nofollow;noindex,follow;noindex,nofollow'], 'gsc_verification' => ['nullable', 'string', 'max:200'], 'bing_verification' => ['nullable', 'string', 'max:200'], 'public_indexing' => ['nullable', 'boolean'], 'sitemap_enabled' => ['nullable', 'boolean']]);
        $before = [];
        foreach ($data as $key => $value) {
            $before[$key] = $settings->get($key);
            $settings->set($key, is_bool($value) ? ($value ? '1' : '0') : ($value === null ? null : (string) $value));
        }
        $audit->record((int) Auth::guard('admin')->id(), 'seo.settings_updated', 'seo', 'global', $before, $data, 'Administrator updated SEO settings.');

        return redirect(app_url('admin/seo'))->with('status', 'SEO settings saved. Localhost and private LAN hosts remain noindex.');
    }

    public function email(AdminSettings $settings)
    {
        $values = $settings->mailValues();
        $values['password_configured'] = $values['smtp_password'] !== '';
        unset($values['smtp_password']);
        $values['managed_by_environment'] = $settings->mailSettingsFromEnvironment();
        $logs = DB::table('mail_delivery_logs')->orderByDesc('id')->paginate(25);

        return view('admin.settings.email', compact('values', 'logs'));
    }

    public function updateEmail(Request $request, AdminSettings $settings, AdminAudit $audit)
    {
        if ($settings->mailSettingsFromEnvironment()) {
            return back()->withErrors(['smtp' => 'Email settings are managed by the hosting environment.']);
        }

        $data = $request->validate(['sender_name' => ['required', 'string', 'max:120'], 'sender_email' => ['required', 'email', 'max:190'], 'reply_to_email' => ['nullable', 'email', 'max:190'], 'smtp_host' => ['required', 'string', 'max:190'], 'smtp_port' => ['required', 'integer', 'between:1,65535'], 'smtp_username' => ['nullable', 'string', 'max:190'], 'smtp_password' => ['nullable', 'string', 'max:1000'], 'smtp_encryption' => ['nullable', 'in:tls,ssl,none'], 'smtp_timeout' => ['nullable', 'integer', 'between:5,120']]);
        $before = [];
        foreach (['sender_name','sender_email','reply_to_email','smtp_host','smtp_port','smtp_username','smtp_encryption','smtp_timeout'] as $key) {
            $before[$key] = $settings->get($key);
            $settings->set($key, isset($data[$key]) ? (string) $data[$key] : null);
        }
        if (($data['smtp_password'] ?? '') !== '') {
            $settings->set('smtp_password', $data['smtp_password'], true);
        }
        unset($data['smtp_password']);
        $audit->record((int) Auth::guard('admin')->id(), 'email.settings_updated', 'email', 'smtp', $before, $data, 'Administrator updated email settings. SMTP secret values are redacted from audit records.');

        return redirect(app_url('admin/settings/email'))->with('status', 'Email configuration saved. Use Send test email to check SMTP connectivity.');
    }

    public function testEmail(Request $request, AdminSettings $settings, AdminAudit $audit)
    {
        $data = $request->validate(['recipient' => ['required', 'email', 'max:190']]);
        $sent = app(MailDelivery::class)->send(
            $data['recipient'],
            'smtp_test',
            'iMusePub mail configuration test',
            "This is an iMusePub SMTP test message.\n\nIf you are reading this, transactional email is delivering successfully.\n\nEvery send is listed in the delivery log on this screen, so you can see the result of this one too.",
            'smtp-test:'.bin2hex(random_bytes(16)),
            'Open iMusePub',
            app_url('')
        );
        $audit->record((int) Auth::guard('admin')->id(), 'email.test_sent', 'email', 'smtp_test', null, ['recipient_hash' => hash('sha256', mb_strtolower($data['recipient'])), 'delivered' => $sent]);

        return $sent
            ? back()->with('status', 'Test message handed to the configured mail transport. Check the delivery log below for the outcome.')
            : back()->withErrors(['smtp' => 'Test email failed. Check host, port, encryption, credentials and firewall; the failure class is recorded in the log below.'])->withInput($request->except('smtp_password'));
    }

}
