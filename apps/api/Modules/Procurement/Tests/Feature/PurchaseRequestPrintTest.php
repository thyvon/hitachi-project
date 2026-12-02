<?php

use App\Models\User;
use Modules\Procurement\Models\PurchaseRequest;
use Modules\Procurement\Models\PurchaseRequestLine;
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
    ];

    foreach ($this->permissions as $permission) {
        Permission::findOrCreate($permission, 'sanctum');
    }

    // Deterministic name: the sheet prints it verbatim (requestor meta row
    // and signature box), so a faker name with HTML-escapable characters
    // would make contains() assertions flaky.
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
    $this->staff->givePermissionTo('purchase-requests.view');
});

/** A printable request with one line — unique name (Pest shares globals). */
function printablePurchaseRequestSheet(array $overrides = []): PurchaseRequest
{
    $purchaseRequest = PurchaseRequest::factory()->create(array_merge([
        'created_by' => test()->admin->getKey(),
        'requested_by' => test()->admin->getKey(),
        'total_amount' => 220,
    ], $overrides));

    PurchaseRequestLine::factory()->create([
        'purchase_request_id' => $purchaseRequest->getKey(),
        'position' => 0,
        'code' => 'ITEM-01',
        'description' => 'A4 Paper',
        'uom' => 'Box',
        'currency' => 'USD',
        'qty' => 2,
        'price_unit' => 110,
        'amount' => 220,
    ]);

    return $purchaseRequest->refresh();
}

it('requires authentication for the print sheet', function () {
    $purchaseRequest = printablePurchaseRequestSheet();

    $this->getJson("/api/v1/procurement/purchase-requests/{$purchaseRequest->getKey()}/print")
        ->assertStatus(401);
});

it('prints the requisition form as A4 portrait with letterhead and line grid', function () {
    $purchaseRequest = printablePurchaseRequestSheet();

    Pdf::fake();

    $this->actingAs($this->admin, 'sanctum')
        ->get("/api/v1/procurement/purchase-requests/{$purchaseRequest->getKey()}/print")
        ->assertOk();

    $code = $purchaseRequest->code;
    Pdf::assertRespondedWithPdf(fn (PdfBuilder $pdf) => $pdf->viewName === 'procurement::print.purchase-request');
    Pdf::assertRespondedWithPdf(fn (PdfBuilder $pdf) => $pdf->downloadName === $code.'-purchase-request.pdf');
    Pdf::assertRespondedWithPdf(fn (PdfBuilder $pdf) => $pdf->format === 'a4'
        && $pdf->orientation === 'Portrait'
        && $pdf->margins == ['top' => 8, 'right' => 8, 'bottom' => 8, 'left' => 8, 'unit' => 'mm']);
    Pdf::assertRespondedWithPdf(function (PdfBuilder $pdf) use ($code) {
        $html = $pdf->getHtml();

        // Letterhead + dynamic titles: brand block and document title come
        // from config/print.php, never from the template.
        return str_contains($html, 'Hitachi Elevator (Cambodia) Co., Ltd.')
            && str_contains($html, 'VengSreng Street')
            && str_contains($html, 'Tel: +855-23-231-229')
            && str_contains($html, 'Hitachi Elevator (Cambodia) Co., Ltd. · HEC Purchase Requisition Form · '.$code)
            && str_contains($html, 'HEC Purchase Requisition Form')
            && str_contains($html, config('print.documents.purchase_request.title_kh'))
            && str_contains($html, 'លេខសំណើ / PR No. : '.$code)
            && str_contains($html, 'ថ្ងៃទី / Date : '.now()->format('M d, Y'))
            && str_contains($html, 'F-PM06-01-02')
            && str_contains($html, 'A4 Paper')
            // QTY cell carries the UoM inline (`2 Box`), not as its own column.
            && str_contains($html, '2 Box')
            && str_contains($html, 'TOTAL AMOUNT')
            && str_contains($html, 'Including VAT');
    });
});

it('always pads the line grid to eleven numbered rows with the three checked boxes', function () {
    $purchaseRequest = printablePurchaseRequestSheet();

    Pdf::fake();

    $this->actingAs($this->admin, 'sanctum')
        ->get("/api/v1/procurement/purchase-requests/{$purchaseRequest->getKey()}/print")
        ->assertOk();

    Pdf::assertRespondedWithPdf(function (PdfBuilder $pdf) {
        $html = $pdf->getHtml();

        // 1 real line → 11 numbered rows total; factory defaults print
        // General, Sale and No (VAT) checked — the sample form's states.
        return substr_count($html, 'data-line-row') === 11
            && substr_count($html, 'is-checked') === 3
            && substr_count($html, 'print-checkbox') === 8
            && str_contains($html, 'Sub-Con')
            && str_contains($html, 'General')
            && str_contains($html, 'Sale')
            && str_contains($html, 'Remark (ចំណាំ) :')
            && ! str_contains($html, 'Remark (ចំណាំ) : ....');
    });
});

it('fills the Requestor box and keeps the other three signature boxes blank', function () {
    $purchaseRequest = printablePurchaseRequestSheet();

    Pdf::fake();

    $this->actingAs($this->admin, 'sanctum')
        ->get("/api/v1/procurement/purchase-requests/{$purchaseRequest->getKey()}/print")
        ->assertOk();

    Pdf::assertRespondedWithPdf(function (PdfBuilder $pdf) {
        $html = $pdf->getHtml();

        // Four bilingual boxes, the document's own requestor under Requestor
        // with its date, blank ruled Date lines for the three columns nobody
        // has signed — never invented sample names.
        return str_contains($html, 'Requestor')
            && str_contains($html, 'អ្នកសុំ')
            && str_contains($html, 'Department Leader')
            && str_contains($html, 'ប្រធានផ្នែក')
            && str_contains($html, 'Procurement Dept.')
            && str_contains($html, 'នាយកដ្ឋានផ្គត់ផ្គង់')
            && str_contains($html, 'Approval')
            && str_contains($html, 'យល់ព្រម')
            && str_contains($html, 'Sreynich')
            && substr_count($html, 'shrink-0">Date:</span>') === 4
            && substr_count($html, 'class="print-signature__pending"') === 0
            && substr_count($html, 'data:image/png;base64,') === 1;
    });
});

it('watermarks a draft and a cancelled sheet as not official', function () {
    $draft = printablePurchaseRequestSheet();
    $cancelled = printablePurchaseRequestSheet(['status' => PurchaseRequest::STATUS_CANCELLED]);

    Pdf::fake();

    $this->actingAs($this->admin, 'sanctum')
        ->get("/api/v1/procurement/purchase-requests/{$draft->getKey()}/print")
        ->assertOk();

    Pdf::assertRespondedWithPdf(function (PdfBuilder $pdf) {
        $html = $pdf->getHtml();

        return str_contains($html, 'print-watermark')
            && str_contains($html, 'DRAFT')
            && str_contains($html, 'NOT OFFICIAL');
    });

    Pdf::fake();

    $this->actingAs($this->admin, 'sanctum')
        ->get("/api/v1/procurement/purchase-requests/{$cancelled->getKey()}/print")
        ->assertOk();

    Pdf::assertRespondedWithPdf(fn (PdfBuilder $pdf) => str_contains($pdf->getHtml(), 'CANCELLED')
        && str_contains($pdf->getHtml(), 'បានលុបចោល'));
});

it('omits the watermark once the document is finally approved', function () {
    $approved = printablePurchaseRequestSheet(['status' => PurchaseRequest::STATUS_APPROVED]);

    Pdf::fake();

    $this->actingAs($this->admin, 'sanctum')
        ->get("/api/v1/procurement/purchase-requests/{$approved->getKey()}/print")
        ->assertOk();

    Pdf::assertRespondedWithPdf(fn (PdfBuilder $pdf) => ! str_contains($pdf->getHtml(), 'class="print-watermark"'));
});

it('lets staff print because printing follows the view permission', function () {
    $purchaseRequest = printablePurchaseRequestSheet();

    Pdf::fake();

    $this->actingAs($this->staff, 'sanctum')
        ->get("/api/v1/procurement/purchase-requests/{$purchaseRequest->getKey()}/print")
        ->assertOk();

    Pdf::assertRespondedWithPdf(fn (PdfBuilder $pdf) => $pdf->viewName === 'procurement::print.purchase-request');
});

it('forbids a user without the read permission from printing', function () {
    $purchaseRequest = printablePurchaseRequestSheet();
    $guest = User::factory()->create(['is_active' => true]);

    Pdf::fake();

    $this->actingAs($guest, 'sanctum')
        ->get("/api/v1/procurement/purchase-requests/{$purchaseRequest->getKey()}/print")
        ->assertStatus(403);
});
