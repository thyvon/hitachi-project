<?php

use App\Models\RefreshToken;
use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::findOrCreate('admin', 'sanctum');
    Role::findOrCreate('staff', 'sanctum');
    Permission::findOrCreate('users.view', 'sanctum');
    Permission::findOrCreate('users.manage', 'sanctum');
    Permission::findOrCreate('settings.view', 'sanctum');
    Permission::findOrCreate('settings.manage', 'sanctum');

    $this->admin = User::factory()->create([
        'email' => 'admin@hitachi.local',
        'password' => 'secret-password',
        'is_active' => true,
    ]);
    $this->admin->assignRole('admin');

    $this->staff = User::factory()->create([
        'email' => 'staff@hitachi.local',
        'password' => 'secret-password',
        'is_active' => true,
    ]);
    $this->staff->assignRole('staff');
    $this->staff->givePermissionTo('users.view');
});

function loginPayload(string $email = 'admin@hitachi.local', string $password = 'secret-password'): array
{
    $response = test()->postJson('/api/v1/auth/login', [
        'email' => $email,
        'password' => $password,
    ]);

    $response->assertOk();

    return $response->json('data');
}

it('logs in with valid credentials and returns token pair', function () {
    $data = loginPayload();

    expect($data['user']['email'])->toBe('admin@hitachi.local')
        ->and($data['access_token'])->not->toBeEmpty()
        ->and($data['refresh_token'])->not->toBeEmpty()
        ->and($data['token_type'])->toBe('Bearer');
});

it('rejects invalid credentials', function () {
    $this->postJson('/api/v1/auth/login', [
        'email' => 'admin@hitachi.local',
        'password' => 'wrong-password',
    ])->assertStatus(401)
        ->assertJsonPath('error', 'InvalidCredentials');
});

it('rejects deactivated account', function () {
    $this->admin->update(['is_active' => false]);

    $this->postJson('/api/v1/auth/login', [
        'email' => 'admin@hitachi.local',
        'password' => 'secret-password',
    ])->assertStatus(403);
});

it('validates login input', function () {
    $this->postJson('/api/v1/auth/login', ['email' => 'not-an-email'])
        ->assertStatus(422);
});

it('rotates the refresh token on refresh', function () {
    $data = loginPayload();

    $response = $this->postJson('/api/v1/auth/refresh', [
        'refresh_token' => $data['refresh_token'],
    ])->assertOk()->json('data');

    expect($response['refresh_token'])->not->toBe($data['refresh_token'])
        ->and($response['access_token'])->not->toBeEmpty();

    expect(RefreshToken::query()->where('token_hash', hash('sha256', $data['refresh_token']))->first()->rotated_at)
        ->not->toBeNull();
});

it('detects reuse of a rotated refresh token and revokes the whole family', function () {
    $data = loginPayload();

    $second = $this->postJson('/api/v1/auth/refresh', [
        'refresh_token' => $data['refresh_token'],
    ])->assertOk()->json('data');

    $this->postJson('/api/v1/auth/refresh', [
        'refresh_token' => $data['refresh_token'],
    ])->assertStatus(401);

    $activeCount = RefreshToken::query()
        ->whereNull('revoked_at')
        ->count();

    expect($activeCount)->toBe(0);

    $this->postJson('/api/v1/auth/refresh', [
        'refresh_token' => $second['refresh_token'],
    ])->assertStatus(401);
});

it('rejects an unknown refresh token without leaking information', function () {
    $this->postJson('/api/v1/auth/refresh', [
        'refresh_token' => str_repeat('x', 64),
    ])->assertStatus(401);
});

it('logs out and revokes access', function () {
    $data = loginPayload();

    $this->withToken($data['access_token'])
        ->postJson('/api/v1/auth/logout')
        ->assertOk();

    expect(PersonalAccessToken::count())->toBe(0)
        ->and(RefreshToken::query()->whereNull('revoked_at')->count())->toBe(0);
});

it('returns the authenticated user from me', function () {
    $data = loginPayload();

    $this->withToken($data['access_token'])
        ->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.email', 'admin@hitachi.local');
});

it('returns caller permissions on me for UX gating', function () {
    $token = loginPayload($this->staff->email, 'secret-password')['access_token'];

    $me = $this->withToken($token)
        ->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.email', 'staff@hitachi.local')
        ->assertJsonPath('data.roles', ['staff'])
        ->json('data.permissions');

    expect($me)->toContain('users.view')
        ->not->toContain('users.manage');
});
