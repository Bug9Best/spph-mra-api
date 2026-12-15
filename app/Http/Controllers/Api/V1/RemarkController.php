<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Master\ManageRemarks;
use App\Domain\Master\RemarkScope;
use App\Http\Controllers\Controller;
use App\Http\Requests\RemarkRequest;
use App\Http\Resources\AuditTopicResource;
use App\Http\Resources\RemarkResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class RemarkController extends Controller
{
    public const PAGE_SIZES = [10, 25, 50, 100];

    public function __construct(private ManageRemarks $remarks) {}

    public function index(RemarkScope $scope, Request $request): JsonResponse
    {
        $perPage = in_array($request->integer('per_page'), self::PAGE_SIZES, true) ? $request->integer('per_page') : 25;
        $page = max(1, $request->integer('page', 1));
        $result = $this->remarks->page($scope, $page, $perPage);

        return response()->json([
            'data' => RemarkResource::collection($result->items)->resolve($request),
            'meta' => ['total' => $result->total, 'page' => $page, 'per_page' => $perPage],
        ]);
    }

    public function topics(RemarkScope $scope): AnonymousResourceCollection
    {
        return AuditTopicResource::collection($this->remarks->topics($scope));
    }

    public function store(RemarkScope $scope, RemarkRequest $request): JsonResponse
    {
        return new RemarkResource($this->remarks->save($scope, null, $request->validated('topic_id'), $request->validated('text')))->response()->setStatusCode(201);
    }

    public function update(RemarkScope $scope, int $id, RemarkRequest $request): RemarkResource
    {
        return new RemarkResource($this->remarks->save($scope, $id, $request->validated('topic_id'), $request->validated('text')));
    }

    public function destroy(RemarkScope $scope, int $id): Response
    {
        $this->remarks->delete($scope, $id);

        return response()->noContent();
    }
}
