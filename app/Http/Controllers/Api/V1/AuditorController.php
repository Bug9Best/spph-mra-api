<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Master\ManageAuditors;
use App\Http\Controllers\Controller;
use App\Http\Requests\AuditorRequest;
use App\Http\Resources\AuditorResource;
use App\Http\Resources\ProfessionResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class AuditorController extends Controller
{
    public function __construct(private ManageAuditors $auditors) {}

    public function index(): AnonymousResourceCollection
    {
        return AuditorResource::collection($this->auditors->list());
    }

    public function professions(): AnonymousResourceCollection
    {
        return ProfessionResource::collection($this->auditors->professions());
    }

    public function store(AuditorRequest $request): JsonResponse
    {
        $v = $request->validated();

        return new AuditorResource($this->auditors->save(null, $v['name'], $v['profession_id'], $v['active'] ?? true))->response()->setStatusCode(201);
    }

    public function update(int $id, AuditorRequest $request): AuditorResource
    {
        $v = $request->validated();

        return new AuditorResource($this->auditors->save($id, $v['name'], $v['profession_id'], $v['active'] ?? true));
    }

    public function setActive(int $id, Request $request): AuditorResource
    {
        $active = $request->validate(['active' => ['required', 'boolean']])['active'];

        return new AuditorResource($this->auditors->setActive($id, (bool) $active));
    }

    public function destroy(int $id): Response
    {
        $this->auditors->delete($id);

        return response()->noContent();
    }
}
