<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\ForgotPasswordRequest;
use App\Http\Requests\Api\V1\Auth\LoginRequest;
use App\Http\Requests\Api\V1\Auth\RegisterRequest;
use App\Http\Requests\Api\V1\Auth\ResetPasswordRequest;
use App\Http\Resources\Api\V1\AuthSessionResource;
use App\Http\Resources\Api\V1\MembershipResource;
use App\Http\Resources\Api\V1\MessageResource;
use App\Http\Resources\Api\V1\ProfileResource;
use App\Http\Resources\Api\V1\StoreResource;
use App\Http\Resources\Api\V1\TokenResource;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\StoreUserPermission;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\StoreProvisioner;
use App\Support\ApiException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;

class AuthController extends Controller
{
    public function register(RegisterRequest $request, StoreProvisioner $provisioner)
    {
        [$user, $store] = $provisioner->registerOwner($request->validated());
        $token = $user->createToken('api')->plainTextToken;

        return (new AuthSessionResource([
            'token' => $token,
            'user' => (new UserResource($user->fresh()))->resolve(),
            'store' => (new StoreResource($store))->resolve(),
        ]))->response()->setStatusCode(201);
    }

    public function login(LoginRequest $request, AuditLogger $audit)
    {
        $data = $request->validated();
        $user = User::query()->where('email', $data['email'])->first();
        if (! $user || ! Hash::check($data['password'], $user->password) || ! $user->is_active) {
            throw new ApiException('Invalid credentials.', 'invalid_credentials', 401);
        }

        $user->last_login_at = now();
        $user->save();
        $audit->record('auth.login', $user);

        return new AuthSessionResource([
            'token' => $user->createToken('api')->plainTextToken,
            'user' => (new UserResource($user))->resolve(),
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return new MessageResource(['message' => 'Logged out.']);
    }

    public function tokens(Request $request)
    {
        return TokenResource::collection($request->user()->tokens()->orderByDesc('id')->get());
    }

    public function revokeToken(Request $request, int $token)
    {
        $row = $request->user()->tokens()->whereKey($token)->firstOrFail();
        $row->delete();

        return new MessageResource(['message' => 'Token revoked.']);
    }

    public function me(Request $request)
    {
        $user = $request->user();
        $memberships = StoreUserPermission::query()
            ->withoutGlobalScopes()
            ->with(['store', 'role'])
            ->where('user_id', $user->id)
            ->get();

        return new ProfileResource([
            'user' => (new UserResource($user))->resolve(),
            'current_store_id' => $user->current_store_id,
            'memberships' => MembershipResource::collection($memberships)->resolve(),
        ]);
    }

    public function forgotPassword(ForgotPasswordRequest $request)
    {
        $status = Password::sendResetLink($request->validated());

        return new MessageResource(['message' => __($status)]);
    }

    public function resetPassword(ResetPasswordRequest $request)
    {
        $data = $request->validated();
        $status = Password::reset($data, function (User $user, string $password) {
            $user->password = $password;
            $user->save();
            $user->tokens()->delete();
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw new ApiException(__($status), 'password_reset_failed');
        }

        return new MessageResource(['message' => 'Password reset.']);
    }
}
