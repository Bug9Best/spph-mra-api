<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Identity\ManageUsers;
use App\Domain\Identity\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\UserRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class UserController extends Controller
{
    public function __construct(private ManageUsers $users) {}

    public function index(): AnonymousResourceCollection
    {
        return UserResource::collection($this->users->list());
    }

    public function store(UserRequest $request): JsonResponse
    {
        $v = $request->validated();

        return new UserResource($this->users->create($v['username'], $v['password'], $v['full_name'], Role::from($v['role'])))->response()->setStatusCode(201);
    }

    public function update(int $id, UserRequest $request): UserResource
    {
        $v = $request->validated();

        return new UserResource($this->users->update($id, $v['username'], $v['full_name'], Role::from($v['role']), (string) ($v['password'] ?? '')));
    }

    public function destroy(int $id, Request $request): Response
    {
        $this->users->delete($id, $request->user()->id);

        return response()->noContent();
    }
}
