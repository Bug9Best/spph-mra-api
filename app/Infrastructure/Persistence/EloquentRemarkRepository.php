<?php

namespace App\Infrastructure\Persistence;

use App\Domain\Master\AuditTopic;
use App\Domain\Master\RemarkPage;
use App\Domain\Master\RemarkRepository;
use App\Domain\Master\RemarkScope;
use App\Domain\Master\StandardRemark;
use App\Infrastructure\Persistence\Models\IpdRemarkModel;
use App\Infrastructure\Persistence\Models\IpdTopicModel;
use App\Infrastructure\Persistence\Models\OpdRemarkModel;
use App\Infrastructure\Persistence\Models\OpdTopicModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class EloquentRemarkRepository implements RemarkRepository
{
    public function page(RemarkScope $scope, int $page, int $perPage): RemarkPage
    {
        $remarkModel = $this->remarkModel($scope);
        $rows = $this->query($scope)->orderBy('r.topic_id')->orderBy('r.id')
            ->offset(($page - 1) * $perPage)->limit($perPage)->get();

        return new RemarkPage($rows->map(fn (Model $m) => $this->toEntity($m))->all(), $remarkModel::count());
    }

    public function find(RemarkScope $scope, int $id): ?StandardRemark
    {
        return ($m = $this->query($scope)->where('r.id', $id)->first()) ? $this->toEntity($m) : null;
    }

    public function save(RemarkScope $scope, StandardRemark $remark): StandardRemark
    {
        $class = $this->remarkModel($scope);
        $m = $remark->id !== null ? $class::findOrFail($remark->id) : new $class;
        $m->fill(['topic_id' => $remark->topicId, 'remark_text' => $remark->text])->save();

        return $this->find($scope, $m->id);
    }

    public function delete(RemarkScope $scope, int $id): void
    {
        $this->remarkModel($scope)::whereKey($id)->delete();
    }

    public function topics(RemarkScope $scope): array
    {
        return $this->topicModel($scope)::orderBy('topic_id')->get()
            ->map(fn (Model $t) => new AuditTopic($t->topic_id, $t->topic_name))->all();
    }

    public function topicExists(RemarkScope $scope, int $topicId): bool
    {
        return $this->topicModel($scope)::whereKey($topicId)->exists();
    }

    public function textsByTopic(RemarkScope $scope): array
    {
        $texts = [];
        foreach ($this->remarkModel($scope)::orderBy('topic_id')->orderBy('display_order')->orderBy('id')->get() as $r) {
            $texts[(int) $r->topic_id][] = $r->remark_text;
        }

        return $texts;
    }

    private function query(RemarkScope $scope): Builder
    {
        $remarks = (new ($this->remarkModel($scope)))->getTable();
        $topics = (new ($this->topicModel($scope)))->getTable();

        return $this->remarkModel($scope)::from("$remarks as r")
            ->leftJoin("$topics as t", 't.topic_id', '=', 'r.topic_id')
            ->select('r.id', 'r.topic_id', 'r.remark_text', 't.topic_name');
    }

    /** @return class-string<Model> */
    private function remarkModel(RemarkScope $scope): string
    {
        return $scope === RemarkScope::Ipd ? IpdRemarkModel::class : OpdRemarkModel::class;
    }

    /** @return class-string<Model> */
    private function topicModel(RemarkScope $scope): string
    {
        return $scope === RemarkScope::Ipd ? IpdTopicModel::class : OpdTopicModel::class;
    }

    private function toEntity(Model $m): StandardRemark
    {
        return new StandardRemark($m->id, $m->topic_id, $m->remark_text, $m->topic_name);
    }
}
