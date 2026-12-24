<?php

use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::findOrCreate('admin', 'sanctum');
    Role::findOrCreate('staff', 'sanctum');
    foreach (['users.view', 'users.manage', 'roles.view', 'roles.manage'] as $p) {
        Permission::findOrCreate($p, 'sanctum');
    }

    $this->admin = User::factory()->create([
        'email' => 'admin@hitachi.local',
        'is_active' => true,
    ]);
    $this->admin->assignRole('admin');
    $this->admin->givePermissionTo(['roles.view', 'roles.manage']);

    $this->staff = User::factory()->create([
        'email' => 'staff@hitachi.local',
        'is_active' => true,
    ]);
    $this->staff->assignRole('staff');
    $this->staff->givePermissionTo('roles.view');

    $this->adminToken = $this->postJson('/api/v1/auth/login', [
        'email' => 'admin@hitachi.local',
        'password' => 'password',
    ])->assertOk()->json('data.access_token');

    $this->staffToken = $this->postJson('/api/v1/auth/login', [
        'email' => 'staff@hitachi.local',
        'password' => 'password',
    ])->assertOk()->json('data.access_token');
});

it('lists roles with permissions and user counts', function () {
    $reviewer = Role::findOrCreate('reviewer', 'sanctum');
    $reviewer->givePermissionTo('users.view');
    User::factory()->create()->assignRole($reviewer);

    $response = $this->withToken($this->adminToken)
        ->getJson('/api/v1/roles')
        ->assertOk()
        ->assertJsonStructure(['data' => [['id', 'name', 'guardName', 'isSystem', 'permissions', 'userCount']]]);

    $roles = collect($response->json('data'));
    $reviewerRow = $roles->firstWhere('name', 'reviewer');

    expect($reviewerRow['permissions'])->toContain('users.view')
        ->and($reviewerRow['userCount'])->toBe(1)
        ->and($reviewerRow['guardName'])->toBe('sanctum')
        ->and($roles->firstWhere('name', 'admin')['isSystem'])->toBeTrue()
        ->and($roles->firstWhere('name', 'staff')['isSystem'])->toBeFalse();
});

it('lists the permission vocabulary for the role matrix', function () {
    $response = $this->withToken($this->adminToken)
        ->getJson('/api/v1/permissions')
        ->assertOk()
        ->assertJsonStructure(['data' => [['id', 'name']]]);

    $names = collect($response->json('data'))->pluck('name');

    expect($names)->toContain('users.view', 'roles.manage')
        ->and($names->count())->toBeGreaterThan(1);
});

it('creates a role with permissions', function () {
    $this->withToken($this->adminToken)
        ->postJson('/api/v1/roles', [
            'name' => 'reviewer',
            'permissions' => ['users.view', 'roles.view'],
        ])
        ->assertStatus(201)
        ->assertJsonStructure(['data' => ['id', 'name', 'guardName', 'isSystem', 'permissions', 'userCount']])
        ->assertJsonPath('data.name', 'reviewer')
        ->assertJsonPath('data.permissions', fn (array $permissions): bool => count($permissions) === 2
            && in_array('users.view', $permissions, true)
            && in_array('roles.view', $permissions, true))
        ->assertJsonPath('data.userCount', 0);

    expect(Role::where('name', 'reviewer')->where('guard_name', 'sanctum')->exists())->toBeTrue();
});

it('forbids staff from creating a role (manage required)', function () {
    $this->withToken($this->staffToken)
        ->postJson('/api/v1/roles', ['name' => 'sneaky'])
        ->assertStatus(403);

    expect(Role::where('name', 'sneaky')->exists())->toBeFalse();
});

it('validates create input', function () {
    $this->withToken($this->adminToken)
        ->postJson('/api/v1/roles', ['name' => 'admin'])
        ->assertStatus(422)
        ->assertJsonStructure(['statusCode', 'message', 'errors']);

    $this->withToken($this->adminToken)
        ->postJson('/api/v1/roles', ['name' => 'ghost', 'permissions' => ['not.a.permission']])
        ->assertStatus(422);
});

it('updates a role', function () {
    $role = Role::findOrCreate('reviewer', 'sanctum');
    $role->givePermissionTo('users.view');

    $this->withToken($this->adminToken)
        ->patchJson('/api/v1/roles/'.$role->id, [
            'name' => 'senior-reviewer',
            'permissions' => ['users.view', 'users.manage'],
        ])
        ->assertOk()
        ->assertJsonPath('data.name', 'senior-reviewer')
        ->assertJsonPath('data.permissions', fn (array $permissions): bool => count($permissions) === 2
            && in_array('users.view', $permissions, true)
            && in_array('users.manage', $permissions, true));

    expect($role->refresh()->name)->toBe('senior-reviewer')
        ->and($role->hasPermissionTo('users.manage'))->toBeTrue();
});

it('forbids staff from updating a role', function () {
    $role = Role::findOrCreate('reviewer', 'sanctum');

    $this->withToken($this->staffToken)
        ->patchJson('/api/v1/roles/'.$role->id, ['name' => 'tampered'])
        ->assertStatus(403);

    expect($role->refresh()->name)->toBe('reviewer');
});

it('refuses to delete the system admin role', function () {
    $admin = Role::where('name', 'admin')->first();

    $this->withToken($this->adminToken)
        ->deleteJson('/api/v1/roles/'.$admin->id)
        ->assertStatus(422)
        ->assertJsonStructure(['statusCode', 'message', 'errors']);

    expect(Role::where('name', 'admin')->exists())->toBeTrue();
});

it('refuses to delete a role still assigned to users', function () {
    $role = Role::findOrCreate('reviewer', 'sanctum');
    User::factory()->create()->assignRole($role);

    $this->withToken($this->adminToken)
        ->deleteJson('/api/v1/roles/'.$role->id)
        ->assertStatus(422);

    expect(Role::where('name', 'reviewer')->exists())->toBeTrue();
});

it('deletes an unused role', function () {
    $role = Role::findOrCreate('reviewer', 'sanctum');
    $role->givePermissionTo('users.view');

    $this->withToken($this->adminToken)
        ->deleteJson('/api/v1/roles/'.$role->id)
        ->assertOk()
        ->assertJsonPath('data.deleted', true);

    expect(Role::where('name', 'reviewer')->exists())->toBeFalse();
});

it('forbids staff from deleting a role', function () {
    $role = Role::findOrCreate('reviewer', 'sanctum');

    $this->withToken($this->staffToken)
        ->deleteJson('/api/v1/roles/'.$role->id)
        ->assertStatus(403);

    expect(Role::where('name', 'reviewer')->exists())->toBeTrue();
});
