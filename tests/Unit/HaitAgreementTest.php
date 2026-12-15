<?php

use App\Domain\Hait\Report\Agreement;

it('measures agreement beyond chance', function () {
    $pairs = [['Y', 'Y'], ['Y', 'Y'], ['Y', 'A'], ['A', 'A'], ['B', 'A'], ['Y', 'Y']];

    expect(Agreement::percent($pairs))->toEqualWithDelta(66.6667, 0.001)
        ->and(Agreement::kappa($pairs))->toEqualWithDelta(9 / 21, 0.0001)
        ->and(Agreement::binary($pairs))->toBe([['Y', 'Y'], ['Y', 'Y'], ['Y', 'N'], ['N', 'N'], ['N', 'N'], ['Y', 'Y']])
        ->and(Agreement::kappa(Agreement::binary($pairs)))->toEqualWithDelta(0.6667, 0.0001)
        ->and(Agreement::perLetter($pairs)['A'])->toBe(['first' => 1, 'reviewer' => 3, 'both' => 1, 'pct_of_first' => 100.0])
        ->and(Agreement::perLetter($pairs)['B'])->toBe(['first' => 1, 'reviewer' => 0, 'both' => 0, 'pct_of_first' => 0.0]);
});

it('leaves kappa undefined with no pairs or one shared letter', function () {
    expect(Agreement::kappa([]))->toBeNull()
        ->and(Agreement::percent([]))->toBeNull()
        ->and(Agreement::kappa([['Y', 'Y'], ['Y', 'Y']]))->toBeNull()
        ->and(Agreement::reading(null))->toBe('คำนวณไม่ได้')
        ->and(Agreement::reading(-0.1))->toBe('ต่ำกว่าการเดา')
        ->and(Agreement::reading(0.6))->toBe('ปานกลาง')
        ->and(Agreement::reading(0.81))->toBe('ดีมาก');
});
