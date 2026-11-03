<?php

namespace Tests\Unit;

use App\DiscussionImport\ProvisionalTextParser;
use PHPUnit\Framework\TestCase;

final class ProvisionalTextParserTest extends TestCase
{
    private function fixture(): string
    {
        return file_get_contents(__DIR__.'/../Fixtures/discussion-provisional.synthetic.txt');
    }

    public function test_both_provisional_families_preserve_answer_context_and_like_baseline_candidates(): void
    {
        $result = (new ProvisionalTextParser())->parse($this->fixture());
        self::assertCount(2, $result['units']);
        self::assertSame('held', $result['file_status']);
        $expected = [[11, 4], [7, 3]];
        foreach ($result['units'] as $i => $unit) {
            self::assertFalse($unit['commit_eligible']);
            self::assertCount(2, $unit['answers']);
            foreach ($unit['answers'] as $j => $answer) {
                self::assertSame($unit['source_id'], $answer['question_source_id']);
                self::assertSame((string) ($j + 1), $answer['source_id']);
                self::assertSame((string) $expected[$i][$j], $answer['counters'][0]['value_decimal']);
                self::assertSame('historical_answer_like_baseline_candidate', $answer['counters'][0]['mapping']);
                self::assertCount(2, $answer['replies']);
                foreach ($answer['replies'] as $reply) {
                    self::assertSame($unit['source_id'], $reply['question_source_id']);
                    self::assertSame($answer['source_id'], $reply['answer_source_id']);
                    self::assertNull($reply['parent_reply_id']);
                    self::assertSame('direct_answer', $reply['parent_status']);
                }
            }
        }
        self::assertCount(3, $result['units'][0]['unknown_metadata']);
        self::assertArrayNotHasKey('FixtureFieldA', $result['units'][0]['metadata']);
        self::assertNull($result['units'][1]['answers'][0]['date']);
        self::assertNull($result['units'][1]['answers'][1]['date']);
    }

    public function test_question_marks_body_triangles_and_mentions_do_not_split_records(): void
    {
        $result = (new ProvisionalTextParser())->parse($this->fixture());
        $answer = $result['units'][0]['answers'][0];
        self::assertStringContainsString('Is this a new question?', $answer['body']);
        self::assertStringContainsString('▲ 800', $answer['body']);
        self::assertCount(1, $answer['counters']);
        self::assertStringContainsString('— with an internal dash.', $answer['replies'][0]['body']);
        self::assertStringContainsString("Multiline fabricated reply.\nIt continues", $result['units'][1]['answers'][0]['replies'][0]['body']);
        self::assertNull($answer['replies'][1]['parent_reply_id']);
    }

    public function test_calendar_dates_keep_day_precision_without_inventing_a_timezone_or_timestamp(): void
    {
        $parser = new ProvisionalTextParser();
        foreach (['2024-02-03', '2024/02/03', '3 February 2024'] as $input) {
            $date = $parser->calendarDate($input);
            self::assertSame('calendar_valid', $date['status']);
            self::assertSame($input, $date['original']);
            self::assertSame('2024-02-03', $date['calendar']);
            self::assertSame('day', $date['precision']);
            self::assertNull($date['timezone']);
            self::assertNull($date['timestamp']);
        }
        foreach (['03/04/2025', '2024-02-30', '2 days ago', '2024/02-03'] as $input) {
            self::assertSame('unknown', $parser->calendarDate($input)['status']);
        }
    }

    public function test_preambles_unknown_metadata_repeated_ids_and_unsupported_boundaries_are_held(): void
    {
        $parser = new ProvisionalTextParser();
        $result = $parser->parse("Fabricated preamble\n".$this->fixture());
        self::assertSame('quarantined', $result['file_status']);
        self::assertSame(1, $result['unassigned_regions']);
        self::assertContains('E_FILE_COVERAGE_UNRESOLVED', $result['units'][0]['issues']);
        $result = $parser->parse(str_replace('QUESTION 9002', 'QUESTION 9001', $this->fixture()));
        self::assertContains('E_QUESTION_ID_REPEATED', $result['units'][0]['issues']);
        self::assertContains('E_QUESTION_ID_REPEATED', $result['units'][1]['issues']);
        $result = $parser->parse(str_replace('Answer 2 — @fake_two', 'Answer 2 : @fake_two', $this->fixture()));
        self::assertContains('E_BOUNDARY_UNSUPPORTED', $result['units'][0]['issues']);
    }

    public function test_repeated_or_out_of_range_counters_are_flagged_without_summing(): void
    {
        $parser = new ProvisionalTextParser();
        $result = $parser->parse(str_replace('▲ 11', '▲ 11 · ▲ 12', $this->fixture()));
        $answer = $result['units'][0]['answers'][0];
        self::assertCount(2, $answer['counters']);
        self::assertContains('E_COUNTER_CONFLICT', $answer['issues']);
        self::assertSame(['11', '12'], array_column($answer['counters'], 'value_decimal'));
        $result = $parser->parse(str_replace('▲ 11', '▲ 4294967296', $this->fixture()));
        self::assertContains('E_COUNTER_RANGE', $result['units'][0]['answers'][0]['issues']);
    }

    public function test_the_owner_supplied_synthetic_fixture_is_held_and_has_expected_structure(): void
    {
        $path = 'C:/Users/kikom/Downloads/quesvi-synthetic-format-fixture.txt';
        if (! is_file($path)) {
            self::markTestSkipped('Optional explicitly synthetic owner fixture unavailable.');
        }
        $result = (new ProvisionalTextParser())->parse(file_get_contents($path));
        self::assertCount(2, $result['units']);
        self::assertSame('held', $result['file_status']);
        $answers = array_merge(...array_column($result['units'], 'answers'));
        self::assertCount(4, $answers);
        self::assertSame(8, array_sum(array_map(static fn ($answer) => count($answer['replies']), $answers)));
        self::assertSame(['11', '4', '7', '3'], array_map(static fn ($answer) => $answer['counters'][0]['value_decimal'], $answers));
    }
}
