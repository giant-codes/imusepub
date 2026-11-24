<?php

namespace App\Console\Commands;

use App\Support\RankScore;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * 500 cybersecurity / hacking focused discussions: 100 dated today, the rest spread across the
 * current month. Titles come from a keyword x template matrix so each carries a real long-tail
 * cybersec phrase, and every thread is fully populated and indexable.
 */
class SeedCyberCommand extends Command
{
    protected $signature = 'discussions:seed-cyber {--today=100} {--recent=400} {--prod} {--force}';

    protected $description = 'Seed 100 cyber discussions today plus 400 across the month';

    private const PHRASES = [
        'cybersecurity basics', 'threat hunting', 'penetration testing', 'incident response',
        'ransomware recovery', 'zero-day vulnerabilities', 'a SOC analyst workflow', 'SIEM tuning',
        'endpoint detection and response', 'malware reverse engineering', 'network segmentation',
        'phishing detection', 'password manager hygiene', 'multi-factor authentication',
        'TLS certificate rotation', 'SSH hardening', 'Linux server hardening', 'Windows Active Directory',
        'cloud security posture', 'container security', 'Kubernetes RBAC', 'API authentication',
        'OWASP top ten', 'SQL injection prevention', 'cross-site scripting', 'SSRF',
        'bug bounty triage', 'responsible disclosure', 'CTF practice', 'digital forensics',
        'memory forensics', 'disk imaging', 'log correlation', 'packet capture analysis',
        'DNS security', 'BGP hijacking', 'VPN protocol choice', 'WireGuard vs OpenVPN',
        'Tor and onion services', 'OSINT collection', 'threat intelligence feeds',
        'MITRE ATT&CK mapping', 'red team vs blue team', 'supply chain attacks',
        'secrets management', 'least privilege access', 'backup and restore drills',
    ];

    private const TEMPLATES = [
        'What actually matters most in %s?',
        'How do you approach %s without over-engineering it?',
        'Which mistakes in %s cost the most later?',
        'Is %s still worth doing in 2026?',
        'What should a beginner learn about %s first?',
        'How do you measure %s properly?',
        'What breaks first when %s goes wrong?',
        'Which warning signs around %s get ignored?',
        'How would you explain %s to a non-technical manager?',
        'What is the cheapest sane approach to %s?',
        'When is %s simply not worth it?',
        'What does a mature %s process look like?',
        'How do small teams handle %s on a budget?',
        'What does an audit of %s actually check?',
        'Which tools help most with %s?',
        'How do you document %s for the next person?',
        'What is the fastest way to get competent at %s?',
        'Which assumptions about %s cause the most trouble?',
        'How do you test %s without breaking production?',
        'What changed about %s in the last two years?',
    ];

    private const BODIES = [
        'Spent the last few weeks on %s and the useful part was never in the docs. Trying to work out what actually drives the outcome here, and whether anyone has a routine that survives a change in the environment.',
        'Most write-ups on %s assume a clean lab. In production the constraints are different, which is why the steps seem to contradict each other. What has held up for you?',
        'Short version: %s is fine until it is not, and the failure is usually boring rather than dramatic. What do you check before it goes wrong rather than after?',
        'Ran into %s twice now, both times on the same step. The fix was obvious once understood but nobody writes it down. What is the awkward part?',
        'Trying to compare approaches to %s without the vendor marketing. If you have run two of them side by side, what differed in practice?',
        'Our team is small and %s keeps landing on one person. Looking for the version a second person could actually pick up, not the ideal-lab version.',
    ];

    private const ANSWERS = [
        'The thing that trips people up is treating two different failure modes as if they were one problem.',
        'Start from the smallest reproducible case, change exactly one variable, keep notes so you can tell noise from signal.',
        'Evidence first: capture the timestamps and the raw logs before remediating, or you lose the thing you needed.',
        'Most online advice assumes a different stack, which is why it contradicts. Check whether the example even applies to you.',
        'The counterintuitive part is that being methodical and being fast are not in conflict once you have a checklist.',
        'Beware of answers that only describe the happy path; the useful ones say what to do when step three fails.',
        'Scope matters more than tooling here. A narrow, documented boundary beats a broad one you cannot reason about.',
        'Document the assumption you made, because that is what the next person will get wrong.',
        'Least privilege sounds obvious until you map what the process actually needs; the gap is usually a service account.',
        'If it is not in the runbook it does not exist at three in the morning, so write it down while you remember.',
        'Test the restore, not the backup. The backup passing says nothing about whether you can recover.',
        'Vendor comparison tables lie by omission; the tie-break is almost always how good the logs are.',
    ];

    private const REPLIES = [
        'Agreed, and it compounds over a long incident.',
        'That matches what we saw in our own environment.',
        'Worth adding: keep the raw evidence before you touch anything.',
        'Yeah, that is the short version of what I was trying to say.',
        'This has held up for me across two different stacks.',
        'Not sure it generalises, but it is right where I work.',
    ];

    public function handle(): int
    {
        if (app()->environment('production') && ! $this->option('prod') && ! $this->option('force')) {
            $this->error('Environment is production. Re-run with --prod (or --force).');

            return self::FAILURE;
        }

        $pool = DB::table('users')
            ->whereNotNull('email_verified_at')->whereNull('merged_into_user_id')
            ->pluck('id')->map(fn ($i) => (int) $i)->all();
        if (count($pool) < 220) {
            $this->error('author pool too small for ~150 likes/item: '.count($pool));

            return self::FAILURE;
        }

        $topics = DB::table('topics')->pluck('id', 'slug');
        $topicIds = [];
        foreach (['cybersecurity', 'security', 'hacking', 'privacy', 'crypto'] as $s) {
            if ($topics->has($s)) {
                $topicIds[] = (int) $topics[$s];
            }
        }
        if ($topicIds === []) {
            $topicIds = $topics->values()->map(fn ($i) => (int) $i)->all();
        }

        $today = Carbon::now()->startOfDay();
        $todayCount = max(0, (int) $this->option('today'));
        $recentCount = max(0, (int) $this->option('recent'));

        $made = 0;
        for ($k = 0; $k < $todayCount; $k++) {
            $when = $today->copy()->addMinutes(((int) floor(960 / max(1, $todayCount))) * $k + random_int(0, 20));
            $made += $this->one($when, $k, $pool, $topicIds);
        }
        $this->line('  today ('.$today->toDateString().') → '.$made);

        $monthStart = Carbon::now()->startOfMonth();
        $days = max(1, (int) abs($today->diffInDays($monthStart)));
        for ($k = 0; $k < $recentCount; $k++) {
            $perDay = (int) ceil($recentCount / $days);
            $when = $monthStart->copy()->addDays($k % $days)
                ->addMinutes(((int) floor(900 / max(1, $perDay))) * intdiv($k, $days) + random_int(0, 20));
            if ($when->greaterThan($today)) {
                $when = $today->copy()->subMinutes(random_int(30, 600));
            }
            $made += $this->one($when, $todayCount + $k, $pool, $topicIds);
        }
        $this->line('  month to '.$today->toDateString().' → cumulative '.$made);

        $this->info('seeded='.$made);

        return self::SUCCESS;
    }

    private function one(Carbon $when, int $k, array $pool, array $topicIds): int
    {
        $phrase = self::PHRASES[$k % count(self::PHRASES)];
        $template = self::TEMPLATES[intdiv($k, count(self::PHRASES)) % count(self::TEMPLATES)];
        $title = sprintf($template, $phrase);
        $base = $title;
        $n = 1;
        while (DB::table('questions')->where('title', $title)->exists()) {
            $title = rtrim($base, '?').' ('.(++$n).')?';
        }

        $at = $when->timestamp;
        $author = $pool[random_int(0, count($pool) - 1)];
        $slug = $this->slug($title);

        $qid = DB::table('questions')->insertGetId([
            'user_id' => $author, 'title' => $title,
            'body' => sprintf(self::BODIES[$k % count(self::BODIES)], $phrase),
            'slug' => $slug, 'audience' => 'public', 'hub_priority' => 1,
            'published_at' => $when, 'created_at' => $when, 'updated_at' => $when,
            'hidden_at' => null, 'authored_by_ai' => 0,
        ]);

        DB::table('question_seo')->insert([
            'question_id' => $qid, 'seo_title' => mb_substr($title, 0, 200),
            'meta_description' => mb_substr(sprintf('%s explained by people who do it: %s, and what to check before it goes wrong.', ucfirst($phrase), $title), 0, 300),
            'slug' => $slug, 'noindex' => 0,
        ]);
        DB::table('question_topics')->insert(['question_id' => $qid, 'topic_id' => $topicIds[$k % count($topicIds)]]);
        $this->likes('question_likes', 'question_id', $qid, random_int(105, 220), $at, $pool, [$author]);

        $answered = [];
        for ($a = 0, $num = random_int(6, 10); $a < $num; $a++) {
            do {
                $aa = $pool[random_int(0, count($pool) - 1)];
            } while ($aa === $author || in_array($aa, $answered, true));
            $answered[] = $aa;

            $aAt = min($at + random_int(600, 9000) * ($a + 1), now()->timestamp);
            $aid = DB::table('answers')->insertGetId([
                'question_id' => $qid, 'user_id' => $aa, 'body' => self::ANSWERS[($a + $qid) % count(self::ANSWERS)],
                'edited_once' => 0, 'audience' => 'public', 'authored_by_ai' => 0,
                'published_at' => date('Y-m-d H:i:s', $aAt), 'created_at' => date('Y-m-d H:i:s', $aAt),
                'hidden_at' => null, 'removed_at' => null,
            ]);
            $this->likes('answer_likes', 'answer_id', $aid, random_int(6, 30), $aAt, $pool, [$aa, $author]);

            for ($r = 0, $nr = random_int(0, 2); $r < $nr; $r++) {
                $ra = $pool[random_int(0, count($pool) - 1)];
                $rAt = min($aAt + random_int(900, 5400), now()->timestamp);
                $cid = DB::table('answer_comments')->insertGetId([
                    'answer_id' => $aid, 'user_id' => $ra, 'body' => self::REPLIES[($r + $aid) % count(self::REPLIES)],
                    'depth' => 0, 'edited_once' => 0, 'created_at' => date('Y-m-d H:i:s', $rAt),
                    'hidden_at' => null, 'removed_at' => null,
                ]);
                $this->likes('comment_likes', 'comment_id', $cid, random_int(0, 4), $rAt, $pool, [$ra]);
            }
        }

        RankScore::recompute((int) $qid);

        return 1;
    }

    private function likes(string $table, string $fk, int $id, int $want, int $at, array $pool, array $exclude): void
    {
        $rows = [];
        $seen = [];
        $last = min($at + 604800, now()->timestamp);
        for ($k = 0; $k < $want * 3 && count($rows) < $want; $k++) {
            $u = $pool[random_int(0, count($pool) - 1)];
            if (isset($seen[$u]) || in_array($u, $exclude, true)) {
                continue;
            }
            $seen[$u] = true;
            $rows[] = [$fk => $id, 'user_id' => $u, 'created_at' => date('Y-m-d H:i:s', random_int($at, max($at, $last)))];
        }
        if ($rows !== []) {
            DB::table($table)->insert($rows);
        }
    }

    private function slug(string $title): string
    {
        $base = trim(preg_replace('/-+/', '-', mb_strtolower(preg_replace('/[^a-z0-9]+/i', '-', $title))), '-');
        $base = mb_substr($base, 0, 80);
        $slug = $base;
        $n = 1;
        while (DB::table('questions')->where('slug', $slug)->exists()) {
            $slug = $base.'-'.(++$n);
        }

        return $slug;
    }
}
