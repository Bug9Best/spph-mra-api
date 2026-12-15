<?php

use App\Domain\Mra\IpdAudit;
use App\Domain\Mra\IpdTopic;
use App\Domain\Mra\RemarkCodec;
use App\Domain\Mra\TopicScore;

it('applies the legacy topic rules: topic 2 has 7 criteria, topics 7-11 can be NA', function () {
    expect(IpdTopic::fromMaster(2, 'Other', false)->maxCriteria)->toBe(7)
        ->and(IpdTopic::fromMaster(1, 'Dx', false)->maxCriteria)->toBe(9)
        ->and(IpdTopic::fromMaster(9, 'Operative note', false)->canBeNa)->toBeTrue()
        ->and(IpdTopic::fromMaster(12, 'Nurses note', false)->canBeNa)->toBeFalse();
});

it('scores a topic like the legacy save', function (TopicScore $score, int $raw, int $full) {
    expect($score->rawScore(9))->toBe($raw)->and($score->fullScore(9))->toBe($full);
})->with([
    'ticked criteria' => [new TopicScore(1, checked: [1, 2, 3]), 3, 9],
    'NA criteria lower the full score' => [new TopicScore(1, checked: [1, 2], naColumns: [8, 9]), 2, 7],
    'a criterion cannot be both ticked and NA' => [new TopicScore(1, checked: [9], naColumns: [9]), 0, 8],
    'NA topic scores 0 of 0' => [new TopicScore(7, na: true, checked: [1, 2]), 0, 0],
    'Missing scores 0 of the full criteria' => [new TopicScore(1, missing: true, checked: [1], naColumns: [9]), 0, 9],
    'No record scores 0 of the full criteria' => [new TopicScore(1, noRecord: true), 0, 9],
]);

it('ignores criteria beyond the topic and out of range', function () {
    $score = new TopicScore(2, checked: [1, 7, 8, 9, 10, 0]);

    expect($score->ticked(7))->toBe([1, 7])->and($score->rawScore(7))->toBe(2);
});

it('totals an audit over every topic, adding blank rows for the missing ones', function () {
    $topics = [IpdTopic::fromMaster(1, 'Dx', false), IpdTopic::fromMaster(2, 'Other', false), IpdTopic::fromMaster(12, 'Nurse', false)];
    $audit = new IpdAudit(null, 'A1', null, 'ผู้ป่วย', null, null, null, null, null, '2026-01-01', null, [], '', '', [
        new TopicScore(1, checked: range(1, 9)),
        new TopicScore(12, na: true),
    ]);

    $audit->score($topics);

    expect(count($audit->scores))->toBe(3)
        ->and($audit->totalScore)->toBe(9)
        ->and($audit->totalFullScore)->toBe(9 + 7 + 9)
        ->and($audit->totalPercent)->toBe(36.0)
        ->and($audit->scoreFor(12)->na)->toBeFalse();
});

it('reads every remark shape the legacy rows hold', function (?string $raw, array $texts, array $na) {
    expect(RemarkCodec::decode($raw))->toBe([$texts, $na]);
})->with([
    'empty' => [null, [], []],
    'empty list' => ['[]', [], []],
    'texts and NA tags' => ['["ไม่ครบ","[NA_C7]","[NA_C9]"]', ['ไม่ครบ'], [7, 9]],
    'JSON nested in JSON' => ['["[\"ก\",\"ข\"]"]', ['ก', 'ข'], []],
    'comma-separated text' => ['ก, ข', ['ก', 'ข'], []],
    'plain text' => ['ข้อความ', ['ข้อความ'], []],
]);

it('writes remarks as a JSON list with the NA tags last', function () {
    expect(RemarkCodec::encode(['ไม่ครบ'], [3]))->toBe('["ไม่ครบ","[NA_C3]"]')
        ->and(RemarkCodec::encode([], []))->toBe('[]');
});
