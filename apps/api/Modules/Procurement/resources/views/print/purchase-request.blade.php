@use(App\Support\PrintFormatter)

@extends('print.layout')

{{-- Titles and branding are view data (config/print.php) — Hitachi renames a
     document or corrects a Khmer string without touching this file. --}}
@section('title', $company.' · '.$title.' · '.$purchaseRequest['code'])

@php
    // The official form always prints its full line grid: the request's own
    // rows first, then blank numbered rows so the sheet keeps its one-page
    // shape (11 lines on the F-PM06-01-02 template).
    $lineRows = array_pad($purchaseRequest['lines'], 11, null);
    $department = $purchaseRequest['department'];
@endphp

@section('content')
{{-- pt-1: Muol Light's tall ornaments overflow the line box; a hair of room
     keeps them off the page's top margin without a bulky gap. --}}
<div class="flex min-h-[277mm] flex-col gap-2 pt-1 text-sm text-foreground">

    {{-- Letterhead: company block left, logo and document keys right. --}}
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
            <p>លេខសំណើ / PR No. : {{ $purchaseRequest['code'] }}</p>
            <p>ថ្ងៃទី / Date : {{ $purchaseRequest['prDate'] }}</p>
        </div>
    </header>

    <div class="py-1 text-center">
        <h1>
            @if($titleKh)
                <span class="block font-muol">{{ $titleKh }}</span>
            @endif
            <span class="block text-base font-bold">{{ $title }}</span>
        </h1>
    </div>

    {{-- Meta grid frame. Chrome strokes a box border on a path snapped to
         x=733.5, so the right edge paints [733,734] — the printable area
         ends at 733.53 and clips it to a half-pixel. Shrinking the box by
         1px lands the stroke at [732,733], exactly where the table's own
         right border paints, so every right edge is full and aligned. --}}
    <div class="w-[calc(100%_-_1px)] border border-border text-sm">
        <div class="grid grid-cols-2">
            <div class="space-y-1.5 border-r border-border p-1.5">
                <div class="flex items-start gap-3">
                    <div class="w-[36mm] shrink-0">
                        <p>ប្រភេទអ្នកផ្គត់ផ្គង់</p>
                        <p class="text-xs">Type of vendor</p>
                    </div>
                    <div class="flex min-w-0 flex-1 flex-wrap items-center gap-x-3 gap-y-1">
                        <span class="flex items-center gap-1.5"><x-print.checkbox :checked="$purchaseRequest['vendorSubCon']" /> Sub-Con</span>
                        <span class="flex items-center gap-1.5"><x-print.checkbox :checked="$purchaseRequest['vendorGeneral']" /> General</span>
                    </div>
                </div>
                <div class="flex items-end gap-3">
                    <div class="w-[36mm] shrink-0">
                        <p>ថ្ងៃដឹកជញ្ជូន</p>
                        <p class="text-xs">Delivery Date</p>
                    </div>
                    <p class="min-w-0 flex-1 border-b border-dotted border-foreground/60 px-1 pb-0.5 font-bold">{{ $purchaseRequest['deliveryDate'] }}</p>
                </div>
                <div class="flex items-end gap-3">
                    <div class="w-[36mm] shrink-0">
                        <p>ទីតាំងដឹកជញ្ជូន</p>
                        <p class="text-xs">Delivery Place</p>
                    </div>
                    <p class="min-w-0 flex-1 border-b border-dotted border-foreground/60 px-1 pb-0.5 font-bold">{{ $purchaseRequest['deliveryPlace'] }}</p>
                </div>
            </div>
            <div class="space-y-1.5 p-1.5">
                <div class="flex items-end gap-3">
                    <div class="w-[26mm] shrink-0">
                        <p>ឈ្មោះគម្រោង</p>
                        <p class="text-xs">Project Name:</p>
                    </div>
                    <p class="min-w-0 flex-1 border-b border-dotted border-foreground/60 px-1 pb-0.5 font-bold">{{ $purchaseRequest['projectName'] }}</p>
                </div>
                <div class="flex items-end gap-3">
                    <div class="w-[26mm] shrink-0">
                        <p>អ្នកស្នើសុំ</p>
                        <p class="text-xs">Requestor:</p>
                    </div>
                    <p class="min-w-0 flex-1 border-b border-dotted border-foreground/60 px-1 pb-0.5 font-bold">{{ $purchaseRequest['requestorName'] }}</p>
                </div>
                <div class="flex items-start gap-3">
                    <div class="w-[26mm] shrink-0">
                        <p>នាយកដ្ឋាន</p>
                        <p class="text-xs">Department</p>
                    </div>
                    <div class="flex min-w-0 flex-1 flex-wrap gap-x-2 gap-y-1">
                        @foreach($departmentOptions as $option)
                            {{-- Box centered against the two-line label, so the
                                 ☐ sits midway between the EN and Khmer lines. --}}
                            <div class="flex flex-none items-center gap-1">
                                <x-print.checkbox :checked="$department[$option['key']] ?? false" />
                                <div class="leading-tight">
                                    <p>{{ $option['labelKh'] }}</p>
                                    <p class="text-xs">{{ $option['label'] }}</p>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Line grid: one bilingual header row, real rows, blank numbered
         rows, then the total and VAT rows fused under the table. --}}
    <table class="w-full table-fixed border-collapse text-sm">
        <colgroup>
            <col class="w-[3.5%]">
            <col class="w-[13.5%]">
            <col class="w-[35%]">
            <col class="w-[11%]">
            <col class="w-[9%]">
            <col class="w-[13%]">
            <col class="w-[15%]">
        </colgroup>
        <thead>
            {{-- One bilingual header row: Khmer over English in each cell,
                 matching the meta labels' Khmer-first order. --}}
            <tr class="h-12">
                <th class="border border-border"></th>
                <th class="border border-border text-center font-bold leading-tight">
                    <span class="block">លេខ</span>
                    <span class="block">Code</span>
                </th>
                <th class="border border-border text-center font-bold leading-tight">
                    <span class="block">ការពិពណ៌នា</span>
                    <span class="block">Description</span>
                </th>
                <th class="border border-border text-center font-bold leading-tight">
                    <span class="block">រូបិយប័ណ្ណ</span>
                    <span class="block">Currency</span>
                </th>
                <th class="border border-border text-center font-bold leading-tight">
                    <span class="block">ចំនួន</span>
                    <span class="block">QTY</span>
                </th>
                <th class="border border-border text-center font-bold leading-tight">
                    <span class="block">តម្លៃរាយ</span>
                    <span class="block">Unit Price</span>
                </th>
                <th class="border border-border text-center font-bold leading-tight">
                    <span class="block">ចំនួនទឹកប្រាក់</span>
                    <span class="block">Amount</span>
                </th>
            </tr>
        </thead>
        <tbody>
            {{-- Blank rows keep only the vertical column rules; horizontal
                 lines come from the filled row and the footer rows. --}}
            @foreach($lineRows as $index => $line)
                @php($cell = $line ? 'border border-border ' : 'border-x border-border ')
                <tr class="h-7" data-line-row>
                    <td class="{{ $cell }}p-0 px-1 text-center">{{ $line ? $index + 1 : '' }}</td>
                    <td class="{{ $cell }}p-0 px-1 font-mono text-xs">{{ $line['code'] ?? '' }}</td>
                    <td class="{{ $cell }}p-0 px-1">{{ $line['description'] ?? '' }}</td>
                    <td class="{{ $cell }}p-0 px-1 text-center">{{ $line['currency'] ?? '' }}</td>
                    <td class="{{ $cell }}p-0 px-1 text-right tabular-nums">{{ $line ? PrintFormatter::numeric($line['qty']) . (($line['uom'] ?? '') !== '' ? ' '.$line['uom'] : '') : '' }}</td>
                    <td class="{{ $cell }}p-0 px-1">
                        @if($line)
                            <span class="flex items-center justify-between"><span>{{ $line['priceParts']['symbol'] }}</span><span class="tabular-nums">{{ $line['priceParts']['value'] }}</span></span>
                        @endif
                    </td>
                    <td class="{{ $cell }}p-0 px-1">
                        @if($line)
                            <span class="flex items-center justify-between"><span>{{ $line['amountParts']['symbol'] }}</span><span class="tabular-nums">{{ $line['amountParts']['value'] }}</span></span>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr class="h-7">
                <td class="border border-border px-1 text-right font-bold" colspan="6">TOTAL AMOUNT</td>
                <td class="border border-border px-1">
                    <span class="flex items-center justify-between"><span>{{ $purchaseRequest['totalParts']['symbol'] }}</span><span class="tabular-nums">{{ $purchaseRequest['totalParts']['value'] }}</span></span>
                </td>
            </tr>
            <tr class="h-7">
                <td class="border border-border px-1 text-right font-bold" colspan="6">Including VAT</td>
                <td class="border border-border px-1">
                    <span class="flex items-center justify-end gap-2">
                        <span class="flex items-center gap-1"><x-print.checkbox :checked="$purchaseRequest['includingVat']" /> Yes</span>
                        <span class="flex items-center gap-1"><x-print.checkbox :checked="! $purchaseRequest['includingVat']" /> No</span>
                    </span>
                </td>
            </tr>
        </tfoot>
    </table>

    {{-- 1px shrink: same right-edge clip fix as the meta grid above. --}}
    <div class="w-[calc(100%_-_1px)] border border-border px-2 py-1.5">
        <p>Remark (ចំណាំ) : {{ $purchaseRequest['remark'] }}</p>
    </div>

    <x-print.signatures :columns="$columns" />

    <div class="mt-auto flex justify-end pt-1 text-xs">{{ $formNumber }}</div>
</div>
@endsection
