<?php

use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Procurement\Models\SupplierEvaluation;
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
        'supplier-evaluations.view',
        'supplier-evaluations.manage',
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
    $this->staff->givePermissionTo('supplier-evaluations.view');

    $this->otherAdmin = User::factory()->create([
        'email' => 'other-admin@hitachi.local',
        'is_active' => true,
    ]);
    $this->otherAdmin->assignRole('admin');
    foreach ($this->permissions as $permission) {
        $this->otherAdmin->givePermissionTo($permission);
    }
});

/**
 * Two item lines and two suppliers — the whole matrix, submitted whole.
 * Alpha: 155 × 2.38 + 10 × 5 = 418.90 · Beta: 155 × 2.50 + 10 × 4.50 = 432.50.
 * Alpha wins both items by default, so the awarded total is Alpha's 418.90.
 */
function supplierEvaluationPayload(array $overrides = []): array
{
    return array_replace_recursive([
        'subject' => 'All Side',
        'evaluation_date' => '2026-12-02',
        'note' => 'Cheapest quote recommended.',
        'lines' => [
            ['description' => 'Printer cartridge', 'qty' => 155, 'remark' => 'Original'],
            ['description' => 'A4 paper', 'qty' => 10, 'remark' => null],
        ],
        'quotations' => [
            [
                'supplier_name' => 'Alpha Trading',
                'payment_terms' => 'By cash',
                'prices' => [
                    ['unit_price' => 2.38, 'is_winner' => true],
                    ['unit_price' => 5, 'is_winner' => true],
                ],
            ],
            [
                'supplier_name' => 'Beta Supply',
                'payment_terms' => '30 days after delivery',
                'prices' => [
                    ['unit_price' => 2.5],
                    ['unit_price' => 4.5],
                ],
            ],
        ],
    ], $overrides);
}

/** The same matrix with Beta winning every item instead. */
function supplierEvaluationPayloadBetaWins(): array
{
    return supplierEvaluationPayload([
        'quotations' => [
            ['prices' => [['is_winner' => false], ['is_winner' => false]]],
            ['prices' => [['is_winner' => true], ['is_winner' => true]]],
        ],
    ]);
}

function storeSupplierEvaluation(array $overrides = [], ?User $user = null): TestResponse
{
    $user ??= test()->admin;

    return test()->actingAs($user, 'sanctum')
        ->postJson('/api/v1/procurement/supplier-evaluations', supplierEvaluationPayload($overrides));
}

it('requires authentication', function () {
    $this->getJson('/api/v1/procurement/supplier-evaluations')->assertStatus(401);
});

it('forbids staff from creating evaluations but lets them list', function () {
    storeSupplierEvaluation([], $this->staff)->assertStatus(403);

    expect(SupplierEvaluation::query()->count())->toBe(0);

    storeSupplierEvaluation();

    $response = $this->actingAs($this->staff, 'sanctum')
        ->getJson('/api/v1/procurement/supplier-evaluations')
        ->assertOk()
        ->assertJsonStructure(['data', 'meta' => ['page', 'perPage', 'total']])
        ->assertJsonPath('meta.total', 1);

    expect($response->json('data.0.status'))->toBe('draft')
        ->and($response->json('data.0.code'))->toBe('SE-HEC001')
        ->and($response->json('data.0'))->not->toHaveKey('lines')
        ->and($response->json('data.0'))->not->toHaveKey('quotations');
});

it('creates an evaluation with a server-generated code and every derived number', function () {
    $response = storeSupplierEvaluation()->assertStatus(201);

    $response
        ->assertJsonStructure([
            'data' => ['id', 'code', 'status', 'subject', 'awardedTotal', 'lines', 'quotations'],
        ])
        ->assertJsonPath('data.code', 'SE-HEC001')
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.subject', 'All Side')
        ->assertJsonPath('data.evaluationDate', '2026-12-02')
        ->assertJsonPath('data.awardedTotal', 418.9)
        ->assertJsonCount(2, 'data.lines')
        ->assertJsonCount(2, 'data.quotations')
        ->assertJsonPath('data.lines.0.description', 'Printer cartridge')
        ->assertJsonPath('data.lines.0.qty', 155)
        ->assertJsonPath('data.quotations.0.supplierName', 'Alpha Trading')
        ->assertJsonPath('data.quotations.0.totalAmount', 418.9)
        ->assertJsonPath('data.quotations.1.totalAmount', 432.5)
        ->assertJsonPath('data.quotations.0.prices.0.unitPrice', 2.38)
        ->assertJsonPath('data.quotations.0.prices.0.lineTotal', 368.9)
        ->assertJsonPath('data.quotations.0.prices.1.lineTotal', 50)
        // The print sheet's wide cell ships with the cell itself.
        ->assertJsonPath('data.quotations.0.prices.0.expression', '(1 Unit 2.38$) 155 Unit *2.38$=368.9$')
        ->assertJsonPath('data.quotations.1.prices.1.expression', '(1 Unit 4.5$) 10 Unit *4.5$=45$')
        // Winner flags round-trip so the sheet and the form mark the same cell.
        ->assertJsonPath('data.quotations.0.prices.0.isWinner', true)
        ->assertJsonPath('data.quotations.1.prices.0.isWinner', false);

    $evaluation = SupplierEvaluation::query()
        ->with(['quotations.prices', 'lines'])
        ->findOrFail($response->json('data.id'));

    expect((float) $evaluation->awarded_total)->toBe(418.9)
        ->and($evaluation->recommended_quotation_id)->toBe($evaluation->quotations[0]->id)
        ->and((int) $evaluation->lines[0]->position)->toBe(0)
        ->and((int) $evaluation->lines[1]->position)->toBe(1)
        ->and((int) $evaluation->quotations[1]->position)->toBe(1)
        ->and((float) $evaluation->quotations[1]->prices[1]->line_total)->toBe(45.0)
        ->and($evaluation->created_by)->toBe($this->admin->getKey());
});

it('awards a split matrix to the sum of the winning cells and the supplier that won most', function () {
    $response = storeSupplierEvaluation([
        'quotations' => [
            ['prices' => [['is_winner' => true], ['is_winner' => false]]],
            ['prices' => [['is_winner' => false], ['is_winner' => true]]],
        ],
    ])->assertStatus(201);

    // Alpha takes the cartridge (368.90), Beta the paper (45.00) — the
    // approval amount is the whole award, not one block's total.
    expect((float) $response->json('data.awardedTotal'))->toBe(413.9);

    $evaluation = SupplierEvaluation::query()
        ->with('quotations')
        ->findOrFail($response->json('data.id'));

    // One win each: the tie keeps the earlier block, never a coin toss.
    expect((float) $evaluation->awarded_total)->toBe(413.9)
        ->and($evaluation->recommended_quotation_id)->toBe($evaluation->quotations[0]->id);
});

it('saves no recommendation when no item has a winner', function () {
    $response = storeSupplierEvaluation([
        'quotations' => [
            ['prices' => [['is_winner' => false], ['is_winner' => false]]],
            ['prices' => [['is_winner' => false], ['is_winner' => false]]],
        ],
    ])->assertStatus(201);

    expect((float) $response->json('data.awardedTotal'))->toBe(0.0)
        ->and($response->json('data.recommendedQuotationId'))->toBeNull();
});

it('stores the wide cell exactly as typed and only derives it when blank', function () {
    $typed = '155 x 2.38 USD = 368.90 (hand written)';

    $response = storeSupplierEvaluation([
        'quotations' => [
            ['prices' => [
                ['unit_price' => 2.38, 'expression' => $typed],
                ['unit_price' => 5],
            ]],
        ],
    ])->assertStatus(201);

    $response
        ->assertJsonPath('data.quotations.0.prices.0.expression', $typed)
        // A cell the user left empty still ships a formula.
        ->assertJsonPath('data.quotations.0.prices.1.expression', '(1 Unit 5$) 10 Unit *5$=50$')
        ->assertJsonPath('data.quotations.0.prices.0.lineTotal', 368.9);

    $evaluation = SupplierEvaluation::query()
        ->with('quotations.prices')
        ->findOrFail($response->json('data.id'));

    expect($evaluation->quotations[0]->prices[0]->expression)->toBe($typed)
        ->and($evaluation->quotations[0]->prices[1]->expression)->toBeNull();
});

it('ignores client-supplied code status and totals', function () {
    $response = storeSupplierEvaluation([
        'code' => 'FAKE',
        'status' => 'approved',
        'awarded_total' => 999999,
        'quotations' => [['total_amount' => 123456]],
    ])->assertStatus(201);

    expect($response->json('data.code'))->not->toBe('FAKE')
        ->and($response->json('data.code'))->toMatch('/^SE-HEC\d{3}$/')
        ->and($response->json('data.status'))->toBe('draft')
        ->and((float) $response->json('data.awardedTotal'))->toBe(418.9)
        ->and((float) $response->json('data.quotations.0.totalAmount'))->toBe(418.9);
});

it('recomputes a cell when its unit price changes on update', function () {
    $id = storeSupplierEvaluation()->json('data.id');

    $payload = supplierEvaluationPayloadBetaWins();
    $payload['quotations'][0]['prices'][0]['unit_price'] = 3;

    $this->actingAs($this->admin, 'sanctum')
        ->patchJson("/api/v1/procurement/supplier-evaluations/{$id}", $payload)
        ->assertOk()
        ->assertJsonPath('data.awardedTotal', 432.5)
        ->assertJsonPath('data.quotations.0.totalAmount', 515)
        ->assertJsonPath('data.quotations.0.prices.0.lineTotal', 465)
        ->assertJsonPath('data.quotations.0.prices.0.expression', '(1 Unit 3$) 155 Unit *3$=465$');

    $evaluation = SupplierEvaluation::query()
        ->with('quotations.prices')
        ->findOrFail($id);

    // Wholesale replace: exactly one cell per (supplier, line) still — no
    // leftover rows on the unique index. The award follows the new winners.
    expect($evaluation->quotations[0]->prices)->toHaveCount(2)
        ->and($evaluation->quotations[1]->prices)->toHaveCount(2)
        ->and((float) $evaluation->quotations[0]->total_amount)->toBe(515.0)
        ->and((float) $evaluation->awarded_total)->toBe(432.5)
        ->and($evaluation->recommended_quotation_id)->toBe($evaluation->quotations[1]->id);
});

it('blocks update and delete once the evaluation left draft', function () {
    $id = SupplierEvaluation::factory()->inReview()->create([
        'created_by' => $this->admin->getKey(),
    ])->getKey();

    $update = $this->actingAs($this->admin, 'sanctum')
        ->patchJson("/api/v1/procurement/supplier-evaluations/{$id}", supplierEvaluationPayload())
        ->assertStatus(422)
        ->assertJsonPath('statusCode', 422)
        ->assertJsonStructure(['statusCode', 'message', 'error', 'correlationId', 'errors']);

    expect($update->json('errors'))->toHaveKey('status');

    $this->actingAs($this->admin, 'sanctum')
        ->deleteJson("/api/v1/procurement/supplier-evaluations/{$id}")
        ->assertStatus(422)
        ->assertJsonPath('statusCode', 422);

    expect(SupplierEvaluation::onlyTrashed()->find($id))->toBeNull();
});

it('soft-deletes a draft evaluation', function () {
    $id = storeSupplierEvaluation()->json('data.id');

    $this->actingAs($this->admin, 'sanctum')
        ->deleteJson("/api/v1/procurement/supplier-evaluations/{$id}")
        ->assertOk()
        ->assertJsonPath('data.deleted', true);

    $evaluation = SupplierEvaluation::withTrashed()->find($id);

    expect($evaluation)->not->toBeNull()
        ->and($evaluation->deleted_at)->not->toBeNull();

    $this->actingAs($this->staff, 'sanctum')
        ->getJson("/api/v1/procurement/supplier-evaluations/{$id}")
        ->assertNotFound();
});

it('forbids another admin from editing or deleting a draft they do not own', function () {
    $id = storeSupplierEvaluation()->json('data.id');

    $this->actingAs($this->otherAdmin, 'sanctum')
        ->patchJson("/api/v1/procurement/supplier-evaluations/{$id}", supplierEvaluationPayload())
        ->assertStatus(403);

    $this->actingAs($this->otherAdmin, 'sanctum')
        ->deleteJson("/api/v1/procurement/supplier-evaluations/{$id}")
        ->assertStatus(403);

    $this->actingAs($this->admin, 'sanctum')
        ->patchJson(
            "/api/v1/procurement/supplier-evaluations/{$id}",
            supplierEvaluationPayload(['subject' => 'Touched by the owner.']),
        )
        ->assertOk()
        ->assertJsonPath('data.subject', 'Touched by the owner.');
});

it('rejects a supplier block that does not carry one cell per line', function () {
    $payload = supplierEvaluationPayload();
    $payload['quotations'][1]['prices'] = [['unit_price' => 2.5]];

    $response = $this->actingAs($this->admin, 'sanctum')
        ->postJson('/api/v1/procurement/supplier-evaluations', $payload)
        ->assertStatus(422)
        ->assertJsonPath('statusCode', 422)
        ->assertJsonStructure(['statusCode', 'message', 'error', 'correlationId', 'errors']);

    expect($response->json('errors'))->toHaveKey('quotations.1.prices')
        ->and(SupplierEvaluation::query()->count())->toBe(0);
});

it('rejects fewer than two suppliers and two winners on one item', function () {
    $payload = supplierEvaluationPayload();
    $payload['quotations'] = [$payload['quotations'][0]];

    $this->actingAs($this->admin, 'sanctum')
        ->postJson('/api/v1/procurement/supplier-evaluations', $payload)
        ->assertStatus(422)
        ->assertJsonPath('statusCode', 422);

    // Both suppliers claim the cartridge: a broken client, not a choice for
    // the server to make behind the user's back.
    $payload = supplierEvaluationPayload([
        'quotations' => [
            ['prices' => [['is_winner' => true], ['is_winner' => false]]],
            ['prices' => [['is_winner' => true], ['is_winner' => false]]],
        ],
    ]);

    $response = $this->actingAs($this->admin, 'sanctum')
        ->postJson('/api/v1/procurement/supplier-evaluations', $payload)
        ->assertStatus(422)
        ->assertJsonStructure(['statusCode', 'message', 'error', 'correlationId', 'errors']);

    expect($response->json('errors'))->toHaveKey('quotations.0.prices.0.is_winner')
        ->and(SupplierEvaluation::query()->count())->toBe(0);
});

it('filters evaluations by search and status', function () {
    storeSupplierEvaluation();
    storeSupplierEvaluation([
        'subject' => 'Generator spare parts',
        'quotations' => [
            ['supplier_name' => 'Mekong Engineering'],
            ['supplier_name' => 'Phnom Equipment'],
        ],
    ]);
    storeSupplierEvaluation(['note' => 'warehouse machine']);

    $search = $this->actingAs($this->admin, 'sanctum')
        ->getJson('/api/v1/procurement/supplier-evaluations?search=Mekong')
        ->assertOk();

    // Supplier name is searchable: the list itself carries no children.
    expect($search->json('meta.total'))->toBe(1)
        ->and($search->json('data.0.subject'))->toBe('Generator spare parts');

    SupplierEvaluation::query()->orderByDesc('code')->firstOrFail()
        ->update(['status' => SupplierEvaluation::STATUS_IN_REVIEW]);

    $review = $this->actingAs($this->admin, 'sanctum')
        ->getJson('/api/v1/procurement/supplier-evaluations?status=in_review')
        ->assertOk();

    expect($review->json('meta.total'))->toBe(1)
        ->and($review->json('data.0.status'))->toBe('in_review');
});

it('returns 404 for a missing evaluation', function () {
    $this->actingAs($this->admin, 'sanctum')
        ->getJson('/api/v1/procurement/supplier-evaluations/'.Str::ulid())
        ->assertNotFound();
});
