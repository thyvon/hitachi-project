<?php

use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Procurement\Models\PurchaseRequest;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    foreach (['admin', 'staff'] as $role) {
        Role::findOrCreate($role, 'sanctum');
    }

    $this->permissions = [
        'users.view',
        'users.manage',
        'roles.view',
        'roles.manage',
        'settings.view',
        'settings.manage',
        'purchase-requests.view',
        'purchase-requests.manage',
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
    $this->staff->givePermissionTo('purchase-requests.view');

    $this->otherAdmin = User::factory()->create([
        'email' => 'other-admin@hitachi.local',
        'is_active' => true,
    ]);
    $this->otherAdmin->assignRole('admin');
    foreach ($this->permissions as $permission) {
        $this->otherAdmin->givePermissionTo($permission);
    }
});

function purchaseRequestLine(array $overrides = []): array
{
    return array_replace_recursive([
        'description' => 'Office supplies',
        'uom' => 'pcs',
        'currency' => 'USD',
        'qty' => 2,
        'price_unit' => 110,
    ], $overrides);
}

function purchaseRequestPayload(array $overrides = []): array
{
    return array_replace_recursive([
        'pr_date' => '2026-11-19',
        'vendor_type' => PurchaseRequest::VENDOR_GENERAL,
        'project_name' => 'HEC HQ Fit-out',
        'delivery_date' => '2026-12-01',
        'delivery_place' => 'Phnom Penh',
        'department' => PurchaseRequest::DEPARTMENT_SALE,
        'including_vat' => false,
        'remark' => 'Urgent restock.',
        'lines' => [
            purchaseRequestLine(),
            purchaseRequestLine(['description' => 'Printer toner', 'qty' => 1, 'price_unit' => 50]),
        ],
    ], $overrides);
}

function storePurchaseRequest(array $overrides = [], ?User $user = null): TestResponse
{
    $user ??= test()->admin;

    return test()->actingAs($user, 'sanctum')
        ->postJson('/api/v1/procurement/purchase-requests', purchaseRequestPayload($overrides));
}

it('requires authentication', function () {
    $this->getJson('/api/v1/procurement/purchase-requests')->assertStatus(401);
});

it('forbids staff from creating purchase requests but lets them list', function () {
    storePurchaseRequest([], $this->staff)->assertStatus(403);

    expect(PurchaseRequest::query()->count())->toBe(0);

    storePurchaseRequest();

    $response = $this->actingAs($this->staff, 'sanctum')
        ->getJson('/api/v1/procurement/purchase-requests')
        ->assertOk()
        ->assertJsonStructure(['data', 'meta' => ['page', 'perPage', 'total']])
        ->assertJsonPath('meta.page', 1)
        ->assertJsonPath('meta.perPage', 20)
        ->assertJsonPath('meta.total', 1);

    expect($response->json('data.0.status'))->toBe('draft')
        ->and($response->json('data.0.code'))->toBe('PR-HEC001')
        ->and($response->json('data.0.requestorName'))->toBe($this->admin->name)
        ->and($response->json('data.0'))->not->toHaveKey('lines');
});

it('creates a purchase request with a server-generated code and recomputed totals', function () {
    $response = storePurchaseRequest()->assertStatus(201);

    $response
        ->assertJsonStructure([
            'data' => ['id', 'code', 'status', 'totalAmount', 'lines', 'requestorName'],
        ])
        ->assertJsonPath('data.code', 'PR-HEC001')
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.vendorType', PurchaseRequest::VENDOR_GENERAL)
        ->assertJsonPath('data.department', PurchaseRequest::DEPARTMENT_SALE)
        ->assertJsonPath('data.prDate', '2026-11-19')
        ->assertJsonPath('data.totalAmount', 270)
        ->assertJsonPath('data.requestorName', $this->admin->name)
        ->assertJsonCount(2, 'data.lines')
        ->assertJsonPath('data.lines.0.amount', 220)
        ->assertJsonPath('data.lines.1.amount', 50)
        ->assertJsonPath('data.lines.0.uom', 'pcs');

    $purchaseRequest = PurchaseRequest::query()->with('lines')->findOrFail($response->json('data.id'));

    expect((float) $purchaseRequest->total_amount)->toBe(270.0)
        ->and((float) $purchaseRequest->lines[0]->amount)->toBe(220.0)
        ->and((float) $purchaseRequest->lines[1]->amount)->toBe(50.0)
        ->and((int) $purchaseRequest->lines[0]->position)->toBe(0)
        ->and((int) $purchaseRequest->lines[1]->position)->toBe(1)
        ->and($purchaseRequest->lines[0]->uom)->toBe('pcs')
        ->and($purchaseRequest->requested_by)->toBe($this->admin->getKey())
        ->and($purchaseRequest->created_by)->toBe($this->admin->getKey());
});

it('ignores client-supplied code status and totals', function () {
    $response = storePurchaseRequest([
        'code' => 'FAKE',
        'status' => 'approved',
        'total_amount' => 999999,
    ])->assertStatus(201);

    expect($response->json('data.code'))->not->toBe('FAKE')
        ->and($response->json('data.code'))->toMatch('/^PR-HEC\d{3}$/')
        ->and($response->json('data.status'))->toBe('draft')
        ->and((float) $response->json('data.totalAmount'))->toBe(270.0);

    $purchaseRequest = PurchaseRequest::query()->findOrFail($response->json('data.id'));

    expect((float) $purchaseRequest->total_amount)->toBe(270.0)
        ->and($purchaseRequest->status)->toBe('draft')
        ->and($purchaseRequest->code)->toMatch('/^PR-HEC\d{3}$/');
});

it('updates a draft by replacing the whole line list', function () {
    $id = storePurchaseRequest()->json('data.id');

    $payload = purchaseRequestPayload([
        'project_name' => 'Updated project',
        'remark' => 'Updated remark.',
    ]);
    $payload['lines'] = [purchaseRequestLine(['description' => 'Cable ties', 'qty' => 10, 'price_unit' => 2])];

    $this->actingAs($this->admin, 'sanctum')
        ->patchJson("/api/v1/procurement/purchase-requests/{$id}", $payload)
        ->assertOk()
        ->assertJsonPath('data.projectName', 'Updated project')
        ->assertJsonPath('data.remark', 'Updated remark.')
        ->assertJsonCount(1, 'data.lines')
        ->assertJsonPath('data.lines.0.description', 'Cable ties')
        ->assertJsonPath('data.totalAmount', 20);

    $purchaseRequest = PurchaseRequest::query()->with('lines')->findOrFail($id);

    expect($purchaseRequest->lines)->toHaveCount(1)
        ->and((float) $purchaseRequest->total_amount)->toBe(20.0);
});

it('cancels a draft and blocks any further status change', function () {
    $id = storePurchaseRequest()->json('data.id');

    $this->actingAs($this->admin, 'sanctum')
        ->patchJson("/api/v1/procurement/purchase-requests/{$id}/status", ['status' => 'cancelled'])
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled');

    $response = $this->actingAs($this->admin, 'sanctum')
        ->patchJson("/api/v1/procurement/purchase-requests/{$id}/status", ['status' => 'cancelled'])
        ->assertStatus(422)
        ->assertJsonPath('statusCode', 422)
        ->assertJsonStructure(['statusCode', 'message', 'error', 'correlationId', 'errors']);

    expect($response->json('errors'))->toHaveKey('status')
        ->and(PurchaseRequest::query()->find($id)->status)->toBe('cancelled');
});

it('refuses to cancel a non-draft purchase request', function () {
    $id = PurchaseRequest::factory()->cancelled()->create([
        'created_by' => $this->admin->getKey(),
        'requested_by' => $this->admin->getKey(),
    ])->getKey();

    $response = $this->actingAs($this->admin, 'sanctum')
        ->patchJson("/api/v1/procurement/purchase-requests/{$id}/status", ['status' => 'cancelled'])
        ->assertStatus(422)
        ->assertJsonPath('statusCode', 422);

    expect($response->json('errors'))->toHaveKey('status')
        ->and(PurchaseRequest::query()->find($id)->status)->toBe('cancelled');
});

it('soft-deletes a draft purchase request', function () {
    $id = storePurchaseRequest()->json('data.id');

    $this->actingAs($this->admin, 'sanctum')
        ->deleteJson("/api/v1/procurement/purchase-requests/{$id}")
        ->assertOk()
        ->assertJsonPath('data.deleted', true);

    $purchaseRequest = PurchaseRequest::withTrashed()->find($id);

    expect($purchaseRequest)->not->toBeNull()
        ->and($purchaseRequest->deleted_at)->not->toBeNull();

    $this->actingAs($this->staff, 'sanctum')
        ->getJson("/api/v1/procurement/purchase-requests/{$id}")
        ->assertNotFound();
});

it('blocks deleting a purchase request that is no longer a draft', function () {
    $id = PurchaseRequest::factory()->cancelled()->create([
        'created_by' => $this->admin->getKey(),
        'requested_by' => $this->admin->getKey(),
    ])->getKey();

    $response = $this->actingAs($this->admin, 'sanctum')
        ->deleteJson("/api/v1/procurement/purchase-requests/{$id}")
        ->assertStatus(422)
        ->assertJsonPath('statusCode', 422);

    expect($response->json('errors'))->toHaveKey('status')
        ->and(PurchaseRequest::query()->find($id))->not->toBeNull()
        ->and(PurchaseRequest::onlyTrashed()->find($id))->toBeNull();
});

it('forbids another admin from editing or deleting a draft they do not own', function () {
    $id = storePurchaseRequest()->json('data.id');

    $this->actingAs($this->otherAdmin, 'sanctum')
        ->patchJson("/api/v1/procurement/purchase-requests/{$id}", purchaseRequestPayload())
        ->assertStatus(403);

    $this->actingAs($this->otherAdmin, 'sanctum')
        ->deleteJson("/api/v1/procurement/purchase-requests/{$id}")
        ->assertStatus(403);

    $this->actingAs($this->admin, 'sanctum')
        ->patchJson("/api/v1/procurement/purchase-requests/{$id}", purchaseRequestPayload(['remark' => 'Touched by the owner.']))
        ->assertOk()
        ->assertJsonPath('data.remark', 'Touched by the owner.');

    $this->actingAs($this->admin, 'sanctum')
        ->deleteJson("/api/v1/procurement/purchase-requests/{$id}")
        ->assertOk()
        ->assertJsonPath('data.deleted', true);
});

it('rejects a payload without lines', function () {
    $payload = purchaseRequestPayload();
    $payload['lines'] = [];

    $response = $this->actingAs($this->admin, 'sanctum')
        ->postJson('/api/v1/procurement/purchase-requests', $payload)
        ->assertStatus(422)
        ->assertJsonPath('statusCode', 422)
        ->assertJsonStructure(['statusCode', 'message', 'error', 'correlationId', 'errors']);

    expect($response->json('errors'))->toHaveKey('lines')
        ->and(PurchaseRequest::query()->count())->toBe(0);
});

it('filters purchase requests by search and status', function () {
    storePurchaseRequest(['project_name' => 'Alpha Fit-out']);
    storePurchaseRequest(['project_name' => 'Beta Warehouse', 'remark' => 'second']);
    storePurchaseRequest();

    $ids = PurchaseRequest::query()->pluck('id');
    PurchaseRequest::query()->find($ids[2])->update(['status' => PurchaseRequest::STATUS_CANCELLED]);

    $search = $this->actingAs($this->admin, 'sanctum')
        ->getJson('/api/v1/procurement/purchase-requests?search=Alpha')
        ->assertOk();

    expect(collect($search->json('data'))->pluck('projectName')->all())
        ->toContain('Alpha Fit-out')
        ->and($search->json('meta.total'))->toBe(1);

    $cancelled = $this->actingAs($this->admin, 'sanctum')
        ->getJson('/api/v1/procurement/purchase-requests?status=cancelled')
        ->assertOk();

    expect($cancelled->json('meta.total'))->toBe(1)
        ->and($cancelled->json('data.0.status'))->toBe('cancelled');
});

it('returns 404 for a missing purchase request', function () {
    $this->actingAs($this->admin, 'sanctum')
        ->getJson('/api/v1/procurement/purchase-requests/'.Str::ulid())
        ->assertNotFound();
});
