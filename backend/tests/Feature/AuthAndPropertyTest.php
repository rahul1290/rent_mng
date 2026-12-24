<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthAndPropertyTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_login_with_email_or_mobile_update_profile_reset_password_and_logout(): void
    {
        $owner = User::create([
            'name' => 'Owner One',
            'email' => 'owner@test.com',
            'mobile' => '9876543210',
            'password' => Hash::make('secret123'),
            'is_active' => true,
        ]);

        // Login with mobile
        $loginRes = $this->postJson('/api/login', [
            'login' => '9876543210',
            'password' => 'secret123',
        ]);

        $loginRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => ['token', 'user' => ['id', 'name', 'email', 'mobile']]]);

        $token = $loginRes->json('data.token');

        // Profile fetch & update
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/profile')
            ->assertStatus(200)
            ->assertJsonPath('data.email', 'owner@test.com');

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->putJson('/api/profile', ['name' => 'Updated Owner'])
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'Updated Owner');

        // Change password
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/change-password', [
                'current_password' => 'secret123',
                'new_password' => 'newsecret123',
                'new_password_confirmation' => 'newsecret123',
            ])
            ->assertStatus(200);

        // Forgot & reset password
        $forgot = $this->postJson('/api/forgot-password', ['email' => 'owner@test.com'])
            ->assertStatus(200);
        $resetToken = $forgot->json('data.reset_token');

        $this->postJson('/api/reset-password', [
            'email' => 'owner@test.com',
            'token' => $resetToken,
            'password' => 'finalpass123',
            'password_confirmation' => 'finalpass123',
        ])->assertStatus(200);

        // Login with new password
        $this->postJson('/api/login', [
            'email' => 'owner@test.com',
            'password' => 'finalpass123',
        ])->assertStatus(200);

        // Logout
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/logout')
            ->assertStatus(200);
    }

    public function test_unauthenticated_requests_are_rejected(): void
    {
        $this->getJson('/api/rooms')->assertStatus(401);
        $this->getJson('/api/dashboard')->assertStatus(401);
    }
}
