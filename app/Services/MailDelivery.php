<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Single send point for site email.
 *
 * Callers hand over plain text (wording stays with the service that owns it) and
 * this class wraps it in the branded HTML shell, with a matching plain-text part
 * built from the same blocks so the two can never drift apart.
 */
class MailDelivery
{
    /**
     * The one template every email on the site is rendered through. Nothing else may
     * touch the Mail facade, so changing these two lines restyles every email at once.
     */
    private const HTML_VIEW = 'emails.transactional';
    private const TEXT_VIEW = 'emails.transactional-text';

    /** Small header label, per template key. */
    private const EYEBROWS = [
        'verification' => 'Confirm your email',
        'password_reset' => 'Password reset',
        'admin_password_reset' => 'Administrator access',
        'support_inbound' => 'New member message',
        'support_reply' => 'New reply',
        'support_reminder' => 'Unread reply',
        'admin_new_user' => 'New verified member',
        'activity_notification' => 'Activity',
        'own_question_answer' => 'Answer on your question',
        'followed_question_answer' => 'Answer posted',
        'followed_question_like' => 'New like',
        'followed_user_question' => 'New question',
        'smtp_test' => 'Mail test',
    ];

    /** Button text used when the caller does not supply one. */
    private const ACTION_LABELS = [
        'verification' => 'Confirm my email',
        'password_reset' => 'Choose a new password',
        'admin_password_reset' => 'Reset my password',
        'support_inbound' => 'Open the admin inbox',
        'support_reply' => 'Read the reply',
        'support_reminder' => 'Read the reply',
        'activity_notification' => 'View the update',
        'own_question_answer' => 'Read the answer',
        'followed_question_answer' => 'Read the answer',
        'followed_question_like' => 'Open the thread',
        'followed_user_question' => 'Read the question',
        'smtp_test' => 'Open iMusePub',
    ];

    /**
     * @param  string|null  $actionLabel  Button text; defaults from the template key.
     * @param  string|null  $actionUrl    When omitted, the first bare URL in the body becomes the button.
     */
    public function send(string $recipient, string $template, string $subject, string $body, string $dedupeKey, ?string $actionLabel = null, ?string $actionUrl = null): bool
    {
        $key = substr(hash('sha256', $dedupeKey), 0, 100);
        $id = DB::table('mail_delivery_logs')->insertOrIgnore(['dedupe_key' => $key, 'recipient_hash' => hash('sha256', mb_strtolower($recipient)), 'template' => $template, 'status' => 'queued', 'attempts' => 0, 'created_at' => now()]);
        if (! $id) {
            return false;
        }
        if (! $this->recipientIsEligible($recipient, $template)) {
            DB::table('mail_delivery_logs')->where('dedupe_key', $key)->update(['status' => 'suppressed']);

            return false;
        }
        try {
            $settings = app(AdminSettings::class);
            $mail = $settings->mailValues();
            $settings->applyMailConfig($mail);
            if (! Str::contains($subject, 'iMusePub', ignoreCase: true)) {
                $subject = 'iMusePub | '.$subject;
            }

            $blocks = $this->blocks($body);
            $action = $this->action($blocks, $actionUrl, $actionLabel, $template);
            $blocks = array_values($blocks);

            $data = [
                'subject' => $subject,
                'eyebrow' => self::EYEBROWS[$template] ?? 'iMusePub',
                'preheader' => $this->preheader($blocks, $subject),
                'blocks' => $blocks,
                'action' => $action,
                'issued' => now()->format('D, j M Y H:i'),
            ];

            Mail::send(['html' => self::HTML_VIEW, 'text' => self::TEXT_VIEW], $data, function ($message) use ($recipient, $subject, $mail) {
                $message->from($mail['sender_email'], $mail['sender_name'])->to($recipient)->subject($subject);
                if ($mail['reply_to_email']) {
                    $message->replyTo($mail['reply_to_email']);
                }
            });
            DB::table('mail_delivery_logs')->where('dedupe_key', $key)->update(['status' => config('mail.default') === 'log' ? 'logged' : 'sent', 'attempts' => 1, 'sent_at' => now()]);

            return true;
        } catch (\Throwable $error) {
            DB::table('mail_delivery_logs')->where('dedupe_key', $key)->update(['status' => 'failed', 'attempts' => 1, 'failure_class' => get_class($error)]);
            report($error);

            return false;
        }
    }

    private function recipientIsEligible(string $recipient, string $template): bool
    {
        $email = mb_strtolower(trim($recipient));

        // These templates are only sent to an administrator explicitly by an
        // admin-only flow; they are not member notifications.
        if (in_array($template, ['admin_password_reset', 'support_inbound', 'admin_new_user'], true)) {
            return DB::table('admin_accounts')->where('active', true)->whereRaw('LOWER(email) = ?', [$email])->exists();
        }
        if ($template === 'smtp_test') {
            return true;
        }

        $member = DB::table('users')->whereRaw('LOWER(email) = ?', [$email])->first(['signup_source', 'email_verified_at']);
        if (! $member || $member->signup_source === 'imported') {
            return false;
        }

        // Account recovery and verification are needed for a real signup even
        // before the address is verified. Imported/archive profiles are denied above.
        if (in_array($template, ['verification', 'password_reset'], true)) {
            return true;
        }

        $memberNotifications = [
            'activity_notification', 'own_question_answer', 'followed_question_answer',
            'followed_question_like', 'followed_user_question', 'support_reply', 'support_reminder',
        ];

        return in_array($template, $memberNotifications, true) && $member->email_verified_at !== null;
    }

    /**
     * Plain text into typed blocks: paragraphs, "quoted" attributions and URLs.
     * Blank lines separate blocks; a line that is only a URL becomes a link.
     *
     * @return array<int, array{type: string, text: string}>
     */
    private function blocks(string $body): array
    {
        $blocks = [];
        foreach (preg_split('/\R{2,}/u', trim($body)) ?: [] as $chunk) {
            $chunk = trim($chunk);
            if ($chunk === '') {
                continue;
            }
            if (preg_match('#^https?://\S+$#', $chunk) === 1) {
                $blocks[] = ['type' => 'link', 'text' => $chunk];
                continue;
            }
            if (preg_match('/^"(.+)"$/s', $chunk, $quoted) === 1) {
                $blocks[] = ['type' => 'quote', 'text' => trim($quoted[1])];
                continue;
            }
            $text = [];
            foreach (preg_split('/\R/u', $chunk) ?: [] as $line) {
                if (preg_match('#^\s*(https?://\S+)\s*$#', $line, $url) === 1) {
                    if ($text !== []) {
                        $blocks[] = ['type' => 'text', 'text' => trim(implode("\n", $text))];
                        $text = [];
                    }
                    $blocks[] = ['type' => 'link', 'text' => $url[1]];
                } else {
                    $text[] = rtrim($line);
                }
            }
            if ($text !== []) {
                $blocks[] = ['type' => 'text', 'text' => trim(implode("\n", $text))];
            }
        }

        return $blocks;
    }

    /**
     * Resolve the call to action: an explicit URL, else the first URL in the body.
     *
     * @param  array<int, array{type: string, text: string}>  $blocks
     * @return array{label: string, url: string}|null
     */
    private function action(array &$blocks, ?string $url, ?string $label, string $template): ?array
    {
        $label = $label ?: (self::ACTION_LABELS[$template] ?? 'Open iMusePub');
        if ($url !== null && $url !== '') {
            return ['label' => $label, 'url' => $url];
        }
        foreach ($blocks as $index => $block) {
            if ($block['type'] === 'link') {
                unset($blocks[$index]);

                return ['label' => $label, 'url' => $block['text']];
            }
        }

        return null;
    }

    /** @param array<int, array{type: string, text: string}> $blocks */
    private function preheader(array $blocks, string $subject): string
    {
        foreach ($blocks as $block) {
            if ($block['type'] === 'text' && ! str_starts_with($block['text'], 'Hello')) {
                return Str::limit((string) preg_replace('/\s+/u', ' ', $block['text']), 110);
            }
        }

        return Str::limit($subject, 110);
    }
}
