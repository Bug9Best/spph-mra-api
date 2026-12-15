<?php

namespace App\Infrastructure\Persistence;

use App\Domain\Master\Ward;
use App\Domain\Master\WardRepository;
use App\Infrastructure\Persistence\Models\WardModel;
use Illuminate\Database\Eloquent\Builder;

final class EloquentWardRepository implements WardRepository
{
    public function all(): array
    {
        return $this->query()->orderBy('d.name')->orderBy('w.name')->get()
            ->map(fn (WardModel $m) => $this->toEntity($m))->all();
    }

    public function find(int $id): ?Ward
    {
        return ($m = $this->query()->where('w.id', $id)->first()) ? $this->toEntity($m) : null;
    }

    public function save(Ward $ward): Ward
    {
        $m = $ward->id !== null ? WardModel::findOrFail($ward->id) : new WardModel;
        $m->fill(['name' => $ward->name, 'dept_id' => $ward->departmentId])->save();

        return $this->find($m->id);
    }

    public function delete(int $id): void
    {
        WardModel::whereKey($id)->delete();
    }

    /** @return Builder<WardModel> */
    private function query(): Builder
    {
        return WardModel::from('master_wards as w')
            ->leftJoin('master_departments as d', 'd.id', '=', 'w.dept_id')
            ->select('w.id', 'w.name', 'w.dept_id', 'd.name as dept_name');
    }

    private function toEntity(WardModel $m): Ward
    {
        return new Ward($m->id, $m->name, $m->dept_id, $m->dept_name);
    }
}
