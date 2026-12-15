<?php

namespace App\Application\Master;

use App\Application\Shared\NotFoundException;
use App\Domain\Master\Auditor;
use App\Domain\Master\AuditorRepository;
use App\Domain\Master\Profession;
use App\Domain\Shared\DomainException;

final class ManageAuditors
{
    public function __construct(private AuditorRepository $auditors) {}

    /** @return list<Auditor> */
    public function list(): array
    {
        return $this->auditors->all();
    }

    /** @return list<Profession> */
    public function professions(): array
    {
        return $this->auditors->professions();
    }

    public function save(?int $id, string $name, int $professionId, bool $active): Auditor
    {
        if (! $this->auditors->professionExists($professionId)) {
            throw new DomainException('กรุณาเลือกสหวิชาชีพ', 'profession_id');
        }
        if ($id !== null) {
            $this->auditors->find($id) ?? throw new NotFoundException;
        }

        return $this->auditors->save(new Auditor($id, trim($name), $professionId, $active));
    }

    public function setActive(int $id, bool $active): Auditor
    {
        $auditor = $this->auditors->find($id) ?? throw new NotFoundException;
        $auditor->active = $active;

        return $this->auditors->save($auditor);
    }

    /** Past Psych audits name their auditor, so a hard delete is only for mistakes; otherwise switch it off. */
    public function delete(int $id): void
    {
        $this->auditors->find($id) ?? throw new NotFoundException;
        $this->auditors->delete($id);
    }
}
