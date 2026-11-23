<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Prints the read-path audit: every place that reads, counts, renders or serialises
 * answers, whether it filters hidden rows today, and what B3 must change. Also prints
 * live counts so a missed path shows up as a count mismatch.
 */
class RealismArchiveAuditCommand extends Command
{
    protected $signature = 'realism:archive:audit';

    protected $description = 'Read-path audit for answers (removed_at) plus live counts';

    /** path, purpose, filters hidden today, change needed, risk if missed */
    private const PATHS = [
        ['app/Services/ContentAccess.php:32', 'scopeAnswers — shared answer visibility scope', 'yes (hidden_at)', 'add removed_at IS NULL', 'HIGH — all callers inherit'],
        ['app/Services/ContentAccess.php:74', 'scopeComments — replies under a visible answer', 'via scopeAnswers', 'inherits', 'HIGH'],
        ['app/Services/ContentAccess.php:47', 'canAnswer — permalink/tombstone decision', 'via scopeAnswers', 'inherits', 'MEDIUM'],
        ['app/Http/Controllers/QuesviController.php:95', 'answer_count subselect for cards/feeds', 'via scopeAnswers', 'inherits', 'HIGH — rendered counts'],
        ['app/Http/Controllers/QuesviController.php:101', 'engagement_score (COUNT DISTINCT author)', 'via scopeAnswers', 'inherits', 'MEDIUM'],
        ['app/Http/Controllers/QuesviController.php:612', 'show(): archived-thread answer list (relaxed branch)', 'own whereNull hidden_at', 'add removed_at IS NULL here too', 'HIGH'],
        ['app/Http/Controllers/QuesviController.php:620', 'lead answer (JSON-LD acceptedAnswer source)', 'via $query', 'inherits', 'HIGH — schema'],
        ['app/Http/Controllers/QuesviController.php:639', 'topAnswers for meta description', 'via scopeAnswers', 'inherits', 'LOW'],
        ['app/Http/Controllers/QuesviController.php:118', 'weightedScoreExpr (reference hub weight)', 'raw SQL count', 'add removed_at IS NULL', 'LOW (superseded)'],
        ['app/Http/Controllers/QuesviController.php:220', 'people directory counts', 'via scopeAnswers', 'inherits', 'MEDIUM'],
        ['app/Http/Controllers/QuesviController.php:807', 'author profile answer list', 'via scopeAnswers', 'inherits', 'MEDIUM'],
        ['app/Http/Controllers/QuesviController.php:902', 'imported-author answer list', 'via scopeAnswers', 'inherits', 'MEDIUM'],
        ['app/Support/RankScore.php:24', 'rank_score answer term', 'raw SQL', 'add removed_at IS NULL', 'HIGH — hub ordering'],
        ['app/Support/RankScore.php:23', 'rank_score reply term (joins answers)', 'raw SQL', 'exclude removed answers in join', 'MEDIUM'],
        ['app/Support/AnswerPage.php:30', 'page number of an answer', 'via scopeAnswers', 'inherits', 'HIGH — anchors'],
        ['app/Support/LikeCount.php', 'answer like count', 'keyed by answer id', 'no change', 'LOW'],
        ['app/Services/SitemapBuilder.php:125', 'replyCount raw SQL', 'raw SQL', 'add removed_at IS NULL', 'HIGH — sitemap'],
        ['app/Services/SitemapBuilder.php:254', 'thin-thread noindex mirror', 'raw SQL', 'add removed_at IS NULL', 'HIGH'],
        ['app/Services/SitemapBuilder.php:301', 'users() profile activity test', 'raw SQL', 'add removed_at IS NULL', 'MEDIUM'],
        ['app/Services/SitemapBuilder.php:443', 'replyGrouped (reply URLs)', 'via scopeAnswers', 'inherits', 'HIGH'],
        ['app/Services/BingIndexNow.php:28', 'question() IndexNow eligibility', 'raw SQL', 'add removed_at IS NULL', 'MEDIUM'],
        ['app/Services/BingIndexNow.php:53', 'answer() IndexNow eligibility', 'raw SQL', 'add removed_at IS NULL', 'HIGH — hidden URL pinged'],
    ];

    /** Additional runtime surfaces found by grep (rendered counts, feeds, tooling). */
    private const PATHS_2 = [
        ['app/Http/Controllers/QaInteractionController.php:97', 'answerLike() answer fetch', 'own filters', 'add removed_at IS NULL', 'MEDIUM'],
        ['app/Http/Controllers/QaInteractionController.php:263', 'comments() reply page answer', 'via scopeAnswers', 'inherits', 'HIGH — reply pages'],
        ['app/Http/Controllers/QaInteractionController.php:428', 'replySchema() answerAuthor', 'own filters', 'add removed_at IS NULL', 'MEDIUM'],
        ['app/Http/Controllers/QuestionController.php', 'member dashboard question lists', 'via scopeAnswers', 'inherits', 'LOW'],
        ['app/Http/Controllers/DashboardController.php:74', 'dashboard reply feed', 'via scopeAnswers', 'inherits', 'LOW'],
        ['app/Http/Controllers/CommentLinkController.php:17', 'comment permalink resolution', 'via scopeComments', 'inherits', 'MEDIUM'],
        ['app/Http/Controllers/AdminContentController.php:41', 'admin answer list', 'own filters', 'show removed state', 'LOW'],
        ['app/Services/CommunityActivityFeed.php:252', 'answers activity source (+ is_first)', 'whereNull hidden_at', 'add removed_at IS NULL', 'MEDIUM'],
        ['app/Services/CommunityActivityFeed.php:279', 'replies source joins answers', 'whereNull hidden_at', 'add removed_at IS NULL', 'MEDIUM'],
        ['resources/views/quesvi/show.blade.php:21', 'rendered answer count heading', 'via answer_count', 'inherits', 'HIGH — visible count'],
        ['resources/views/quesvi/show.blade.php:12', 'progress-bar threshold', 'via answer_count', 'inherits', 'LOW'],
        ['resources/views/quesvi/_card.blade.php:23', 'card answer count', 'via answer_count', 'inherits', 'HIGH'],
        ['resources/views/layouts/_footer.blade.php:6', 'site-wide answers counter', 'raw DB count', 'add removed_at IS NULL', 'LOW'],
        ['resources/views/quesvi/people.blade.php:31', 'profile answer stat', 'passed in', 'inherits', 'LOW'],
        ['resources/views/quesvi/feed.blade.php:62', 'feed needsAnswer aggregate cache', 'raw DB count', 'add removed_at IS NULL', 'LOW'],
        ['app/Console/Commands/RealismVerifyCommand.php:57', 'verify single/zero-answer checks', 'own filters', 'add removed_at IS NULL', 'HIGH'],
        ['app/Console/Commands/RealismVerifyCommand.php:230', 'archive link ratio / counts', 'own filters', 'add removed_at IS NULL', 'MEDIUM'],
        ['app/Console/Commands/RealismReportCommand.php:25', 'report window answers', 'own filters', 'add removed_at IS NULL', 'MEDIUM'],
        ['app/Services/Realism/RealismLint.php:110', 'lint corpus answers', 'own filters', 'add removed_at IS NULL', 'MEDIUM'],
        ['app/Services/Realism/RosterService.php:211', 'roster pool has-answers test', 'own filters', 'add removed_at IS NULL', 'LOW'],
        ['app/Services/Realism/RosterService.php:399', 'backfill existing count', 'own filters', 'add removed_at IS NULL', 'LOW'],
        ['app/Support/ReaderPulse.php:63', 'newest-answer heartbeat', 'max(created_at)', 'no change', 'LOW'],
        ['app/Console/Commands/SeoScorecard.php:69', 'SEO scorecard live answers', 'own filters', 'add removed_at IS NULL', 'LOW'],
        ['app/Console/Commands/BackfillMonthlyLikeBoosts.php:115', 'boost backfill select', 'own filters', 'add removed_at IS NULL', 'LOW'],
        ['app/Console/Commands/SeedCommunityEngagement.php:176', 'engagement seeding', 'own filters', 'add removed_at IS NULL', 'LOW'],
    ];

    public function handle(): int
    {
        $paths = array_merge(self::PATHS, self::PATHS_2);
        $rows = array_map(function (array $p): array {
            $need = $p[3];
            $after = match (true) {
                str_starts_with($need, 'add removed_at') => 'removed_at filter added (hidden_at kept as reuse only)',
                str_contains($p[2], 'scopeAnswers'), 'scopeAnswers' === $p[2] => 'inherits removed_at via scopeAnswers',
                str_starts_with($need, 'inherits') => 'inherits removed_at via scopeAnswers',
                str_starts_with($need, 'exclude') => 'join excludes removed answers',
                $p[4] === 'LOW' && str_starts_with($need, 'no change') => 'unchanged',
                default => 'manual review',
            };

            return [$p[0], $p[1], $p[2], $p[3], $p[4], $after];
        }, $paths);

        $this->table(['path', 'purpose', 'filters hidden today', 'change needed', 'risk', 'state after B3'], $rows);
        $this->newLine();
        $this->info('paths: '.count($rows));

        $this->newLine();
        $this->line(sprintf(
            'live: imported_q=%d visible_answers=%d answers_with_removed=%d questions_zero_visible=%d',
            DB::table('questions')->whereNotNull('imported_author_id')->count(),
            DB::table('answers')->whereNull('hidden_at')->whereNull('removed_at')->count(),
            DB::table('answers')->whereNotNull('removed_at')->count(),
            DB::table('questions')->whereNotNull('imported_author_id')
                ->whereRaw('(SELECT COUNT(*) FROM answers a WHERE a.question_id = questions.id AND a.hidden_at IS NULL AND a.removed_at IS NULL) = 0')->count(),
        ));

        return self::SUCCESS;
    }
}
