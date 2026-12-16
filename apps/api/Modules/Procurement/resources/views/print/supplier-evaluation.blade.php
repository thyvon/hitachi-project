@use(App\Support\PrintFormatter)

@extends('print.layout')

{{-- Titles, branding and the form number are view data (config/print.php) —
     Hitachi renames the document or corrects a control number without
     touching this file. --}}
@section('title', $title.' · '.$supplierEvaluation['code'])

{{-- print.css carries the shared sheet's `A4 portrait` default (the
     requisition form's page). This matrix is wider than it is tall, so the
     page rule is restated here — a later `@page` of the same specificity
     wins, and the renderer follows it even though PdfBuilder::landscape()
     already asks for landscape. --}}
@section('page-css')
    <style>
        @page {
            size: A4 landscape;
            margin: 8mm;
        }
    </style>
@endsection

@php
    $head = 'border border-border bg-muted/60 px-2 py-1 text-center text-xs font-medium align-middle';
    $cell = 'border border-border p-1 align-middle text-xs';
    // Item rows run one step smaller than the header/totals rows so a wide
    // matrix stays on one page.
    $lineCell = 'border border-border p-0.5 align-middle text-xs';
    // Fixed three columns plus one block per supplier plus Remark: the
    // supplier columns share whatever width is left, so up to four blocks
    // still fit A4 landscape.
    $supplierCount = max(count($quotations), 1);
    // Three cells per block now — the hand-typed wide cell, the unit price
    // and the derived line total — sharing whatever width is left after the
    // fixed columns, so up to four blocks still fit A4 landscape.
    $nameWidth = $supplierCount <= 2 ? 43 : ($supplierCount <= 3 ? 28 : 20);
    $priceWidth = $supplierCount <= 2 ? 19 : ($supplierCount <= 3 ? 13 : 10);
    $lineTotalWidth = $priceWidth;
    $span = 3;
    $leading = 3;
    $colCount = $leading + ($supplierCount * $span) + 1;
@endphp

@section('content')
<div class="flex min-h-[186mm] flex-col gap-2 text-sm text-foreground">

    {{-- Letterhead: company block left, logo right — same block the
         requisition form prints. --}}
    <header class="flex items-start justify-between gap-6 border-b border-border pb-1">
        <div class="min-w-0 leading-snug">
            <p class="font-muol">{{ $companyKh }}</p>
            <p class="font-bold">{{ $company }}</p>
            @foreach($addressLines as $addressLine)
                <p>{{ $addressLine }}</p>
            @endforeach
            <p>Tel: {{ $tel }}</p>
        </div>
        <div class="flex shrink-0 flex-col items-end gap-1 text-right leading-snug">
            <x-print.logo :src="$logo" />
            <p class="font-bold">{{ $supplierEvaluation['code'] }}</p>
        </div>
    </header>

    <div class="py-0.5 text-center">
        <h1>
            @if($titleKh !== '')
                <span class="block font-muol">{{ $titleKh }}</span>
            @endif
            <span class="block text-lg font-bold tracking-tight">{{ $title }}</span>
        </h1>
    </div>

    <div class="flex items-start justify-between gap-4">
        <div>
            <span class="font-semibold">Subject :</span>
            {{ PrintFormatter::orDash($supplierEvaluation['subject']) }}
        </div>
        <div>Date: {{ $supplierEvaluation['evaluationDate'] }}</div>
    </div>

    <div class="min-w-0">
        <table class="w-full table-fixed border-collapse text-sm">
            <colgroup>
                <col style="width: 10mm">
                <col style="width: 55mm">
                <col style="width: 14mm">
                @foreach($quotations as $panel)
                    <col style="width: {{ $nameWidth }}mm">
                    <col style="width: {{ $priceWidth }}mm">
                    <col style="width: {{ $lineTotalWidth }}mm">
                @endforeach
                <col style="width: 40mm">
            </colgroup>
            <thead>
                <tr>
                    <th class="{{ $head }}" rowspan="2">No.</th>
                    <th class="{{ $head }}" rowspan="2">Description</th>
                    <th class="{{ $head }}" rowspan="2">Qty</th>
                    @foreach($quotations as $panel)
                        {{-- The sheet's group heading: Supplier A, Supplier B …
                             by column position, never a stored field. --}}
                        <th class="{{ $head }}" colspan="{{ $span }}">Supplier {{ chr(65 + $loop->index) }}</th>
                    @endforeach
                    <th class="{{ $head }}" rowspan="2">Remark</th>
                </tr>
                <tr>
                    @foreach($quotations as $panel)
                        {{-- procurement-system prints the supplier name bold while
                             its column headers stay medium ($head). --}}
                        <th class="{{ $head }} font-bold">{{ PrintFormatter::orDash($panel['supplierName']) }}</th>
                        <th class="{{ $head }}">Price</th>
                        <th class="{{ $head }}">Line Total</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach($lines as $lineIndex => $line)
                    <tr>
                        <td class="{{ $lineCell }} text-center text-muted-foreground">{{ $lineIndex + 1 }}</td>
                        <td class="{{ $lineCell }}">
                            <div class="min-h-4 whitespace-pre-wrap break-words">{{ PrintFormatter::orDash($line['description']) }}</div>
                        </td>
                        <td class="{{ $lineCell }} text-center tabular-nums">{{ PrintFormatter::numeric($line['qty']) }}</td>
                        @foreach($quotations as $panel)
                            @php($cellData = $panel['cells'][$line['uid']] ?? null)
                            {{-- The winning supplier's three cells are tinted
                                 so the reader sees the award per item without
                                 reading a second table. --}}
                            @php($winnerClass = ($cellData['isWinner'] ?? false) ? ' bg-green-600/10' : '')
                            <td class="{{ $lineCell }}{{ $winnerClass }}">
                                <div class="min-h-4 whitespace-pre-wrap break-words">{{ $cellData['expression'] ?? '—' }}</div>
                            </td>
                            <td class="{{ $lineCell }}{{ $winnerClass }} text-right tabular-nums">
                                @if(($cellData['unitPrice'] ?? null) !== null)
                                    {{ PrintFormatter::numeric($cellData['unitPrice']) }}
                                @else
                                    —
                                @endif
                            </td>
                            <td class="{{ $lineCell }}{{ $winnerClass }} text-right tabular-nums">
                                @if(($cellData['lineTotal'] ?? null) !== null)
                                    {{ PrintFormatter::money($cellData['lineTotal'], 'USD') }}
                                @else
                                    —
                                @endif
                            </td>
                        @endforeach
                        <td class="{{ $lineCell }}">
                            <div class="min-h-4 break-words">{{ PrintFormatter::orDash($line['remark']) }}</div>
                        </td>
                    </tr>
                @endforeach

                {{-- Closing spacer: the official form leaves one empty row
                     between the items and the totals. --}}
                <tr>
                    <td class="{{ $lineCell }}" colspan="{{ $colCount }}">&nbsp;</td>
                </tr>

                <tr class="border-t-2 border-border">
                    <td class="{{ $cell }} bg-muted/20 text-right font-bold" colspan="{{ $leading }}">
                        <div class="pr-2">Total Amount</div>
                    </td>
                    @foreach($quotations as $panel)
                        <td class="{{ $cell }} text-right font-bold tabular-nums" colspan="{{ $span }}">
                            {{ PrintFormatter::money($panel['totalAmount'], 'USD') }}
                        </td>
                    @endforeach
                    <td class="{{ $cell }}"></td>
                </tr>

                <tr>
                    <td class="{{ $cell }} bg-muted/20 text-right font-bold" colspan="{{ $leading }}">
                        <div class="pr-2">Payment Terms</div>
                    </td>
                    @foreach($quotations as $panel)
                        <td class="{{ $cell }} text-center font-bold" colspan="{{ $span }}">
                            {{ PrintFormatter::orDash($panel['paymentTerms']) }}
                        </td>
                    @endforeach
                    <td class="{{ $cell }}"></td>
                </tr>
            </tbody>
        </table>
    </div>

    @if($supplierEvaluation['note'] !== '')
        <div class="border border-border px-2 py-1.5">
            <span class="font-semibold">Noted:</span>
            {{ $supplierEvaluation['note'] }}
        </div>
    @endif

    {{-- mt-auto: the signature block sits on the sheet's bottom edge
         however long the matrix is. --}}
    <div class="mt-auto">
        <x-print.signatures :columns="$columns" />
    </div>

    <div class="flex justify-end pt-1 text-xs">{{ $formNumber }}</div>
</div>
@endsection
