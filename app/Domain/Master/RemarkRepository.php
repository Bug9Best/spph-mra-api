<?php

namespace App\Domain\Master;

interface RemarkRepository
{
    /** Sorted by topic, then by id; $page counts from 1. */
    public function page(RemarkScope $scope, int $page, int $perPage): RemarkPage;

    public function find(RemarkScope $scope, int $id): ?StandardRemark;

    public function save(RemarkScope $scope, StandardRemark $remark): StandardRemark;

    public function delete(RemarkScope $scope, int $id): void;

    /** @return list<AuditTopic> */
    public function topics(RemarkScope $scope): array;

    public function topicExists(RemarkScope $scope, int $topicId): bool;

    /** The remark texts per topic id, in display order, for the audit forms. @return array<int, list<string>> */
    public function textsByTopic(RemarkScope $scope): array;
}
