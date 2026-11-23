<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Published discussions are public; drafts and moderated content remain private. */
class ContentAccess
{
    public function viewer(?Request $request = null): ?User
    {
        $request ??= request();
        $user = $request->user();
        if (! $user || ! $user->email_verified_at || ! $request->hasSession()) {
            return null;
        }
        $session = DB::table('user_sessions')->where('user_id', $user->id)->where('session_id', $request->session()->getId())->first();

        return $session && (! $session->expires_at || now()->lte($session->expires_at)) ? $user : null;
    }

    public function scopeQuestions(Builder $query, ?int $viewerId, string $alias = 'q'): Builder
    {
        return $query->whereNotNull($alias.'.published_at')->where($alias.'.published_at', '<=', now())->whereNull($alias.'.hidden_at');
    }

    public function scopeAnswers(Builder $query, ?int $viewerId, string $alias = 'a'): Builder
    {
        // removed_at is authoritative; hidden_at is stamped alongside so paths that only
        // know hidden_at stay correct during the retrofit.
        $query->whereNotNull($alias.'.published_at')->where($alias.'.published_at', '<=', now())
            ->whereNull($alias.'.hidden_at')->whereNull($alias.'.removed_at');

        return $query->whereExists(function (Builder $q) use ($alias, $viewerId) {
            $q->selectRaw('1')->from('questions as eligible_parent')->whereColumn('eligible_parent.id', $alias.'.question_id');
            $this->scopeQuestions($q, $viewerId, 'eligible_parent');
        });
    }

    public function canQuestion(object $q, ?int $viewerId): bool
    {
        return $this->scopeQuestions(DB::table('questions as q'), $viewerId)->where('q.id', $q->id)->exists();
    }

    public function canAnswer(object $a, ?int $viewerId): bool
    {
        return $this->scopeAnswers(DB::table('answers as a'), $viewerId)->where('a.id', $a->id)->exists();
    }

    public function canComment(object $comment, ?int $viewerId): bool
    {
        $answer = DB::table('answers')->where('id', $comment->answer_id)->first();
        if (! $answer || ! $this->canAnswer($answer, $viewerId)) {
            return false;
        }
        $seen = [];
        for ($i = 0; $i < 5; $i++) {
            if ($comment->hidden_at || isset($seen[$comment->id])) {
                return false;
            }$seen[$comment->id] = true;
            if (! $comment->parent_id) {
                return true;
            }$comment = DB::table('answer_comments')->where('id', $comment->parent_id)->where('answer_id', $answer->id)->first();
            if (! $comment) {
                return false;
            }
        }

        return false;
    }

    public function scopeComments(Builder $query, ?int $viewerId, string $alias = 'c'): Builder
    {
        $query->whereNull($alias.'.hidden_at')->whereNull($alias.'.removed_at')->whereExists(function (Builder $q) use ($alias, $viewerId) {
            $q->selectRaw('1')->from('answers as eligible_answer')->whereColumn('eligible_answer.id', $alias.'.answer_id');
            $this->scopeAnswers($q, $viewerId, 'eligible_answer');
        });
        // Four bounded ancestor joins exclude independently hidden reply branches in SQL, before pagination/counts.
        for ($n = 1; $n <= 4; $n++) {
            $p = 'visible_parent_'.$n;
            $query->leftJoin('answer_comments as '.$p, $p.'.id', '=', $n === 1 ? $alias.'.parent_id' : 'visible_parent_'.($n - 1).'.parent_id')->whereNull($p.'.hidden_at');
        }

        return $query;
    }

    public function isModerator(int $userId): bool
    {
        return DB::table('moderation_permissions')->where('user_id', $userId)->exists();
    }

    public function questionUrl(object $q): string
    {
        $slug = trim((string) ($q->slug ?? ''));
        if ($slug === '' && Schema::hasTable('question_seo')) {
            $slug = trim((string) (DB::table('question_seo')->where('question_id', $q->id)->value('slug') ?? ''));
        }
        if ($slug === '') {
            $slug = Str::slug((string) ($q->title ?? '')).'-'.$q->id;
        }

        return app_url($slug);
    }

    /** Canonical member profile URL, by username. */
    public function userUrl(?string $username, ?int $id = null): string
    {
        $name = ltrim(trim((string) $username), '@');

        return app_url('user/'.rawurlencode($name !== '' ? $name : (string) $id));
    }

    public function answerUrl(object $answer): string
    {
        return app_url('answers/'.$answer->id);
    }

    public function notification(object $item, ?int $viewerId): object
    {
        $item = clone $item;
        $kind = $item->target_type ?? null;
        $id = $item->target_id ?? null;
        if (! $kind && preg_match('/#answer-(\d+)$/', $item->link ?? '', $anchor)) {
            $kind = 'answer';
            $id = (int) $anchor[1];
        }
        if (! $kind && $item->link) {
            $parts = parse_url($item->link);
            parse_str($parts['query'] ?? '', $params);
            $path = $parts['path'] ?? '';
            if (($params['section'] ?? '') === 'question' || str_ends_with($path, '/question_view')) {
                $kind = 'question';
                $id = $params['id'] ?? 0;
            } elseif (preg_match('~/q/(\d+)~', $path, $m)) {
                $kind = 'question';
                $id = $m[1];
            }
        }
        $ok = true;
        if ($kind === 'question') {
            $q = DB::table('questions')->find($id);
            $ok = $q && $this->canQuestion($q, $viewerId);
        } elseif ($kind === 'answer') {
            $a = DB::table('answers')->find($id);
            $ok = $a && $this->canAnswer($a, $viewerId);
        } elseif ($kind === 'comment') {
            $c = DB::table('answer_comments')->find($id);
            $ok = $c && $this->canComment($c, $viewerId);
        }
        if (! $ok) {
            $item->title = 'Content unavailable';
            $item->body = 'This discussion is currently unavailable.';
            $item->link = null;
        }

        return $item;
    }
}
