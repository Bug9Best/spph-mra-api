<?php

namespace App\Application\Hait;

use App\Application\Shared\NotFoundException;
use App\Domain\Hait\Action\HaitAction;
use App\Domain\Hait\Action\HaitActionRepository;
use App\Domain\Hait\Action\HaitActionStatus;
use App\Domain\Hait\Action\HaitActionTemplate;
use App\Domain\Hait\HaitScope;
use App\Domain\Shared\Clock;

/** The corrective-action tracker (legacy hait_actions.php): counts, the filtered list and the form's choices. */
final class BrowseHaitActions
{
    public const MODULE = 'HAIT_ACTION';

    /** The legacy page shows at most this many plans. */
    private const LIMIT = 300;

    public function __construct(
        private HaitActionRepository $actions,
        private Clock $clock,
    ) {}

    /**
     * Late plans first, then by status, then by due date (none last), newest first. The counts follow the scope and round
     * but not the status or late filter.
     *
     * @return array{actions: list<array{action: HaitAction, days_late: ?int}>, counts: array<string, int>, overdue: int}
     */
    public function list(?HaitScope $scope, ?int $roundId, ?HaitActionStatus $status, bool $overdueOnly): array
    {
        $today = $this->clock->now()->format('Y-m-d');
        $all = array_map(fn (HaitAction $a) => ['action' => $a, 'days_late' => $a->daysLate($today)], $this->actions->list($scope, $roundId));
        $counts = array_fill_keys(array_map(fn (HaitActionStatus $s) => $s->value, HaitActionStatus::cases()), 0);
        $overdue = 0;
        foreach ($all as $row) {
            $counts[$row['action']->status->value]++;
            $overdue += $row['days_late'] !== null ? 1 : 0;
        }
        $rows = array_values(array_filter($all, fn (array $r) => ($status === null || $r['action']->status === $status)
            && (! $overdueOnly || $r['days_late'] !== null)));
        usort($rows, fn (array $x, array $y) => [$y['days_late'] !== null, $x['action']->status->rank(), $x['action']->dueDate === null, $x['action']->dueDate, $y['action']->id]
            <=> [$x['days_late'] !== null, $y['action']->status->rank(), $y['action']->dueDate === null, $y['action']->dueDate, $x['action']->id]);

        return ['actions' => array_slice($rows, 0, self::LIMIT), 'counts' => $counts, 'overdue' => $overdue];
    }

    public function find(int $id): HaitAction
    {
        return $this->actions->find($id) ?? throw new NotFoundException('ไม่พบแผนแก้ไขที่ต้องการ');
    }

    /** @return array{rounds: array<int, array{name: string, scope: string}>, templates: list<HaitActionTemplate>} */
    public function options(): array
    {
        return ['rounds' => $this->actions->rounds(), 'templates' => $this->actions->templates()];
    }
}
