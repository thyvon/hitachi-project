<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::findOrCreate('admin', 'sanctum');
    Role::findOrCreate('staff', 'sanctum');
    foreach (['users.view', 'users.manage', 'roles.view', 'roles.manage', 'settings.view', 'settings.manage'] as $p) {
        Permission::findOrCreate($p, 'sanctum');
    }

    $this->admin = User::factory()->create([
        'email' => 'admin@hitachi.local',
        'is_active' => true,
    ]);
    $this->admin->assignRole('admin');
    foreach (['users.view', 'users.manage', 'roles.view', 'roles.manage', 'settings.view', 'settings.manage'] as $p) {
        $this->admin->givePermissionTo($p);
    }

    $this->staff = User::factory()->create([
        'email' => 'staff@hitachi.local',
        'is_active' => true,
    ]);
    $this->staff->assignRole('staff');
    $this->staff->givePermissionTo('users.view');

    $this->adminToken = $this->postJson('/api/v1/auth/login', [
        'email' => 'admin@hitachi.local',
        'password' => 'password',
    ])->assertOk()->json('data.access_token');

    $this->staffToken = $this->postJson('/api/v1/auth/login', [
        'email' => 'staff@hitachi.local',
        'password' => 'password',
    ])->assertOk()->json('data.access_token');
});

it('lists users for admin', function () {
    User::factory()->count(3)->create();

    $this->withToken($this->adminToken)
        ->getJson('/api/v1/users')
        ->assertOk()
        ->assertJsonStructure(['data', 'meta' => ['page', 'perPage', 'total']])
        ->assertJsonPath('meta.page', 1)
        ->assertJsonPath('meta.perPage', 20);
});

it('lists users for staff (view permission)', function () {
    User::factory()->count(3)->create();

    $this->withToken($this->staffToken)
        ->getJson('/api/v1/users')
        ->assertOk();
});

it('creates a user with roles', function () {
    $this->withToken($this->adminToken)
        ->postJson('/api/v1/users', [
            'name' => 'New Person',
            'email' => 'new@hitachi.local',
            'password' => 'initial-secret-1',
            'roles' => ['staff'],
        ])
        ->assertStatus(201)
        ->assertJsonStructure(['data' => ['id', 'name', 'email', 'isActive', 'roles']])
        ->assertJsonPath('data.name', 'New Person')
        ->assertJsonPath('data.email', 'new@hitachi.local')
        ->assertJsonPath('data.isActive', true)
        ->assertJsonPath('data.roles', ['staff']);

    $created = User::where('email', 'new@hitachi.local')->firstOrFail();

    expect($created->hasRole('staff'))->toBeTrue()
        ->and(Hash::check('initial-secret-1', $created->password))->toBeTrue();
});

it('forbids staff from creating a user (manage required)', function () {
    $this->withToken($this->staffToken)
        ->postJson('/api/v1/users', [
            'name' => 'Sneaky',
            'email' => 'sneaky@hitachi.local',
            'password' => 'initial-secret-1',
        ])
        ->assertStatus(403);

    expect(User::where('email', 'sneaky@hitachi.local')->exists())->toBeFalse();
});

it('validates create input', function () {
    $this->withToken($this->adminToken)
        ->postJson('/api/v1/users', ['name' => '', 'email' => 'not-an-email', 'password' => 'short'])
        ->assertStatus(422)
        ->assertJsonStructure(['statusCode', 'message', 'errors']);
});

it('rejects a duplicate email on create', function () {
    $this->withToken($this->adminToken)
        ->postJson('/api/v1/users', [
            'name' => 'Duplicate',
            'email' => 'admin@hitachi.local',
            'password' => 'initial-secret-1',
        ])
        ->assertStatus(422);
});

it('filters users by search', function () {
    User::factory()->create(['name' => 'Alice Searchable', 'email' => 'alice@example.com']);
    User::factory()->create(['name' => 'Bob Other', 'email' => 'bob@example.com']);

    $response = $this->withToken($this->adminToken)
        ->getJson('/api/v1/users?search=Alice')
        ->assertOk()
        ->assertJsonStructure(['data', 'meta' => ['page', 'perPage', 'total']]);

    $names = collect($response->json('data'))->pluck('name')->all();

    expect($names)->toContain('Alice Searchable')
        ->and($names)->not->toContain('Bob Other');
});

it('filters users by status', function () {
    User::factory()->create(['name' => 'Active User', 'is_active' => true]);
    User::factory()->create(['name' => 'Inactive User', 'is_active' => false]);

    $active = $this->withToken($this->adminToken)
        ->getJson('/api/v1/users?status=true')
        ->assertOk();
    $names = collect($active->json('data'))->pluck('name')->all();
    expect($names)->toContain('Active User')
        ->and($names)->not->toContain('Inactive User');

    $inactive = $this->withToken($this->adminToken)
        ->getJson('/api/v1/users?status=false')
        ->assertOk();
    $names = collect($inactive->json('data'))->pluck('name')->all();
    expect($names)->toContain('Inactive User')
        ->and($names)->not->toContain('Active User');
});

it('paginates users', function () {
    User::factory()->count(5)->create();

    $response = $this->withToken($this->adminToken)
        ->getJson('/api/v1/users?per_page=2&page=2')
        ->assertOk()
        ->assertJsonPath('meta.page', 2)
        ->assertJsonPath('meta.perPage', 2)
        ->assertJsonPath('meta.total', 7); // 2 seeded users + 5 factory

    expect($response->json('data'))->toHaveCount(2);
});

it('forbids staff from updating another user (manage required)', function () {
    $target = User::factory()->create(['name' => 'Other']);

    $this->withToken($this->staffToken)
        ->patchJson('/api/v1/users/'.$target->id, ['name' => 'Tampered'])
        ->assertStatus(403);

    expect($target->refresh()->name)->toBe('Other');
});

it('shows a user', function () {
    $target = User::factory()->create(['name' => 'Show User']);

    $this->withToken($this->adminToken)
        ->getJson('/api/v1/users/'.$target->id)
        ->assertOk()
        ->assertJsonPath('data.name', 'Show User');
});

it('updates a user', function () {
    $target = User::factory()->create(['name' => 'Old Name']);

    $this->withToken($this->adminToken)
        ->patchJson('/api/v1/users/'.$target->id, [
            'name' => 'New Name',
            'roles' => ['staff'],
        ])
        ->assertOk()
        ->assertJsonPath('data.name', 'New Name');

    expect($target->refresh()->name)->toBe('New Name');
});

it('deactivates a user (soft delete)', function () {
    $target = User::factory()->create();

    $this->withToken($this->adminToken)
        ->deleteJson('/api/v1/users/'.$target->id)
        ->assertOk()
        ->assertJsonPath('data.deactivated', true);

    expect($target->refresh()->is_active)->toBeFalse();
});

it('prevents a user from deleting themselves', function () {
    $this->withToken($this->adminToken)
        ->deleteJson('/api/v1/users/'.$this->admin->id)
        ->assertStatus(403);
});

it('validates update input', function () {
    $target = User::factory()->create();

    $this->withToken($this->adminToken)
        ->patchJson('/api/v1/users/'.$target->id, ['email' => 'not-an-email'])
        ->assertStatus(422);
});
