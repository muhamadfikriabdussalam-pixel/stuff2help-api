<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AuthAndUserTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_and_login_with_full_profile_fields(): void
    {
        $registerResponse = $this->postJson('/api/register', [
            'nama' => 'Budi Santoso',
            'username' => 'budi_s',
            'email' => 'budi@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'Donatur',
            'no_hp' => '08123456789',
            'alamat' => 'Jl. Merdeka No. 1',
            'kota' => 'Jakarta',
        ]);

        $registerResponse->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('user.role', 'Donatur')
            ->assertJsonPath('user.is_verified', true);

        $loginResponse = $this->postJson('/api/login', [
            'username_or_email' => 'budi_s',
            'password' => 'password123',
        ]);

        $loginResponse->assertStatus(200)
            ->assertJsonStructure(['access_token', 'user' => ['id', 'nama', 'username', 'email', 'role', 'foto_profil', 'no_hp', 'alamat', 'kota']]);
    }

    public function test_google_sync_rejects_unverified_or_invalid_tokens(): void
    {
        config()->set('services.supabase.url', 'https://example.supabase.co');
        config()->set('services.supabase.anon_key', 'test-anon-key');

        Http::fake([
            'https://example.supabase.co/auth/v1/user' => Http::response(['error' => 'invalid'], 401),
        ]);

        $response = $this->postJson('/api/auth/google-sync', [
            'access_token' => 'forged-token',
            'role' => 'Admin',
        ]);

        // Role Admin is rejected by validation (422) and invalid token is rejected (401)
        $response->assertStatus(422);

        $invalidTokenResponse = $this->postJson('/api/auth/google-sync', [
            'access_token' => 'forged-token',
            'role' => 'Donatur',
        ]);

        $invalidTokenResponse->assertStatus(401);
    }

    public function test_google_sync_verifies_supabase_token_and_allows_initial_role_selection(): void
    {
        config()->set('services.supabase.url', 'https://example.supabase.co');
        config()->set('services.supabase.anon_key', 'test-anon-key');

        Http::fake([
            'https://example.supabase.co/auth/v1/user' => Http::response([
                'id' => 'sb-uuid-123',
                'email' => 'oauth@example.com',
                'user_metadata' => [
                    'full_name' => 'OAuth User',
                    'avatar_url' => 'https://example.com/avatar.png',
                ],
            ], 200),
        ]);

        $firstSync = $this->postJson('/api/auth/google-sync', [
            'access_token' => 'valid-sb-token',
        ]);

        $firstSync->assertStatus(200)
            ->assertJsonPath('is_new_user', true)
            ->assertJsonPath('user.role', 'Donatur');

        $roleSync = $this->postJson('/api/auth/google-sync', [
            'access_token' => 'valid-sb-token',
            'role' => 'Penerima',
        ]);

        $roleSync->assertStatus(200)
            ->assertJsonPath('is_new_user', false)
            ->assertJsonPath('user.role', 'Penerima')
            ->assertJsonPath('user.is_verified', false);
    }

    public function test_only_admin_can_list_and_verify_users(): void
    {
        $admin = User::factory()->create(['role' => 'Admin', 'is_verified' => true]);
        $driver = User::factory()->create(['role' => 'Driver', 'is_verified' => false]);

        $this->actingAs($driver)->getJson('/api/users')->assertStatus(403);
        $this->actingAs($driver)->putJson("/api/users/{$driver->id}/verify")->assertStatus(403);

        $this->actingAs($admin)
            ->putJson("/api/users/{$driver->id}/verify", ['is_verified' => true])
            ->assertStatus(200)
            ->assertJsonPath('data.is_verified', true);

        $this->assertDatabaseHas('notifikasi', [
            'user_id' => $driver->id,
            'judul' => 'Akun Terverifikasi',
        ]);
    }
}
