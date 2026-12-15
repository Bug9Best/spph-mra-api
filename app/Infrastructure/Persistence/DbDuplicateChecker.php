<?php

namespace App\Infrastructure\Persistence;

use App\Domain\Mra\DuplicateChecker;
use App\Domain\Mra\DuplicateReport;
use App\Domain\Mra\DuplicateSystem;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The legacy includes/dup_lib.php checks, on the same tables. */
final class DbDuplicateChecker implements DuplicateChecker
{
    public function check(DuplicateSystem $system, string $hn, string $key, string $name, int $excludeId): DuplicateReport
    {
        $report = new DuplicateReport;
        [$table, $keyColumn] = $this->source($system);
        if (! Schema::hasTable($table)) {
            return $report;
        }
        $hn = $this->norm($hn);
        $key = $this->norm($key);
        $name = $this->norm($name);

        if ($key !== '') {
            $report->encounters = $this->query($system)->where($keyColumn, $key)->where('session_id', '<>', $excludeId)->count();
        }
        if ($hn !== '') {
            $report->repeatHn = $this->query($system)->where('hn', $hn)->where('session_id', '<>', $excludeId)->count();
            if ($name !== '') {
                $report->otherNames = $this->otherNames($hn, $name);
            }
        }

        return $report;
    }

    public function records(): array
    {
        $out = [];
        foreach (DuplicateSystem::cases() as $system) {
            [$table, $keyColumn] = $this->source($system);
            if (! Schema::hasTable($table)) {
                continue;
            }
            $withUid = Schema::hasColumn($table, 'session_uid');
            $columns = ['session_id', 'hn', $keyColumn.' as k', 'pt_name', ...($withUid ? ['session_uid'] : [])];
            foreach ($this->query($system)->orderBy('session_id')->get($columns) as $r) {
                $out[] = [
                    'system' => $system, 'id' => (int) $r->session_id, 'uid' => $withUid && $r->session_uid !== null ? (int) $r->session_uid : null,
                    'hn' => $this->norm((string) $r->hn), 'key' => $this->norm((string) $r->k), 'name' => $this->norm((string) $r->pt_name),
                ];
            }
        }

        return $out;
    }

    /** @return list<string> up to 5 other names the HN was saved under, in any system */
    private function otherNames(string $hn, string $name): array
    {
        $names = [];
        foreach (DuplicateSystem::cases() as $system) {
            if (! Schema::hasTable($this->source($system)[0])) {
                continue;
            }
            foreach ($this->query($system)->where('hn', $hn)->distinct()->limit(10)->pluck('pt_name') as $other) {
                $other = $this->norm((string) $other);
                if ($other !== '' && mb_strtolower($other) !== mb_strtolower($name)) {
                    $names[$other] = true;
                }
            }
        }

        return array_slice(array_keys($names), 0, 5);
    }

    private function query(DuplicateSystem $system): Builder
    {
        [$table, , $scope] = $this->source($system);

        return DB::table($table)->when($scope !== null, fn (Builder $q) => $q->where('scope', $scope));
    }

    /** @return array{0: string, 1: string, 2: ?string} table, AN/VN column, HAIT ICD scope */
    private function source(DuplicateSystem $system): array
    {
        return match ($system) {
            DuplicateSystem::MraIpd => ['audit_ipd_head', 'an', null],
            DuplicateSystem::MraOpd => ['audit_opd_head', 'vn', null],
            DuplicateSystem::PsychIpd => ['audit_psych_head', 'an', null],
            DuplicateSystem::PsychOpd => ['audit_psych_opd_head', 'vn', null],
            DuplicateSystem::HaitIpd => ['audit_hait_ipd_head', 'an', null],
            DuplicateSystem::HaitOpd => ['audit_hait_opd_head', 'vn', null],
            DuplicateSystem::HaitIcdOpd => ['audit_hait_icd_head', 'vn', 'OPD'],
            DuplicateSystem::HaitIcdIpd => ['audit_hait_icd_head', 'an', 'IPD'],
        };
    }

    private function norm(string $s): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $s));
    }
}
