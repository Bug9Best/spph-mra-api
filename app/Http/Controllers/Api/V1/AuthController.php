<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Identity\AuthException;
use App\Application\Identity\ChangePassword;
use App\Application\Identity\LoginInput;
use App\Application\Identity\LoginUser;
use App\Domain\Identity\UserRepository;
use App\Http\Controllers\Controller;
use App\Http\Requests\ChangePasswordRequest;
use App\Http\Requests\LoginRequest;
use App\Http\Resources\UserResource;
use App\Infrastructure\Persistence\Models\UserModel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function login(LoginRequest $request, LoginUser $loginUser): JsonResponse|UserResource
    {
        try {
            $user = $loginUser->execute(new LoginInput(
                trim($request->string('username')->toString()),
                $request->string('password')->toString(),
                (string) $request->ip(),
            ));
        } catch (AuthException $e) {
            return $e->reason === 'locked'
                ? response()->json(['message' => $e->getMessage()], 423)
                : response()->json(['message' => $e->getMessage(), 'errors' => ['username' => [$e->getMessage()]]], 422);
        }

        Auth::guard('web')->login(UserModel::findOrFail($user->id));
        $request->session()->regenerate();

        return new UserResource($user);
    }

    public function logout(Request $request): Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }

    public function me(Request $request, UserRepository $users): UserResource
    {
        return new UserResource($users->findById($request->user()->id));
    }

    public function changePassword(ChangePasswordRequest $request, ChangePassword $changePassword): Response|JsonResponse
    {
        try {
            $changePassword->execute(
                $request->user()->id,
                $request->string('current_password')->toString(),
                $request->string('password')->toString(),
            );
        } catch (AuthException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'errors' => ['current_password' => [$e->getMessage()]],
            ], 422);
        }

        // Sanctum's AuthenticateSession signs out sessions holding a stale password hash; refresh this one's.
        Auth::guard('web')->setUser(UserModel::findOrFail($request->user()->id));

        return response()->noContent();
    }
}
