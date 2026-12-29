<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\StoreUserPermission;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\StoreProvisioner;
use App\Support\ApiException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;

class AuthController extends Controller
{
    public function register(Request $request, StoreProvisioner $provisioner)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:32'],
            'password' => ['required', PasswordRule::min(8)],
            'store_name' => ['required', 'string', 'max:255'],
            'store_code' => ['required', 'string', 'max:32', 'unique:stores,code'],
            'store_phone' => ['nullable', 'string', 'max:32'],
            'store_address' => ['nullable', 'string', 'max:255'],
        ]);

        [$user, $store] = $provisioner->registerOwner($data);
        $token = $user->createToken('api')->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => $user->fresh(),
            'store' => $store,
        ], 201);
    }

    public function login(Request $request, AuditLogger $audit)
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::query()->where('email', $data['email'])->first();
        if (! $user || ! Hash::check($data['password'], $user->password) || ! $user->is_active) {
            throw new ApiException('Invalid credentials.', 'invalid_credentials', 401);
        }

        $user->last_login_at = now();
        $user->save();
        $audit->record('auth.login', $user);

        return response()->json([
            'token' => $user->createToken('api')->plainTextToken,
            'user' => $user,
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Logged out.']);
    }

    public function me(Request $request)
    {
        $user = $request->user();
        $memberships = StoreUserPermission::query()
            ->withoutGlobalScopes()
            ->with(['store', 'role'])
            ->where('user_id', $user->id)
            ->get();

        return response()->json([
            'user' => $user,
            'current_store_id' => $user->current_store_id,
            'memberships' => $memberships,
        ]);
    }

    public function forgotPassword(Request $request)
    {
        $request->validate(['email' => ['required', 'email']]);
        $status = Password::sendResetLink($request->only('email'));

        return response()->json(['message' => __($status)]);
    }

    public function resetPassword(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'token' => ['required', 'string'],
            'password' => ['required', PasswordRule::min(8)],
        ]);

        $status = Password::reset($data, function (User $user, string $password) {
            $user->password = $password;
            $user->save();
            $user->tokens()->delete();
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw new ApiException(__($status), 'password_reset_failed');
        }

        return response()->json(['message' => 'Password reset.']);
    }
}
