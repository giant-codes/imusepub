<?php

/**
 * Realism layer tuning. Every rate lives here so the distribution, roster and
 * follow-up behaviour can be re-tuned without touching code.
 *
 * All arrays are weight => value tables read by App\Support\Realism\Weighted::pick().
 */
return [
    // -- roster ---------------------------------------------------------
    'roster' => [
        // First line of defence: never run on a thin pool.
        'min_eligible_users' => 60,
        // A user must have joined at least this long before "now" to predate any backfill.
        'min_account_age_days' => 60,
        // No author receives more seeded answers than this in a rolling window...
        'max_seeded_answers_per_window' => 3,
        // ...of this many days.
        'seed_window_days' => 7,
        // Deliberate spread: some authors rest, so profile growth reads human.
        'cooldown_hours' => 6,
        // Tier split (fractions of the roster).
        'tier_split' => ['core' => 0.22, 'mid' => 0.33, 'tail' => 0.45],
        // Production weighting: how often each tier is drawn for an answer.
        'tier_weight' => ['core' => 60, 'mid' => 30, 'tail' => 10],
        // Fraction of picks biased to an author whose affinity matches the item's category.
        'affinity_share' => 0.80,
        // A tail-tier author needs an explicit affinity to qualify without prior answers.
        'tail_requires_affinity' => true,
        // Backfill budget for a roster author with too few prior answers.
        'backfill_below' => 12,
        'backfill_min' => 12,
        'backfill_max' => 25,
        // Backfilled answers spread across this many months, newest first.
        'backfill_months_min' => 4,
        'backfill_months_max' => 10,
        // How many distinct categories to remember per author.
        'affinity_categories' => 6,
    ],

    // -- distribution ---------------------------------------------------
    // Answers per item. There is NEVER a zero-answer question: the old 8% zero bucket
    // folds into 1. Keys must be distinct (they are the weights); '6-10' is a range.
    'answers_per_item' => [26 => 1, 30 => 2, 25 => 3, 12 => 4, 5 => 5, 2 => '6-10'],
    'replies_per_answer' => [55 => 0, 30 => 1, 10 => 2, 5 => 3],
    // Orphan items (0-1 answers) get a flat small like count. (Distinct keys = weights.)
    'orphan_likes' => [1 => 0, 4 => 1, 5 => 2],
    // Non-orphan question likes, scaled to answer count.
    'question_likes' => [20 => 0, 45 => 1, 25 => 4, 8 => 10, 2 => 26],
    // Answer/comment likes before scaling.
    'answer_likes_band' => [30 => 0, 45 => 1, 20 => 4, 5 => 10],
    'likes_scale_per_answer' => 0.6,
    // Gap from the question to its first child answer. Weights (they sum to 1.0).
    // Kept 1-6h dominant with a small tail so a 15-item median lands ~90-300 minutes.
    'first_answer_gap' => [
        'same_minute' => 0.02,
        'under_1h' => 0.15,
        '1_6h' => 0.60,
        '6_24h' => 0.16,
        '1_3d' => 0.06,
        'over_3d' => 0.01,
    ],
    // Gap between consecutive children (fraction of the first-answer gap, plus jitter).
    'child_gap_scale' => [0.15, 1.35],
    // Chance the OP replies once in their own thread.
    'op_reply_chance' => 0.30,
    // Chance the OP posts a follow-up self-answer.
    'self_answer_chance' => 0.05,
    // Batch jitter: target * (1 +/- this).
    'batch_jitter' => 0.60,
    // Diurnal shape by local hour (24 weights, index = hour).
    'diurnal' => [
        22, 18, 14, 12, 14, 22, 38, 62, 92, 100, 96, 88,
        84, 90, 94, 92, 86, 78, 70, 66, 58, 48, 36, 28,
    ],
    'weekend_factor' => 0.55,

    // -- titles / bodies ------------------------------------------------
    'title' => [
        'min_length' => 20,
        // Fraction of titles deliberately left non-optimized.
        'non_optimized_share' => 0.25,
    ],
    'body' => [
        'min_length' => 120,
        'soft_max_length' => 900,
        'median_length' => 280,
    ],

    // -- voice ----------------------------------------------------------
    'voice' => [
        'sentence_words' => [6, 28],
        'capitalization' => ['proper' => 0.7, 'lowercase' => 0.18, 'mixed' => 0.12],
        'terseness' => [0.0, 1.0],
        'typo_rate' => [0.0, 0.03],
        'filler_words' => [
            'tbh', 'honestly', 'fwiw', 'imo', 'ngl', 'anyway', 'basically', 'kinda', 'sort of', 'i mean',
        ],
        'openers' => [
            'Yeah,', 'Right,', 'Not really,', 'Depends.', 'So,', 'Hmm,', 'Fair point.', 'One thing:',
        ],
        'closers_question_chance' => 0.35,
        // Mix: one-liner / hedged / wrong-then-corrected.
        'one_liner_chance' => 0.15,
        'hedged_chance' => 0.10,
        'wrong_chance' => 0.08,
        'contractions_chance' => 0.55,
    ],

    // -- phase 4/5/6 ----------------------------------------------------
    'duplicate_window_items' => 50,
    'marketplace_link' => [
        'url' => 'https://cardexmarket.shop/',
        'max_per_answers' => 6, // at most one link per six answers
        'chance_per_answer' => 0.12, // kept under 1/6 so a small batch cannot breach the cap
        'anchors' => ['they carry it', 'worth a look', 'the ones I use', 'that shop', 'source I use'],
    ],
    'mix' => [
        'one_liner_chance' => 0.15,
        'hedged_chance' => 0.10,
        'correctable_chance' => 0.08,
    ],
    'follow_up' => [
        'late_reply_chance' => 0.40,
        'late_reply_days_min' => 3,
        'late_reply_days_max' => 30,
        'op_edit_chance' => 0.12,
        'op_edit_hours_min' => 1,
        'op_edit_hours_max' => 48,
        'delete_answer_chance' => 0.05,
        'lock_chance' => 0.03,
    ],
    'lint' => [
        'max_same_answer_count_share' => 0.70,
        'max_first_time_author_share' => 0.40,
        'max_author_items_in_batch' => 3,
        'max_marketplace_link_share' => 1 / 6,
        'min_distinct_gaps' => 2,
        'min_distinct_title_lengths' => 3,
        // VARIANCE checks are meaningless on a tiny batch: skip them below this size.
        'variance_min_batch' => 5,
        // VARIANCE checks are evaluated against the last N published items, not the batch.
        'variance_window' => 50,
    ],
    'sitemap' => [
        // Regenerate the affected child group at most this often.
        'debounce_minutes' => 5,
    ],
    // -- timing ---------------------------------------------------------
    'backdate' => [
        // How far back a question may be dated. Children then spread forward from it,
        // so this is also the ceiling on the whole item's time span.
        'min_minutes' => 20,
        'max_minutes' => 4320, // 72h
    ],

    // -- archive retrofit ------------------------------------------------
    // Decision rule: median imported answer body is 309 chars (>=120), so the RAISED
    // branch is in force (3% moved out of bands 1 and 2 into 3-4). Bands are explicit
    // lo/hi bounds so the selector is deterministic.
    'archive' => [
        'branch' => 'raised',
        'target_distribution' => [
            ['min' => 1, 'max' => 1, 'weight' => 22],
            ['min' => 2, 'max' => 2, 'weight' => 19],
            ['min' => 3, 'max' => 3, 'weight' => 18],
            ['min' => 4, 'max' => 4, 'weight' => 13],
            ['min' => 5, 'max' => 7, 'weight' => 15],
            ['min' => 8, 'max' => 12, 'weight' => 8],
            ['min' => 13, 'max' => 20, 'weight' => 4],
            ['min' => 21, 'max' => null, 'weight' => 1],
        ],
        // Nudges the KEPT length mix toward the bucket target without touching quality order.
        'bucket_multipliers' => ['<120' => 1.5, '120-199' => 2.0, '200-399' => 1.0, '400+' => 0.95],
        // Global KEPT length-bucket targets (% of kept answers). Used by realism:archive:rebalance.
        'bucket_targets' => ['<120' => 8, '120-199' => 14, '200-399' => 58, '400+' => 20],
        'bucket_tolerance_pp' => 3,
        'single_answer_band' => [0.20, 0.24],
        'link_cap' => 1 / 6,
        'default_chunk' => 200,
        'min_body' => 120,
        // B3b: comments per surviving answer. Mean lands ~1.49.
        'comment_target_distribution' => [
            ['min' => 0, 'max' => 0, 'weight' => 45],
            ['min' => 1, 'max' => 1, 'weight' => 29],
            ['min' => 2, 'max' => 2, 'weight' => 12],
            ['min' => 3, 'max' => 5, 'weight' => 9],
            ['min' => 6, 'max' => 10, 'weight' => 3],
            ['min' => 11, 'max' => 25, 'weight' => 1.4],
            ['min' => 26, 'max' => 60, 'weight' => 0.6],
        ],
        // B5 native like bands (question / answer). Rendered count == native rows.
        'likes_native_only' => true,
        'like_question_band' => [
            ['min' => 0, 'max' => 0, 'weight' => 20],
            ['min' => 1, 'max' => 5, 'weight' => 30],
            ['min' => 6, 'max' => 15, 'weight' => 25],
            ['min' => 16, 'max' => 40, 'weight' => 15],
            ['min' => 41, 'max' => 100, 'weight' => 8],
            ['min' => 101, 'max' => 600, 'weight' => 2],
        ],
        'like_answer_band' => [
            ['min' => 0, 'max' => 0, 'weight' => 45],
            ['min' => 1, 'max' => 3, 'weight' => 30, 'p' => 0.5],
            ['min' => 4, 'max' => 9, 'weight' => 15],
            ['min' => 10, 'max' => 25, 'weight' => 8],
            ['min' => 26, 'max' => 90, 'weight' => 2],
        ],
        // score = len*0.38 + likes*0.30 + rarity*0.27 (+jitter); long bodies damped x0.88
        'score_weights' => ['length' => 0.38, 'likes' => 0.30, 'rarity' => 0.27],
        'score_jitter' => 0.08,
        'length_damp_threshold' => 500,
        'length_damp' => 0.88,
    ],

    // Drip: how many items the daily enqueuer schedules, and the local hour window their
    // `scheduled_at` is spread across. The weekend factor comes from the diurnal curve.
    'drip' => [
        'per_day_min' => 20,
        'per_day_max' => 40,
        'hour_from' => 6,
        'hour_to' => 23,
        // min_batch / max_hold_minutes live under `batch` and pace the publisher tick.
    ],

    'batch' => [
        // Default items per scheduled batch before jitter.
        'target_size' => 10,
        // Hold a tick if fewer than this many items are due (merge with the next tick)...
        'min_batch' => 5,
        // ...unless the oldest due item is older than this, then publish what is there.
        'max_hold_minutes' => 20,
    ],

    // Post-publish side effects run through a queued job so SMTP never blocks publish.
    'notify' => [
        'enabled' => true,
    ],

    // Which threads the post-publish follow-up may touch: 'seeded' or 'all'.
    'followup_scope' => env('REALISM_FOLLOWUP_SCOPE', 'seeded'),

    // Phrase-log retention: keep roughly this many rows (>= duplicate window).
    'phrase_log_keep' => 2000,
];
