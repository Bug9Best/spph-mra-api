<?php

use App\Application\Hait\HaitQualityReports;
use App\Domain\Hait\Report\IcdTally;

it('adds up records and their letters', function () {
    $letters = fn (array $e) => $e + array_fill_keys(IcdTally::LETTERS, 0);
    $t = new IcdTally;
    $t->add(['n' => 2, 'y' => 2, 'np' => 1, 'yp' => 1, 'e' => $letters([])]);
    $t->add(['n' => 3, 'y' => 1, 'np' => 1, 'yp' => 0, 'e' => $letters(['G' => 1, 'A' => 1])]);

    expect($t->toArray())->toBe(['heads' => 2, 'codes' => 5, 'correct' => 3, 'pdx' => 2, 'pdx_correct' => 1, 'full' => 1, 'pdx_pct' => 50.0, 'all_pct' => 60.0, 'case_pct' => 50.0])
        ->and($t->topLetter())->toBe(['A', 1])
        ->and((new IcdTally)->allPercent())->toBeNull();
});

it('lights green at the target, amber within 10 points, red below', function () {
    expect(HaitQualityReports::light(90, 90))->toBe('green')
        ->and(HaitQualityReports::light(80, 90))->toBe('amber')
        ->and(HaitQualityReports::light(79.99, 90))->toBe('red')
        ->and(HaitQualityReports::light(null, 90))->toBe('none');
});
