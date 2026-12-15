<?php

use App\Models\User;
use App\Support\PrintFormatter;
use Illuminate\Support\Str;
use Modules\Procurement\Models\SupplierEvaluation;
use Modules\Procurement\Models\SupplierEvaluationLine;
use Modules\Procurement\Models\SupplierEvaluationPrice;
use Modules\Procurement\Models\SupplierEvaluationQuotation;
use Spatie\LaravelPdf\Facades\Pdf;
use Spatie\LaravelPdf\PdfBuilder;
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

    // Deterministic name: the sheet prints it verbatim, so a faker name with
    // HTML-escapable characters would make contains() assertions flaky.
    $this->admin = User::factory()->create([
        'name' => 'Sreynich',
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
});

/**
 * A printable price comparison: two lines, two supplier blocks, every cell's
 * line_total and both block totals stored as the service would derive them.
 */
function printableSupplierEvaluationSheet(array $overrides = []): SupplierEvaluation
{
    $evaluation = SupplierEvaluation::factory()->create(array_merge([
        'subject' => 'All Side',
        'evaluation_date' => '2026-12-02',
        'note' => 'Cheapest quote recommended.',
        'created_by' => test()->admin->getKey(),
    ], $overrides));

    $rows = [
        ['description' => 'Printer cartridge', 'qty' => 155, 'remark' => 'Original'],
        ['description' => 'A4 paper', 'qty' => 10, 'remark' => null],
    ];

    $lineIds = [];

    foreach ($rows as $position => $row) {
        $lineIds[] = SupplierEvaluationLine::factory()->create([
            'supplier_evaluation_id' => $evaluation->getKey(),
            'position' => $position,
            'description' => $row['description'],
            'qty' => $row['qty'],
            'remark' => $row['remark'],
        ])->getKey();
    }

    $blocks = [
        ['supplier_name' => 'Alpha Trading', 'payment_terms' => 'By cash', 'total' => 418.9, 'cells' => [[2.38, 368.9], [5, 50]]],
        ['supplier_name' => 'Beta Supply', 'payment_terms' => '30 days after delivery', 'total' => 432.5, 'cells' => [[2.5, 387.5], [4.5, 45]]],
    ];

    foreach ($blocks as $position => $block) {
        $quotation = SupplierEvaluationQuotation::factory()->create([
            'supplier_evaluation_id' => $evaluation->getKey(),
            'supplier_name' => $block['supplier_name'],
            'payment_terms' => $block['payment_terms'],
            'total_amount' => $block['total'],
            'position' => $position,
        ]);

        foreach ($block['cells'] as $lineIndex => [$unitPrice, $lineTotal]) {
            SupplierEvaluationPrice::factory()->create([
                'supplier_evaluation_id' => $evaluation->getKey(),
                'supplier_evaluation_quotation_id' => $quotation->getKey(),
                'supplier_evaluation_line_id' => $lineIds[$lineIndex],
                'unit_price' => $unitPrice,
                'line_total' => $lineTotal,
            ]);
        }
    }

    $evaluation->update([
        'recommended_quotation_id' => $evaluation->quotations()->first()->getKey(),
        'awarded_total' => 418.9,
    ]);

    return $evaluation->refresh();
}

it('requires authentication for the print sheet', function () {
    $evaluation = printableSupplierEvaluationSheet();

    $this->getJson("/api/v1/procurement/supplier-evaluations/{$evaluation->getKey()}/print")
        ->assertStatus(401);
});

it('prints the price comparison as A4 landscape with letterhead and matrix', function () {
    $evaluation = printableSupplierEvaluationSheet();

    Pdf::fake();

    $this->actingAs($this->admin, 'sanctum')
        ->get("/api/v1/procurement/supplier-evaluations/{$evaluation->getKey()}/print")
        ->assertOk();

    $code = $evaluation->code;
    Pdf::assertRespondedWithPdf(fn (PdfBuilder $pdf) => $pdf->viewName === 'procurement::print.supplier-evaluation');
    Pdf::assertRespondedWithPdf(fn (PdfBuilder $pdf) => $pdf->downloadName === $code.'-supplier-evaluation.pdf');
    Pdf::assertRespondedWithPdf(fn (PdfBuilder $pdf) => $pdf->format === 'a4'
        && $pdf->orientation === 'Landscape'
        && $pdf->margins == ['top' => 8, 'right' => 8, 'bottom' => 8, 'left' => 8, 'unit' => 'mm']);
    Pdf::assertRespondedWithPdf(function (PdfBuilder $pdf) use ($code) {
        $html = $pdf->getHtml();

        return str_contains($html, 'Hitachi Elevator (Cambodia) Co., Ltd.')
            && str_contains($html, 'VengSreng Street')
            && str_contains($html, 'Supplier Selection - PRICE COMPARISON for APPROVAL')
            && str_contains($html, $code)
            && str_contains($html, 'Subject :')
            && str_contains($html, 'All Side')
            && str_contains($html, 'Date: '.PrintFormatter::dateOnly('2026-12-02'))
            && str_contains($html, 'Printer cartridge')
            && str_contains($html, 'A4 paper')
            // Group heading in row 1, the vendor's own name + Price below it.
            && str_contains($html, 'Supplier A')
            && str_contains($html, 'Supplier B')
            && str_contains($html, 'Alpha Trading')
            && str_contains($html, 'Beta Supply')
            && str_contains($html, 'Price')
            && str_contains($html, 'Payment Terms')
            && str_contains($html, 'Noted:')
            && str_contains($html, 'Cheapest quote recommended.')
            && str_contains($html, 'F-PM06-03-05')
            // print.css defaults the shared sheet to A4 portrait; this sheet
            // restates the page rule, otherwise the matrix prints portrait.
            && str_contains($html, 'size: A4 landscape');
    });
});

it('renders the full cell expression and both supplier totals from the stored cells', function () {
    $evaluation = printableSupplierEvaluationSheet();

    Pdf::fake();

    $this->actingAs($this->admin, 'sanctum')
        ->get("/api/v1/procurement/supplier-evaluations/{$evaluation->getKey()}/print")
        ->assertOk();

    Pdf::assertRespondedWithPdf(function (PdfBuilder $pdf) {
        $html = $pdf->getHtml();

        // Full expression on every cell — including the qty-10 row — plus
        // each narrow cell's derived line total and both block totals.
        return str_contains($html, '(1 Unit 2.38$) 155 Unit *2.38$=368.9$')
            && str_contains($html, '(1 Unit 5$) 10 Unit *5$=50$')
            && str_contains($html, '(1 Unit 2.5$) 155 Unit *2.5$=387.5$')
            && str_contains($html, PrintFormatter::money(418.9))
            && str_contains($html, PrintFormatter::money(432.5))
            && str_contains($html, 'By cash')
            && str_contains($html, '30 days after delivery');
    });
});

it('prints the hand-typed wide cell verbatim with the new Line Total column', function () {
    $evaluation = printableSupplierEvaluationSheet();
    $typed = '155 x 2.38 USD = 368.90 (hand written)';

    SupplierEvaluationPrice::query()
        ->where('supplier_evaluation_id', $evaluation->getKey())
        ->orderBy('id')
        ->first()
        ->update(['expression' => $typed]);

    Pdf::fake();

    $this->actingAs($this->admin, 'sanctum')
        ->get("/api/v1/procurement/supplier-evaluations/{$evaluation->getKey()}/print")
        ->assertOk();

    Pdf::assertRespondedWithPdf(function (PdfBuilder $pdf) use ($typed) {
        $html = $pdf->getHtml();

        return str_contains($html, $typed)
            // The typed cell replaced the derived formula for that cell only.
            && ! str_contains($html, '(1 Unit 2.38$) 155 Unit *2.38$=368.9$')
            && str_contains($html, 'Line Total')
            && str_contains($html, PrintFormatter::money(368.9));
    });
});

it('tints the winning supplier cells so the award is visible per item', function () {
    $evaluation = printableSupplierEvaluationSheet();

    SupplierEvaluationPrice::query()
        ->where('supplier_evaluation_id', $evaluation->getKey())
        ->where('unit_price', 2.38)
        ->update(['is_winner' => true]);

    Pdf::fake();

    $this->actingAs($this->admin, 'sanctum')
        ->get("/api/v1/procurement/supplier-evaluations/{$evaluation->getKey()}/print")
        ->assertOk();

    Pdf::assertRespondedWithPdf(function (PdfBuilder $pdf) {
        $html = $pdf->getHtml();

        // Alpha's cartridge cell only: its three tds (expression, price,
        // line total) carry the tint, no other row does.
        return str_contains($html, 'bg-green-600/10')
            && substr_count($html, 'bg-green-600/10') === 3;
    });
});

it('prints four blank signature boxes with the form positions and no invented signer', function () {
    $evaluation = printableSupplierEvaluationSheet();

    Pdf::fake();

    $this->actingAs($this->admin, 'sanctum')
        ->get("/api/v1/procurement/supplier-evaluations/{$evaluation->getKey()}/print")
        ->assertOk();

    Pdf::assertRespondedWithPdf(function (PdfBuilder $pdf) {
        $html = $pdf->getHtml();

        // Same box the requisition form uses: four boxes, one Date strip
        // each, form positions pre-filled, no name until someone signs.
        return str_contains($html, 'Prepare by')
            && str_contains($html, 'Check by')
            && str_contains($html, 'Certify by')
            && str_contains($html, 'Approve by')
            && str_contains($html, 'Procurement TeamLeader')
            // Blade escapes the ampersand in the form's department title.
            && str_contains($html, htmlspecialchars('HR & IT Department Manager'))
            && str_contains($html, 'General Manager')
            && str_contains($html, 'Managing Director')
            && substr_count($html, 'shrink-0">Date:</span>') === 4
            && substr_count($html, 'class="print-signature__pending"') === 0
            // Exactly one data-URI: the stylesheet's own asset — no box has
            // been signed yet.
            && substr_count($html, 'data:image/png;base64,') === 1;
    });
});

it('watermarks a draft sheet as not official', function () {
    $evaluation = printableSupplierEvaluationSheet();

    Pdf::fake();

    $this->actingAs($this->admin, 'sanctum')
        ->get("/api/v1/procurement/supplier-evaluations/{$evaluation->getKey()}/print")
        ->assertOk();

    Pdf::assertRespondedWithPdf(function (PdfBuilder $pdf) {
        $html = $pdf->getHtml();

        return str_contains($html, 'print-watermark')
            && str_contains($html, 'DRAFT')
            && str_contains($html, 'NOT OFFICIAL');
    });
});

it('omits the watermark once the evaluation is approved', function () {
    $evaluation = printableSupplierEvaluationSheet(['status' => SupplierEvaluation::STATUS_APPROVED]);

    Pdf::fake();

    $this->actingAs($this->admin, 'sanctum')
        ->get("/api/v1/procurement/supplier-evaluations/{$evaluation->getKey()}/print")
        ->assertOk();

    Pdf::assertRespondedWithPdf(fn (PdfBuilder $pdf) => ! str_contains($pdf->getHtml(), 'class="print-watermark"'));
});

it('lets staff print because printing follows the view permission', function () {
    $evaluation = printableSupplierEvaluationSheet();

    Pdf::fake();

    $this->actingAs($this->staff, 'sanctum')
        ->get("/api/v1/procurement/supplier-evaluations/{$evaluation->getKey()}/print")
        ->assertOk();

    Pdf::assertRespondedWithPdf(fn (PdfBuilder $pdf) => $pdf->viewName === 'procurement::print.supplier-evaluation');
});

it('forbids a user without the read permission from printing', function () {
    $evaluation = printableSupplierEvaluationSheet();
    $guest = User::factory()->create(['is_active' => true]);

    Pdf::fake();

    $this->actingAs($guest, 'sanctum')
        ->get("/api/v1/procurement/supplier-evaluations/{$evaluation->getKey()}/print")
        ->assertStatus(403);
});

it('returns 404 for a missing print sheet', function () {
    Pdf::fake();

    $this->actingAs($this->admin, 'sanctum')
        ->get('/api/v1/procurement/supplier-evaluations/'.Str::ulid().'/print')
        ->assertNotFound();
});
