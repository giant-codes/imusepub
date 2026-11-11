<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class QuesviEmailNotifications
{
    public function recordNotification(array $notification): int
    {
        $notification['created_at'] ??= now();
        $id = (int) DB::table('notifications')->insertGetId($notification);
        if (DB::transactionLevel() > 0) {
            DB::afterCommit(fn () => $this->emailNotification($id));
        } else {
            $this->emailNotification($id);
        }

        return $id;
    }

    public function emailNotification(int $notificationId): bool
    {
        $notification = DB::table('notifications as n')
            ->join('users as u', 'u.id', '=', 'n.user_id')
            ->where('n.id', $notificationId)
            ->whereNotNull('u.email_verified_at')
            ->where('u.signup_source', '!=', 'imported')
            ->first(['n.id', 'n.title', 'n.body', 'n.link', 'u.email']);
        if (! $notification) return false;

        $body = trim((string) $notification->title)."\n\n".trim((string) $notification->body);

        return app(MailDelivery::class)->send(
            $notification->email,
            'activity_notification',
            'Dark Quora | '.trim((string) $notification->title),
            $body,
            'notification:'.$notification->id,
            'View the update',
            empty($notification->link) ? null : app_media_url($notification->link)
        );
    }

    public function followersOfQuestion(int $questionId, string $event, string $subject, string $body, string $url, int|string $eventId): int
    {
        $ownerId = DB::table('questions')->where('id', $questionId)->value('user_id');
        $ids = DB::table('question_followers')->where('question_id', $questionId)
            ->when($ownerId, fn ($query) => $query->where('user_id', '!=', $ownerId))
            ->pluck('user_id');
        return $this->sendToUsers($ids->all(), $event, $subject, $body, $event.':question:'.$questionId.':event:'.$eventId, $url);
    }

    public function followersOfUser(int $userId, string $event, string $subject, string $body, string $url, int|string $eventId): int
    {
        $ids = DB::table('user_followers')->where('user_id', $userId)->pluck('follower_user_id');
        return $this->sendToUsers($ids->all(), $event, $subject, $body, $event.':user:'.$userId.':event:'.$eventId, $url);
    }

    public function sendToUsers(array $userIds, string $event, string $subject, string $body, string $key, ?string $url = null): int
    {
        $count = 0;
        foreach (array_unique(array_map('intval', $userIds)) as $userId) {
            $user = DB::table('users')->where('id', $userId)->whereNotNull('email_verified_at')->where('signup_source', '!=', 'imported')->first(['id','email']);
            if (! $user) continue;
            $preferences = DB::table('email_notification_preferences')->where('user_id', $userId)->value('preferences_json');
            $preferences = $preferences ? json_decode($preferences, true) : [];
            if (isset($preferences[$event]) && ! $preferences[$event]) continue;
            $count += (int) app(MailDelivery::class)->send($user->email, $event, $subject, $body, $key.':user:'.$userId, 'Open Dark Quora', $url);
        }
        return $count;
    }
}
