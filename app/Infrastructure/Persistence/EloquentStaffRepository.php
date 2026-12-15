<?php

namespace App\Infrastructure\Persistence;

use App\Domain\Master\StaffGroup;
use App\Domain\Master\StaffMember;
use App\Domain\Master\StaffRepository;
use App\Infrastructure\Persistence\Models\CoderModel;
use App\Infrastructure\Persistence\Models\DoctorModel;
use App\Infrastructure\Persistence\Models\NurseModel;
use Illuminate\Database\Eloquent\Model;

final class EloquentStaffRepository implements StaffRepository
{
    public function all(StaffGroup $group): array
    {
        return $this->model($group)::orderBy('name')->get()->map(fn (Model $m) => $this->toEntity($m))->all();
    }

    public function active(StaffGroup $group): array
    {
        return $this->model($group)::where('is_active', true)->orderBy('name')->get()->map(fn (Model $m) => $this->toEntity($m))->all();
    }

    public function find(StaffGroup $group, int $id): ?StaffMember
    {
        return ($m = $this->model($group)::find($id)) ? $this->toEntity($m) : null;
    }

    public function save(StaffGroup $group, StaffMember $member): StaffMember
    {
        $class = $this->model($group);
        if ($member->id !== null) {
            $m = $class::findOrFail($member->id);
        } else {
            // A new member takes the next id after all three lists, so no two lists ever share one.
            $m = new $class;
            $m->id = $this->nextSharedId();
        }
        $m->fill(['name' => $member->name])->save();

        return $this->toEntity($m);
    }

    public function delete(StaffGroup $group, int $id): void
    {
        $this->model($group)::whereKey($id)->delete();
    }

    public function listsHolding(int $id): int
    {
        return count(array_filter(StaffGroup::cases(), fn (StaffGroup $g) => $this->model($g)::whereKey($id)->exists()));
    }

    private function nextSharedId(): int
    {
        return 1 + max(array_map(fn (StaffGroup $g) => (int) $this->model($g)::max('id'), StaffGroup::cases()));
    }

    /** @return class-string<Model> */
    private function model(StaffGroup $group): string
    {
        return match ($group) {
            StaffGroup::Doctors => DoctorModel::class,
            StaffGroup::Nurses => NurseModel::class,
            StaffGroup::Coders => CoderModel::class,
        };
    }

    private function toEntity(Model $m): StaffMember
    {
        return new StaffMember($m->id, $m->name);
    }
}
