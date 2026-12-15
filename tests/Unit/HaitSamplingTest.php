<?php

use App\Domain\Hait\HaitScope;
use App\Domain\Hait\Sampling\HaitSampling;
use App\Domain\Hait\Sampling\HaitStratum;
use App\Domain\Hait\Sampling\PopulationCsv;
use App\Domain\Shared\DomainException;

function ipdStrata(): array
{
    return [
        new HaitStratum('AB', 'A, B', 'A,B', 10),
        new HaitStratum('D50-89', 'เลือด', 'D50-D89', 5),
        new HaitStratum('O', 'O ไม่รวม O80', 'O!O800-O809', 10),
        new HaitStratum('OTHER', 'อื่นๆ', 'OTHER!Z380-Z389', 10),
    ];
}

it('samples the larger of the percentage and the minimum, never more than the population', function () {
    expect(HaitSampling::targetSize(1640, 5, 40))->toBe(82)
        ->and(HaitSampling::targetSize(1000, 3, 40))->toBe(40)
        ->and(HaitSampling::targetSize(2000, 3, 40))->toBe(60)
        ->and(HaitSampling::targetSize(25, 5, 40))->toBe(25)
        ->and(HaitSampling::targetSize(0, 5, 40))->toBe(0);
});

it('splits the target by the largest remainder so the quotas add up exactly', function () {
    $q = HaitSampling::quotas(41, ipdStrata());

    expect(array_sum($q))->toBe(41)
        ->and($q)->toBe(['AB' => 12, 'D50-89' => 6, 'O' => 12, 'OTHER' => 11]);
    expect(HaitSampling::quotas(0, ipdStrata()))->toBe(['AB' => 0, 'D50-89' => 0, 'O' => 0, 'OTHER' => 0]);
});

it('puts a diagnosis in the first stratum that takes it, else OTHER, and keeps excluded codes out of the draw', function () {
    $s = ipdStrata();

    expect(HaitSampling::assign('B20', $s))->toBe(['stratum' => 'AB', 'eligible' => true])
        ->and(HaitSampling::assign('d64.9', $s))->toBe(['stratum' => 'D50-89', 'eligible' => true])
        ->and(HaitSampling::assign('D90', $s))->toBe(['stratum' => 'OTHER', 'eligible' => true])
        ->and(HaitSampling::assign('O80.0', $s))->toBe(['stratum' => 'O', 'eligible' => false])
        ->and(HaitSampling::assign('O82.1', $s))->toBe(['stratum' => 'O', 'eligible' => true])
        ->and(HaitSampling::assign('Z38.0', $s))->toBe(['stratum' => 'OTHER', 'eligible' => false])
        ->and(HaitSampling::assign('', $s))->toBe(['stratum' => null, 'eligible' => false])
        ->and(HaitSampling::assign('X99', [new HaitStratum('AB', 'A, B', 'A,B', 10)]))->toBe(['stratum' => null, 'eligible' => false]);
});

it('draws the same records for the same seed, whatever order the ids come in', function () {
    $ids = range(1, 50);
    $a = HaitSampling::draw($ids, 5, 'SIM2026', 'AB');
    $b = HaitSampling::draw(array_reverse($ids), 5, 'SIM2026', 'AB');

    expect($a)->toBe($b)->toHaveCount(5)
        ->and(HaitSampling::draw($ids, 5, 'SIM2026', 'O'))->not->toBe($a)
        ->and(HaitSampling::draw([3, 1], 5, 'x'))->toBe([1, 3])
        ->and(HaitSampling::draw($ids, 0, 'x'))->toBe([]);
});

it('reads a population list with any of the known headers, skipping and counting the rows it cannot use', function () {
    $csv = "\xEF\xBB\xBFHN;AN;dch_date;PDX\n001;690001;2569-01-15;a09.9\n002;;15/01/2026;I10\n001;690001;2026-01-15;A099\n003;690003;bad;O80.0\n\n";
    $r = PopulationCsv::parse($csv, HaitScope::Ipd);

    expect($r['rows'])->toBe([
        ['hn' => '001', 'vn' => null, 'an' => '690001', 'visit_date' => '2026-01-15', 'pdx_code' => 'A099'],
        ['hn' => '003', 'vn' => null, 'an' => '690003', 'visit_date' => null, 'pdx_code' => 'O800'],
    ])
        ->and($r['skipped'])->toBe(1)
        ->and($r['errors'])->toBe(['บรรทัด 3: ไม่มี AN'])
        ->and($r['duplicates'])->toBe(1)
        ->and($r['bad_dates'])->toBe(1);
});

it('refuses a list without the columns the scope needs', function (string $csv, HaitScope $scope, string $message) {
    expect(fn () => PopulationCsv::parse($csv, $scope))->toThrow(DomainException::class, $message);
})->with([
    ["hn,vn\n1,2\n", HaitScope::Opd, 'หัวคอลัมน์ต้องมีอย่างน้อย hn และ pdx_code'],
    ["hn,pdx\n1,A09\n", HaitScope::Ipd, 'รอบผู้ป่วยใน (IPD) ต้องมีคอลัมน์ an'],
    ["hn,pdx\n1,A09\n", HaitScope::Opd, 'ต้องมีคอลัมน์ vn หรือ visit_date'],
    ["hn,vn,pdx\n,1,A09\n", HaitScope::Opd, 'ไม่พบแถวข้อมูลที่ใช้ได้'],
]);
