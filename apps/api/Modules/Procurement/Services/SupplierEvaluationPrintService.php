<?php

namespace Modules\Procurement\Services;

use App\Services\PrintSignatureService;
use App\Support\DataUri;
use App\Support\PrintFormatter;
use App\Support\PrintPageFooter;
use App\Support\PrintStylesheet;
use App\Support\PrintWatermark;
use Modules\Procurement\Models\SupplierEvaluation;
use Spatie\LaravelPdf\Facades\Pdf;
use Spatie\LaravelPdf\PdfBuilder;

/**
 * Context and response for the F-PM06-03-05 supplier price-comparison sheet
 * (A4 landscape). Every number on it is derived from the stored cells — the
 * per-cell expression, each supplier block's Total Amount and the Noted line
 * are computed once, here, so the printed document can never disagree with
 * what the approval engine amount says.
 *
 * The signature block is the same one the requisition form uses: the newest
 * approval round's print-visible steps, falling back to the form's four blank
 * boxes (roles from config/print.php) for a document that never entered
 * review — names stay empty, nothing is invented.
 */
class SupplierEvaluationPrintService
{
    public function __construct(private readonly PrintSignatureService $signatures) {}

    public function forSupplierEvaluation(SupplierEvaluation $supplierEvaluation): PdfBuilder
    {
        $supplierEvaluation->load([
            'lines' => fn ($query) => $query->orderBy('position'),
            'quotations' => fn ($query) => $query->orderBy('position')->with([
                'prices' => fn ($prices) => $prices->orderBy('supplier_evaluation_line_id'),
            ]),
        ]);

        $lines = $supplierEvaluation->lines->map(fn ($line): array => [
            'uid' => (string) $line->getKey(),
            'description' => $line->description,
            'qty' => (float) $line->qty,
            'remark' => $line->remark,
        ])->values()->all();

        /** @var list<array<string, mixed>> $panels */
        $panels = $supplierEvaluation->quotations->map(function ($quotation) use ($lines): array {
            $prices = $quotation->prices->keyBy(
                fn ($price): string => (string) $price->supplier_evaluation_line_id,
            );

            $cells = [];

            foreach ($lines as $line) {
                $price = $prices->get($line['uid']);
                $unitPrice = $price !== null ? (float) $price->unit_price : null;
                $lineTotal = $price !== null ? (float) $price->line_total : null;

                $cells[$line['uid']] = [
                    'expression' => $unitPrice === null
                        ? null
                        : $this->expression($line['qty'], $unitPrice, $lineTotal ?? 0.0),
                    'lineTotal' => $lineTotal,
                ];
            }

            return [
                'supplierName' => $quotation->supplier_name,
                'paymentTerms' => $quotation->payment_terms,
                'totalAmount' => (float) $quotation->total_amount,
                'cells' => $cells,
            ];
        })->values()->all();

        $pdf = Pdf::view('procurement::print.supplier-evaluation', [
            'css' => PrintStylesheet::load(),
            'logo' => DataUri::fromPublic((string) config('print.logo')),
            'watermark' => PrintWatermark::for($supplierEvaluation->status),
            'company' => (string) config('print.company_name'),
            'companyKh' => (string) config('print.company_name_kh'),
            'addressLines' => (array) config('print.address_lines'),
            'tel' => (string) config('print.tel'),
            'formNumber' => (string) (config('print.documents.supplier_evaluation.form_number') ?: config('print.form_number')),
            'title' => (string) config('print.documents.supplier_evaluation.title'),
            'titleKh' => (string) config('print.documents.supplier_evaluation.title_kh'),
            'supplierEvaluation' => [
                'code' => $supplierEvaluation->code,
                'subject' => $supplierEvaluation->subject,
                'evaluationDate' => PrintFormatter::dateOnly($supplierEvaluation->evaluation_date?->format('Y-m-d')),
                'note' => (string) ($supplierEvaluation->note ?? ''),
            ],
            'lines' => $lines,
            'quotations' => $panels,
            'columns' => $this->signatureColumns($supplierEvaluation),
        ])
            ->format('a4')
            ->landscape()
            ->margins(8, 8, 8, 8, 'mm')
            ->cache()
            ->name($supplierEvaluation->code.'-supplier-evaluation.pdf');

        PrintPageFooter::attach($pdf);

        return $pdf;
    }

    /**
     * The wide cell of the matrix: `(1 Unit 2.38$) 155 Unit *2.38$=368.28$`.
     * Always the full expression, including qty-1 rows — one rule, no branch.
     */
    private function expression(float $qty, float $unitPrice, float $lineTotal): string
    {
        $unit = PrintFormatter::numeric($unitPrice);

        return sprintf(
            '(1 Unit %1$s$) %2$s Unit *%1$s$=%3$s$',
            $unit,
            PrintFormatter::numeric($qty),
            PrintFormatter::numeric($lineTotal),
        );
    }

    /**
     * The newest approval round's print-visible steps; a document that never
     * entered review keeps the form's four blank boxes with their positions —
     * no name is ever invented for a box nobody has signed.
     *
     * @return list<array{key: string, title: string, titleKh: ?string, name: string, position: string, date: string, signature: ?string, pending: bool}>
     */
    private function signatureColumns(SupplierEvaluation $supplierEvaluation): array
    {
        $columns = $this->signatures->forSubject('supplier_evaluation', (string) $supplierEvaluation->getKey());

        if ($columns !== []) {
            return $columns;
        }

        $roles = (array) config('print.documents.supplier_evaluation.signature_roles', []);

        return array_map(
            fn (array $role): array => [
                'key' => (string) ($role['key'] ?? ''),
                'title' => (string) ($role['title'] ?? ''),
                'titleKh' => null,
                'name' => '',
                'position' => (string) ($role['position'] ?? ''),
                'date' => '',
                'signature' => null,
                'pending' => false,
            ],
            array_values($roles),
        );
    }
}
