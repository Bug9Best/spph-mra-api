<?php

use App\Domain\Hait\Review\HaitReviewAssignment;

it('deals the records round-robin and skips the first auditor', function () {
    expect(HaitReviewAssignment::assign([[10, 1], [11, 2], [12, 3], [13, 1]], [1, 2, 3]))
        ->toBe([[10, 2], [11, 3], [12, 1], [13, 2]]);
});

it('leaves a record out when the only reviewer is its first auditor', function () {
    expect(HaitReviewAssignment::assign([[10, 5], [11, 6]], [5, 5]))->toBe([[10, null], [11, 5]]);
    expect(HaitReviewAssignment::assign([[10, 5]], []))->toBe([[10, null]]);
});
