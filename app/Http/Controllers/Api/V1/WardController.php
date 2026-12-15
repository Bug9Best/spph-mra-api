<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Master\ManageWards;
use App\Http\Controllers\Controller;
use App\Http\Requests\WardRequest;
use App\Http\Resources\WardResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class WardController extends Controller
{
    public function __construct(private ManageWards $wards) {}

    public function index(): AnonymousResourceCollection
    {
        return WardResource::collection($this->wards->list());
    }

    public function store(WardRequest $request): JsonResponse
    {
        return new WardResource($this->wards->save(null, $request->validated('name'), $request->validated('department_id')))->response()->setStatusCode(201);
    }

    public function update(int $id, WardRequest $request): WardResource
    {
        return new WardResource($this->wards->save($id, $request->validated('name'), $request->validated('department_id')));
    }

    public function destroy(int $id): Response
    {
        $this->wards->delete($id);

        return response()->noContent();
    }
}
