<?php

namespace App\Domain\Hait\Action;

use App\Domain\Hait\HaitScope;

interface HaitActionRepository
{
    /** The plans of a scope and round (null: any). @return list<HaitAction> */
    public function list(?HaitScope $scope, ?int $roundId): array;

    public function find(int $id): ?HaitAction;

    /** A plan saved as done or verified is closed now. */
    public function create(HaitAction $action, int $userId, string $now): int;

    /** Saves the plan; the closing time is kept when it is already set and the plan stays closed, cleared when it reopens. */
    public function update(HaitAction $action, int $userId, string $now): void;

    public function delete(int $id): bool;

    /** @return list<HaitActionTemplate> */
    public function templates(): array;

    /** Every round, newest first. @return array<int, array{name: string, scope: string}> */
    public function rounds(): array;
}
