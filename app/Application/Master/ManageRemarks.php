<?php

namespace App\Application\Master;

use App\Application\Shared\NotFoundException;
use App\Domain\Master\AuditTopic;
use App\Domain\Master\RemarkPage;
use App\Domain\Master\RemarkRepository;
use App\Domain\Master\RemarkScope;
use App\Domain\Master\StandardRemark;
use App\Domain\Shared\DomainException;

final class ManageRemarks
{
    public function __construct(private RemarkRepository $remarks) {}

    public function page(RemarkScope $scope, int $page, int $perPage): RemarkPage
    {
        return $this->remarks->page($scope, max(1, $page), $perPage);
    }

    /** @return list<AuditTopic> */
    public function topics(RemarkScope $scope): array
    {
        return $this->remarks->topics($scope);
    }

    public function save(RemarkScope $scope, ?int $id, int $topicId, string $text): StandardRemark
    {
        if (! $this->remarks->topicExists($scope, $topicId)) {
            throw new DomainException('กรุณาเลือกหัวข้อการตรวจ', 'topic_id');
        }
        if ($id !== null) {
            $this->remarks->find($scope, $id) ?? throw new NotFoundException;
        }

        return $this->remarks->save($scope, new StandardRemark($id, $topicId, trim($text)));
    }

    public function delete(RemarkScope $scope, int $id): void
    {
        $this->remarks->find($scope, $id) ?? throw new NotFoundException;
        $this->remarks->delete($scope, $id);
    }
}
