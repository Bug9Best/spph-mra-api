<?php

namespace App\Infrastructure\Persistence;

use App\Domain\Master\Auditor;
use App\Domain\Master\AuditorRepository;
use App\Domain\Master\Profession;
use App\Infrastructure\Persistence\Models\AuditorModel;
use App\Infrastructure\Persistence\Models\ProfessionModel;
use Illuminate\Database\Eloquent\Builder;

final class EloquentAuditorRepository implements AuditorRepository
{
    public function all(): array
    {
        return $this->query()->orderBy('p.name_th')->orderBy('a.name')->get()
            ->map(fn (AuditorModel $m) => $this->toEntity($m))->all();
    }

    public function find(int $id): ?Auditor
    {
        return ($m = $this->query()->where('a.id', $id)->first()) ? $this->toEntity($m) : null;
    }

    public function save(Auditor $auditor): Auditor
    {
        $m = $auditor->id !== null ? AuditorModel::findOrFail($auditor->id) : new AuditorModel;
        $m->fill([
            'name' => $auditor->name,
            'profession_id' => $auditor->professionId,
            'is_active' => $auditor->active,
        ])->save();

        return $this->find($m->id);
    }

    public function delete(int $id): void
    {
        AuditorModel::whereKey($id)->delete();
    }

    public function professions(): array
    {
        return ProfessionModel::where('is_active', true)->orderBy('name_th')->get()
            ->map(fn (ProfessionModel $p) => new Profession($p->id, $p->code, $p->name_th))->all();
    }

    public function professionExists(int $id): bool
    {
        return ProfessionModel::whereKey($id)->exists();
    }

    /** @return Builder<AuditorModel> */
    private function query(): Builder
    {
        return AuditorModel::from('master_auditors as a')
            ->join('master_professions as p', 'p.id', '=', 'a.profession_id')
            ->select('a.id', 'a.name', 'a.profession_id', 'a.is_active', 'p.code as profession_code', 'p.name_th as profession_name');
    }

    private function toEntity(AuditorModel $m): Auditor
    {
        return new Auditor(
            id: $m->id,
            name: $m->name,
            professionId: $m->profession_id,
            active: (bool) $m->is_active,
            profession: new Profession($m->profession_id, $m->profession_code, $m->profession_name),
        );
    }
}
