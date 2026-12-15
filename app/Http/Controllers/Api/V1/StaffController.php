<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Master\ManageStaff;
use App\Domain\Master\StaffGroup;
use App\Http\Controllers\Controller;
use App\Http\Requests\StaffMemberRequest;
use App\Http\Resources\StaffMemberResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class StaffController extends Controller
{
    public function __construct(private ManageStaff $staff) {}

    public function index(StaffGroup $group): AnonymousResourceCollection
    {
        return StaffMemberResource::collection($this->staff->list($group));
    }

    public function store(StaffGroup $group, StaffMemberRequest $request): JsonResponse
    {
        return new StaffMemberResource($this->staff->save($group, null, $request->validated('name')))->response()->setStatusCode(201);
    }

    public function update(StaffGroup $group, int $id, StaffMemberRequest $request): StaffMemberResource
    {
        return new StaffMemberResource($this->staff->save($group, $id, $request->validated('name')));
    }

    public function destroy(StaffGroup $group, int $id): Response
    {
        $this->staff->delete($group, $id);

        return response()->noContent();
    }
}
