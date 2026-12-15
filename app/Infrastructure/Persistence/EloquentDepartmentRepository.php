<?php

namespace App\Infrastructure\Persistence;

use App\Domain\Master\Department;
use App\Domain\Master\DepartmentRepository;
use App\Infrastructure\Persistence\Models\DepartmentModel;

final class EloquentDepartmentRepository implements DepartmentRepository
{
    public function all(): array
    {
        return DepartmentModel::orderBy('code')->get()->map(fn (DepartmentModel $m) => $this->toEntity($m))->all();
    }

    public function find(int $id): ?Department
    {
        return ($m = DepartmentModel::find($id)) ? $this->toEntity($m) : null;
    }

    public function save(Department $department): Department
    {
        $m = $department->id !== null ? DepartmentModel::findOrFail($department->id) : new DepartmentModel;
        $m->fill(['code' => $department->code, 'name' => $department->name])->save();

        return $this->toEntity($m);
    }

    public function delete(int $id): void
    {
        DepartmentModel::whereKey($id)->delete();
    }

    public function codeTaken(string $code, ?int $exceptId = null): bool
    {
        return DepartmentModel::where('code', $code)
            ->when($exceptId !== null, fn ($q) => $q->whereKeyNot($exceptId))
            ->exists();
    }

    private function toEntity(DepartmentModel $m): Department
    {
        return new Department($m->id, $m->code, $m->name);
    }
}
