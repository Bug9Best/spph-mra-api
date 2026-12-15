<?php

namespace App\Domain\Hait\Report;

/**
 * Counts of audited ICD records added up (the legacy hait_rp_acc_*): records, codes, correct codes, principal-diagnosis
 * codes and how many of them are correct, records with every code correct, and the A-H letters.
 */
final class IcdTally
{
    public const LETTERS = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'];

    public int $heads = 0;

    public int $codes = 0;

    public int $correct = 0;

    public int $pdx = 0;

    public int $pdxCorrect = 0;

    public int $full = 0;

    /** @var array<string, int> */
    public array $letters;

    public function __construct()
    {
        $this->letters = array_fill_keys(self::LETTERS, 0);
    }

    /** @param array{n: int, y: int, np: int, yp: int, e: array<string, int>} $head one row of HaitQualityRepository::icdHeads */
    public function add(array $head): void
    {
        $this->heads++;
        $this->codes += $head['n'];
        $this->correct += $head['y'];
        $this->pdx += $head['np'];
        $this->pdxCorrect += $head['yp'];
        if ($head['n'] > 0 && $head['y'] === $head['n']) {
            $this->full++;
        }
        foreach ($head['e'] as $letter => $count) {
            $this->letters[$letter] = ($this->letters[$letter] ?? 0) + $count;
        }
    }

    /** Adds another tally's counts to this one. */
    public function merge(self $other): void
    {
        $this->heads += $other->heads;
        $this->codes += $other->codes;
        $this->correct += $other->correct;
        $this->pdx += $other->pdx;
        $this->pdxCorrect += $other->pdxCorrect;
        $this->full += $other->full;
        foreach ($other->letters as $letter => $count) {
            $this->letters[$letter] = ($this->letters[$letter] ?? 0) + $count;
        }
    }

    /**
     * Head rows grouped by a key, each group tallied.
     *
     * @param  list<array<string, mixed>>  $heads
     * @param  callable(array<string, mixed>): (int|string)  $key
     * @return array<int|string, self>
     */
    public static function group(array $heads, callable $key): array
    {
        $out = [];
        foreach ($heads as $h) {
            $out[$key($h)] ??= new self;
            $out[$key($h)]->add($h);
        }

        return $out;
    }

    /** % of correct principal-diagnosis codes. */
    public function pdxPercent(): ?float
    {
        return self::percent($this->pdxCorrect, $this->pdx);
    }

    /** % of correct codes. */
    public function allPercent(): ?float
    {
        return self::percent($this->correct, $this->codes);
    }

    /** % of records with every code correct. */
    public function casePercent(): ?float
    {
        return self::percent($this->full, $this->heads);
    }

    /** The most frequent letter and its count; [null, 0] when none (the first wins a tie, in A-H order). @return array{0: string|null, 1: int} */
    public function topLetter(): array
    {
        $top = [null, 0];
        foreach ($this->letters as $letter => $count) {
            if ($count > $top[1]) {
                $top = [$letter, $count];
            }
        }

        return $top;
    }

    /** @return array{heads: int, codes: int, correct: int, pdx: int, pdx_correct: int, full: int, pdx_pct: float|null, all_pct: float|null, case_pct: float|null} */
    public function toArray(): array
    {
        return [
            'heads' => $this->heads, 'codes' => $this->codes, 'correct' => $this->correct, 'pdx' => $this->pdx, 'pdx_correct' => $this->pdxCorrect,
            'full' => $this->full, 'pdx_pct' => $this->pdxPercent(), 'all_pct' => $this->allPercent(), 'case_pct' => $this->casePercent(),
        ];
    }

    public static function percent(int|float $part, int|float $whole): ?float
    {
        return $whole > 0 ? round($part / $whole * 100, 2) : null;
    }
}
