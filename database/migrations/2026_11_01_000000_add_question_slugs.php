<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Give every question a real, unique, SEO friendly slug so its permalink can be
 * /what-is-a-drop instead of /q/658/what-is-a-drop.
 *
 * Additive: adds the column, backfills it, then adds the unique index. Legacy
 * /q/{id}/{slug} URLs keep working and redirect to the new permalink.
 */
return new class extends Migration
{
    /** Single segment routes the catch all slug route must not swallow. */
    private const RESERVED = [
        'discover', 'search', 'topics', 'people', 'user', 'login', 'signup', 'forgot',
        'reset', 'verify', 'logout', 'home', 'dashboard', 'saved', 'my-feed', 'questions',
        'question_view', 'question_edit', 'answer_edit', 'feed', 'feed_home', 'feed_poll',
        'settings', 'notifications', 'notifications_poll', 'messages', 'communities',
        'telegram_file', 'reports', 'moderation', 'admin', 'assets', 'storage', 'q',
        'answers', 'comments', 'webhooks', 'sitemap',
    ];

    public function up(): void
    {
        if (Schema::hasColumn('questions', 'slug')) {
            return;
        }

        Schema::table('questions', function (Blueprint $table) {
            $table->string('slug', 200)->nullable()->after('title');
        });

        $taken = [];
        $seoSlugs = Schema::hasTable('question_seo')
            ? DB::table('question_seo')->whereNotNull('slug')->pluck('slug', 'question_id')->all()
            : [];

        DB::table('questions')->select('id', 'title')->orderBy('id')->chunk(500, function ($rows) use (&$taken, $seoSlugs) {
            foreach ($rows as $row) {
                $base = trim((string) ($seoSlugs[$row->id] ?? '')) ?: Str::slug((string) $row->title);
                $base = Str::limit($base, 180, '');
                if ($base === '') {
                    $base = 'question-'.$row->id;
                }
                if (in_array($base, self::RESERVED, true)) {
                    $base .= '-discussion';
                }

                $slug = $base;
                $n = 2;
                while (isset($taken[$slug])) {
                    $slug = $base.'-'.$n;
                    $n++;
                }
                $taken[$slug] = true;

                DB::table('questions')->where('id', $row->id)->update(['slug' => $slug]);
            }
        });

        Schema::table('questions', function (Blueprint $table) {
            $table->unique('slug', 'questions_slug_unique');
        });

        // Custom canonical URLs pointing at the old /q/ shape fall back to the new slug.
        if (Schema::hasTable('question_seo') && Schema::hasColumn('question_seo', 'canonical_url')) {
            DB::table('question_seo')->where('canonical_url', 'like', '%/q/%')->update(['canonical_url' => null]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('questions', 'slug')) {
            Schema::table('questions', function (Blueprint $table) {
                $table->dropUnique('questions_slug_unique');
                $table->dropColumn('slug');
            });
        }
    }
};
