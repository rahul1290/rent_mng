<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'login' => 'required_without_all:email,mobile|string',
            'email' => 'nullable|email',
            'mobile' => 'nullable|string',
            'password' => 'required|string',
            'device_name' => 'nullable|string|max:100',
        ]);

        $identifier = $validated['login'] ?? ($validated['email'] ?? ($validated['mobile'] ?? null));

        $user = User::where('email', $identifier)
            ->orWhere('mobile', $identifier)
            ->first();

        if (!$user || !Hash::check($validated['password'], $user->password)) {
            throw ValidationException::withMessages([
                'login' => ['The provided credentials are incorrect.'],
            ]);
        }

        if (!$user->is_active) {
            return $this->errorResponse('This owner account is disabled.', 403);
        }

        $deviceName = $validated['device_name'] ?? 'api-client';
        $token = $user->createToken($deviceName)->plainTextToken;

        return $this->successResponse([
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => $this->formatUser($user),
        ], 'Login successful.');
    }

    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();
        if ($token) {
            $token->delete();
        }

        return $this->successResponse(null, 'Logged out successfully.');
    }

    public function profile(Request $request): JsonResponse
    {
        return $this->successResponse($this->formatUser($request->user()), 'Profile fetched.');
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:150',
            'email' => 'nullable|email|unique:users,email,' . $user->id,
            'mobile' => 'sometimes|required|string|max:20|unique:users,mobile,' . $user->id,
            'settings' => 'nullable|array',
        ]);

        $user->update($validated);

        return $this->successResponse($this->formatUser($user->fresh()), 'Profile updated successfully.');
    }

    public function changePassword(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'current_password' => 'required|string',
            'new_password' => 'required|string|min:8|confirmed',
        ]);

        if (!Hash::check($validated['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['Current password does not match.'],
            ]);
        }

        $user->update([
            'password' => Hash::make($validated['new_password']),
        ]);

        return $this->successResponse(null, 'Password changed successfully.');
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => 'required|email',
        ]);

        $user = User::where('email', $validated['email'])->first();
        if (!$user) {
            return $this->successResponse(null, 'If that email exists, password reset instructions have been prepared.');
        }

        $rawToken = Str::random(64);
        DB::table('password_resets')->updateOrInsert(
            ['email' => $user->email],
            [
                'token' => Hash::make($rawToken),
                'created_at' => now(),
            ]
        );

        $data = app()->environment('local', 'testing') ? ['reset_token' => $rawToken] : null;

        return $this->successResponse($data, 'Password reset token generated.');
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => 'required|email',
            'token' => 'required|string',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $record = DB::table('password_resets')->where('email', $validated['email'])->first();
        if (!$record || !Hash::check($validated['token'], $record->token)) {
            throw ValidationException::withMessages([
                'token' => ['Invalid or expired password reset token.'],
            ]);
        }

        $user = User::where('email', $validated['email'])->first();
        if (!$user) {
            return $this->errorResponse('Account not found.', 404);
        }

        $user->update([
            'password' => Hash::make($validated['password']),
        ]);

        DB::table('password_resets')->where('email', $validated['email'])->delete();

        return $this->successResponse(null, 'Password has been reset successfully.');
    }

    protected function formatUser(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'mobile' => $user->mobile,
            'is_active' => (bool) $user->is_active,
            'settings' => $user->settings ?: [],
            'created_at' => $user->created_at ? $user->created_at->toIso8601String() : null,
        ];
    }
}
