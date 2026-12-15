<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Master\ManageDepartments;
use App\Http\Controllers\Controller;
use App\Http\Requests\DepartmentRequest;
use App\Http\Resources\DepartmentResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class DepartmentController extends Controller
{
    public function __construct(private ManageDepartments $departments) {}

    public function index(): AnonymousResourceCollection
    {
        return DepartmentResource::collection($this->departments->list());
    }

    public function store(DepartmentRequest $request): JsonResponse
    {
        return new DepartmentResource($this->departments->save(null, $request->validated('code'), $request->validated('name')))->response()->setStatusCode(201);
    }

    public function update(int $id, DepartmentRequest $request): DepartmentResource
    {
        return new DepartmentResource($this->departments->save($id, $request->validated('code'), $request->validated('name')));
    }

    public function destroy(int $id): Response
    {
        $this->departments->delete($id);

        return response()->noContent();
    }
}
