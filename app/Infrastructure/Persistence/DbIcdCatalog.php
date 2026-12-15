<?php

namespace App\Infrastructure\Persistence;

use App\Domain\Hait\IcdCatalog;
use App\Domain\Hait\IcdCode;
use Illuminate\Support\Facades\DB;

final class DbIcdCatalog implements IcdCatalog
{
    public function diagnosis(string $code): ?string
    {
        $title = DB::table('icd10')->where('Code', $code)->value('Description');

        return $title === null ? null : (string) $title;
    }

    public function diagnosesUnder(string $prefix, int $limit): array
    {
        return DB::table('icd10')->where('Code', 'like', $this->escape($prefix).'%')->where('Code', '<>', $prefix)
            ->orderBy('Code')->limit($limit)->pluck('Code')->map(fn ($c) => (string) $c)->all();
    }

    public function procedure(string $code): ?string
    {
        $title = DB::table('icd9')->where('Code', $code)->value('Description');

        return $title === null ? null : (string) $title;
    }

    public function search(string $query, bool $procedures, int $limit): array
    {
        $codePrefix = $this->escape(IcdCode::normalize($query)).'%';

        return DB::table($procedures ? 'icd9' : 'icd10')
            ->where(fn ($q) => $q->where('Code', 'like', $codePrefix)->orWhere('Description', 'like', '%'.$this->escape($query).'%'))
            ->orderByRaw('CASE WHEN Code LIKE ? THEN 0 ELSE 1 END', [$codePrefix])
            ->orderBy('Code')
            ->limit($limit)
            ->get(['Code', 'Description'])
            ->map(fn (object $r) => ['code' => (string) $r->Code, 'description' => (string) $r->Description])
            ->all();
    }

    private function escape(string $text): string
    {
        return addcslashes($text, '\\%_');
    }
}
