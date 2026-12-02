<?php

namespace Modules\Procurement\Services;

use App\Services\PrintSignatureService;
use App\Support\DataUri;
use App\Support\PrintFormatter;
use App\Support\PrintPageFooter;
use App\Support\PrintStylesheet;
use App\Support\PrintWatermark;
use Modules\Procurement\Models\PurchaseRequest;
use Spatie\LaravelPdf\Facades\Pdf;
use Spatie\LaravelPdf\PdfBuilder;

/**
 * Context and response for the HEC Purchase Requisition Form sheet — the
 * official A4 **portrait** document previewed by the web's shared print
 * dialog (`usePrintPreview`). Letterhead, form number and titles come from
 * config/print.php (nothing user-facing is hardcoded in Blade), so a Khmer
 * correction or a brand change is an env edit.
 *
 * The signature block is driven by `PrintSignatureService` — one column per
 * print-visible step of the document's newest approval round. A document
 * without a round falls back to the form's four blank boxes with the
 * requestor filled from the document itself.
 */
class PurchaseRequestPrintService
{
    public function __construct(private readonly PrintSignatureService $signatures) {}

    public function forPurchaseRequest(PurchaseRequest $purchaseRequest): PdfBuilder
    {
        $purchaseRequest->load([
            'lines' => fn ($query) => $query->orderBy('position'),
            'requester:id,name',
            'creator:id,name',
        ]);

        $pdf = Pdf::view('procurement::print.purchase-request', [
            'css' => PrintStylesheet::load(),
            'logo' => DataUri::fromPublic((string) config('print.logo')),
            'watermark' => PrintWatermark::for($purchaseRequest->status),
            'company' => (string) config('print.company_name'),
            'companyKh' => (string) config('print.company_name_kh'),
            'addressLines' => (array) config('print.address_lines'),
            'tel' => (string) config('print.tel'),
            'formNumber' => (string) (config('print.documents.purchase_request.form_number') ?: config('print.form_number')),
            'title' => (string) config('print.documents.purchase_request.title'),
            'titleKh' => (string) config('print.documents.purchase_request.title_kh'),
            'purchaseRequest' => [
                'code' => $purchaseRequest->code,
                'prDate' => PrintFormatter::dateOnly($purchaseRequest->pr_date?->format('Y-m-d')),
                'vendorSubCon' => $purchaseRequest->vendor_type === PurchaseRequest::VENDOR_SUB_CON,
                'vendorGeneral' => $purchaseRequest->vendor_type === PurchaseRequest::VENDOR_GENERAL,
                'deliveryDate' => PrintFormatter::dateOnly($purchaseRequest->delivery_date?->format('Y-m-d')),
                'deliveryPlace' => $purchaseRequest->delivery_place,
                'projectName' => $purchaseRequest->project_name,
                'requestorName' => $purchaseRequest->requester?->name ?? $purchaseRequest->creator?->name,
                'department' => [
                    PurchaseRequest::DEPARTMENT_MANAGE => $purchaseRequest->department === PurchaseRequest::DEPARTMENT_MANAGE,
                    PurchaseRequest::DEPARTMENT_SERVICE => $purchaseRequest->department === PurchaseRequest::DEPARTMENT_SERVICE,
                    PurchaseRequest::DEPARTMENT_INSTALL => $purchaseRequest->department === PurchaseRequest::DEPARTMENT_INSTALL,
                    PurchaseRequest::DEPARTMENT_SALE => $purchaseRequest->department === PurchaseRequest::DEPARTMENT_SALE,
                ],
                'includingVat' => (bool) $purchaseRequest->including_vat,
                'totalParts' => PrintFormatter::moneyParts((float) $purchaseRequest->total_amount, 'USD'),
                'remark' => $purchaseRequest->remark ?? '',
                'lines' => $purchaseRequest->lines->map(fn ($line): array => [
                    'code' => $line->code,
                    'description' => $line->description,
                    'uom' => $line->uom,
                    'currency' => $line->currency,
                    'qty' => (float) $line->qty,
                    'priceParts' => PrintFormatter::moneyParts((float) $line->price_unit, (string) $line->currency),
                    'amountParts' => PrintFormatter::moneyParts((float) $line->amount, (string) $line->currency),
                ])->all(),
            ],
            'departmentOptions' => [
                ['key' => PurchaseRequest::DEPARTMENT_MANAGE, 'label' => 'Manage', 'labelKh' => 'គ្រប់គ្រង'],
                ['key' => PurchaseRequest::DEPARTMENT_SERVICE, 'label' => 'Service', 'labelKh' => 'សេវា'],
                ['key' => PurchaseRequest::DEPARTMENT_INSTALL, 'label' => 'Install', 'labelKh' => 'ដំឡើង'],
                ['key' => PurchaseRequest::DEPARTMENT_SALE, 'label' => 'Sale', 'labelKh' => 'លក់'],
            ],
            'columns' => $this->signatureColumns($purchaseRequest),
        ])
            ->format('a4')
            ->portrait()
            ->margins(8, 8, 8, 8, 'mm')
            ->cache()
            ->name($purchaseRequest->code.'-purchase-request.pdf');

        PrintPageFooter::attach($pdf);

        return $pdf;
    }

    /**
     * The newest approval round's print-visible steps; a document that never
     * entered review keeps the form's four boxes with the requestor filled
     * from the document itself — nothing on the sheet is invented data.
     *
     * @return list<array{key: string, title: string, titleKh: ?string, name: string, position: string, date: string, signature: ?string, pending: bool}>
     */
    private function signatureColumns(PurchaseRequest $purchaseRequest): array
    {
        $columns = $this->signatures->forSubject('purchase_request', (string) $purchaseRequest->getKey());

        if ($columns !== []) {
            return $columns;
        }

        $requestor = $this->blankColumn('requestor', 'Requestor', 'អ្នកសុំ');
        $requestor['name'] = (string) ($purchaseRequest->requester?->name ?? $purchaseRequest->creator?->name ?? '');
        $requestor['date'] = PrintFormatter::dateOnly($purchaseRequest->created_at?->format('Y-m-d H:i'));

        return [
            $requestor,
            $this->blankColumn('department_leader', 'Department Leader', 'ប្រធានផ្នែក'),
            $this->blankColumn('procurement', 'Procurement Dept.', 'នាយកដ្ឋានផ្គត់ផ្គង់'),
            $this->blankColumn('approval', 'Approval', 'យល់ព្រម'),
        ];
    }

    /**
     * @return array{key: string, title: string, titleKh: ?string, name: string, position: string, date: string, signature: ?string, pending: bool}
     */
    private function blankColumn(string $key, string $title, string $titleKh): array
    {
        return [
            'key' => $key,
            'title' => $title,
            'titleKh' => $titleKh,
            'name' => '',
            'position' => '',
            'date' => '',
            'signature' => null,
            'pending' => false,
        ];
    }
}
