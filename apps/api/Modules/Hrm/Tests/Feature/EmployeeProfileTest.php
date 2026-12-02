<?php

use App\Models\User;
use Modules\Hrm\Models\EmployeeProfile;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    foreach (['admin', 'staff'] as $role) {
        Role::findOrCreate($role, 'sanctum');
    }

    $this->permissions = [
        'users.view',
        'users.manage',
        'employee-profiles.view',
        'employee-profiles.manage',
    ];

    foreach ($this->permissions as $permission) {
        Permission::findOrCreate($permission, 'sanctum');
    }

    $this->admin = User::factory()->create([
        'email' => 'admin@hitachi.local',
        'is_active' => true,
    ]);
    $this->admin->assignRole('admin');
    foreach ($this->permissions as $permission) {
        $this->admin->givePermissionTo($permission);
    }

    $this->staff = User::factory()->create([
        'email' => 'staff@hitachi.local',
        'is_active' => true,
    ]);
    $this->staff->assignRole('staff');
    $this->staff->givePermissionTo('employee-profiles.view');

    $this->subject = User::factory()->create([
        'email' => 'subject@hitachi.local',
        'is_active' => true,
    ]);
});

function employeeProfilePayload(array $overrides = []): array
{
    return array_replace_recursive([
        'user_id' => 0,
        'employee_no' => 'EMP-1001',
        'position' => 'Procurement Officer',
        'department' => 'manage',
        'phone' => '+85512345678',
        'gender' => 'male',
        'date_of_birth' => '1990-05-04',
        'hire_date' => '2024-01-15',
        'address' => 'Phnom Penh',
    ], $overrides);
}

it('returns an empty history when the user has no profile', function () {
    $this->actingAs($this->admin, 'sanctum')
        ->getJson("/api/v1/hrm/employee-profiles?user_id={$this->subject->getKey()}")
        ->assertOk()
        ->assertJsonPath('data', [])
        ->assertJsonPath('meta.total', 0);
});

it('requires employee-profiles.view to read history', function () {
    $stranger = User::factory()->create(['email' => 'stranger@hitachi.local']);
    $stranger->assignRole('staff');

    $this->actingAs($stranger, 'sanctum')
        ->getJson("/api/v1/hrm/employee-profiles?user_id={$this->subject->getKey()}")
        ->assertForbidden();
});

it('records the first profile version', function () {
    $this->actingAs($this->admin, 'sanctum')
        ->postJson('/api/v1/hrm/employee-profiles', employeeProfilePayload([
            'user_id' => $this->subject->getKey(),
        ]))
        ->assertStatus(201)
        ->assertJsonPath('data.userId', $this->subject->getKey())
        ->assertJsonPath('data.userName', $this->subject->name)
        ->assertJsonPath('data.employeeNo', 'EMP-1001')
        ->assertJsonPath('data.position', 'Procurement Officer')
        ->assertJsonPath('data.department', 'manage')
        ->assertJsonPath('data.phone', '+85512345678')
        ->assertJsonPath('data.gender', 'male')
        ->assertJsonPath('data.dateOfBirth', '1990-05-04')
        ->assertJsonPath('data.hireDate', '2024-01-15')
        ->assertJsonPath('data.address', 'Phnom Penh')
        ->assertJsonPath('data.isCurrent', true);
});

it('requires employee-profiles.manage to record a version', function () {
    $this->actingAs($this->staff, 'sanctum')
        ->postJson('/api/v1/hrm/employee-profiles', employeeProfilePayload([
            'user_id' => $this->subject->getKey(),
        ]))
        ->assertForbidden();
});

it('supersedes the current version and inherits omitted fields', function () {
    $this->actingAs($this->admin, 'sanctum')
        ->postJson('/api/v1/hrm/employee-profiles', employeeProfilePayload([
            'user_id' => $this->subject->getKey(),
        ]))
        ->assertStatus(201);

    $this->actingAs($this->admin, 'sanctum')
        ->postJson('/api/v1/hrm/employee-profiles', [
            'user_id' => $this->subject->getKey(),
            'position' => 'Senior Procurement Officer',
        ])
        ->assertStatus(201)
        ->assertJsonPath('data.position', 'Senior Procurement Officer')
        ->assertJsonPath('data.employeeNo', 'EMP-1001')
        ->assertJsonPath('data.isCurrent', true);

    $history = $this->actingAs($this->admin, 'sanctum')
        ->getJson("/api/v1/hrm/employee-profiles?user_id={$this->subject->getKey()}")
        ->assertOk()
        ->assertJsonPath('meta.total', 2);

    expect($history->json('data.0.isCurrent'))->toBeTrue()
        ->and($history->json('data.1.isCurrent'))->toBeFalse()
        ->and($history->json('data.1.effectiveTo'))->not->toBeNull()
        ->and($history->json('data.1.position'))->toBe('Procurement Officer');
});

it('returns the current row unchanged when nothing changed', function () {
    $payload = employeeProfilePayload(['user_id' => $this->subject->getKey()]);

    $first = $this->actingAs($this->admin, 'sanctum')
        ->postJson('/api/v1/hrm/employee-profiles', $payload)
        ->assertStatus(201);

    $second = $this->actingAs($this->admin, 'sanctum')
        ->postJson('/api/v1/hrm/employee-profiles', $payload)
        ->assertStatus(201);

    expect($second->json('data.id'))->toBe($first->json('data.id'))
        ->and(EmployeeProfile::query()->count())->toBe(1);
});

it('returns the current row unchanged when only omitted keys are re-posted', function () {
    $payload = employeeProfilePayload(['user_id' => $this->subject->getKey()]);

    $first = $this->actingAs($this->admin, 'sanctum')
        ->postJson('/api/v1/hrm/employee-profiles', $payload)
        ->assertStatus(201);

    // Partial payload: supplied key already matches; date fields inherit as
    // Carbon casts and must not trip a false mismatch.
    $second = $this->actingAs($this->admin, 'sanctum')
        ->postJson('/api/v1/hrm/employee-profiles', [
            'user_id' => $this->subject->getKey(),
            'position' => $payload['position'],
        ])
        ->assertStatus(201);

    expect($second->json('data.id'))->toBe($first->json('data.id'))
        ->and(EmployeeProfile::query()->count())->toBe(1);
});

it('rejects a duplicate employee number on a current row', function () {
    $this->actingAs($this->admin, 'sanctum')
        ->postJson('/api/v1/hrm/employee-profiles', employeeProfilePayload([
            'user_id' => $this->subject->getKey(),
        ]))
        ->assertStatus(201);

    $other = User::factory()->create(['email' => 'other@hitachi.local']);

    $this->actingAs($this->admin, 'sanctum')
        ->postJson('/api/v1/hrm/employee-profiles', employeeProfilePayload([
            'user_id' => $other->getKey(),
        ]))
        ->assertStatus(422)
        ->assertJsonPath('statusCode', 422)
        ->assertJsonStructure(['statusCode', 'message', 'error', 'correlationId', 'errors'])
        ->assertJsonValidationErrors(['employee_no']);
});

it('validates the payload shape', function () {
    $this->actingAs($this->admin, 'sanctum')
        ->postJson('/api/v1/hrm/employee-profiles', [
            'user_id' => $this->subject->getKey(),
            'gender' => 'robot',
            'date_of_birth' => '04/05/1990',
        ])
        ->assertStatus(422)
        ->assertJsonStructure(['statusCode', 'message', 'error', 'correlationId', 'errors'])
        ->assertJsonValidationErrors(['gender', 'date_of_birth']);
});

it('rejects an unknown target user', function () {
    $this->actingAs($this->admin, 'sanctum')
        ->postJson('/api/v1/hrm/employee-profiles', employeeProfilePayload([
            'user_id' => 999999,
        ]))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['user_id']);
});

it('shows a single version', function () {
    $created = $this->actingAs($this->admin, 'sanctum')
        ->postJson('/api/v1/hrm/employee-profiles', employeeProfilePayload([
            'user_id' => $this->subject->getKey(),
        ]))
        ->assertStatus(201);

    $this->actingAs($this->admin, 'sanctum')
        ->getJson("/api/v1/hrm/employee-profiles/{$created->json('data.id')}")
        ->assertOk()
        ->assertJsonPath('data.id', $created->json('data.id'))
        ->assertJsonPath('data.isCurrent', true);
});
