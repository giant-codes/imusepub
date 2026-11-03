<?php

declare(strict_types=1);

namespace App\DiscussionImport;

/** Isolated model of historical answer likes; it never writes native reaction rows. */
final class HistoricalAnswerLikeBaseline
{
    /** @var array<string, array{provenance: string, count: int}> */
    private array $baselines = [];

    /** @var array<string, int> */
    private array $nativeLikes = [];

    public function import(string $answerKey, string $provenanceKey, int $count): string
    {
        if ($answerKey === '' || $provenanceKey === '' || $count < 0 || $count > 4294967295) {
            return 'held_invalid';
        }

        $current = $this->baselines[$answerKey] ?? null;
        if ($current === null) {
            $this->baselines[$answerKey] = ['provenance' => $provenanceKey, 'count' => $count];

            return 'stored';
        }
        if ($current['provenance'] === $provenanceKey && $current['count'] === $count) {
            return 'reused';
        }

        return 'held_conflict';
    }

    public function addNativeLike(string $answerKey): void
    {
        $this->nativeLikes[$answerKey] = ($this->nativeLikes[$answerKey] ?? 0) + 1;
    }

    public function removeNativeLike(string $answerKey): void
    {
        $this->nativeLikes[$answerKey] = max(0, ($this->nativeLikes[$answerKey] ?? 0) - 1);
    }

    public function total(string $answerKey): int
    {
        return ($this->baselines[$answerKey]['count'] ?? 0) + ($this->nativeLikes[$answerKey] ?? 0);
    }
}
