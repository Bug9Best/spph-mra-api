<?php

namespace App\Domain\Hait\Rules;

/** One visit of a batch as the rules see it: sex (1 male, 2 female, null unknown), clinic, diagnosis rows and procedure codes. */
final class RuleVisit
{
    /** @var list<int>|null */
    private ?array $pdx = null;

    /**
     * @param  list<array{code: string, type: ?string, seq: ?int}>  $dx
     * @param  list<string>  $proc
     */
    public function __construct(
        public int $id,
        public ?int $sex,
        public ?string $dept,
        public array $dx,
        public array $proc = [],
    ) {}

    /**
     * The principal-diagnosis rows: those with type 1; when there is none, the one row with the lowest seq (no seq sorts last,
     * the first row wins a tie).
     *
     * @return list<int>
     */
    public function pdxIndexes(): array
    {
        if ($this->pdx !== null) {
            return $this->pdx;
        }
        $idx = [];
        foreach ($this->dx as $i => $r) {
            if ($r['type'] === '1') {
                $idx[] = $i;
            }
        }
        if ($idx === []) {
            $best = null;
            $bestSeq = PHP_INT_MAX;
            foreach ($this->dx as $i => $r) {
                $s = $r['seq'] === null ? PHP_INT_MAX - 1 : $r['seq'];
                if ($best === null || $s < $bestSeq) {
                    $best = $i;
                    $bestSeq = $s;
                }
            }
            $idx = $best === null ? [] : [$best];
        }

        return $this->pdx = $idx;
    }
}
