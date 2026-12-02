@props(['columns'])

{{-- Official sheets render the signature block as the form's ruled box: one
     equal-width column per signer under a bilingual header strip, a tall
     reserved body (signature / pending slot, then name and position), and a
     bottom Date strip. Rows cap at four columns; a longer list wraps and the
     container's left/top borders plus each cell's right/bottom borders close
     the grid either way. The column array keeps the approval-era shape
     (`PrintSignatureService::forSubject`), so the approval engine swaps the
     data — never this template. --}}
{{-- 1px shrink: the last cell's right border otherwise paints [733,734]
     and gets clipped by the printable area — see the meta grid note in
     the purchase-request sheet. --}}
@php
    $perRow = max(count($columns) > 4 ? 4 : count($columns), 1);
    $rows = array_chunk($columns, $perRow);
@endphp

<div class="print-signature w-[calc(100%_-_1px)] border-l border-t border-border text-xs">
    @foreach ($rows as $row)
        <div class="grid" style="grid-template-columns: repeat({{ $perRow }}, minmax(0, 1fr));">
            @foreach ($row as $column)
                <div class="flex min-w-0 flex-col border-r border-b border-border">
                    <div class="border-b border-border px-1.5 py-1 text-center font-semibold">
                        @if(! empty($column['titleKh']))
                            <div>{{ $column['titleKh'] }}</div>
                        @endif
                        <div>{{ $column['title'] }}</div>
                    </div>

                    {{-- The body keeps a fixed height so signed, pending and
                         blank columns share one baseline. --}}
                    <div class="flex min-h-[26mm] flex-col justify-end gap-0.5 px-1.5 pb-1">
                        <div class="flex h-14 items-end justify-center">
                            @if($column['signature'])
                                <img src="{{ $column['signature'] }}" alt="" class="h-14 w-28 object-contain object-bottom">
                            @elseif(! empty($column['pending']))
                                <div class="print-signature__pending">
                                    <span>រង់ចាំ</span>
                                    <span>PENDING</span>
                                </div>
                            @endif
                        </div>

                        @if(($column['name'] ?? '') !== '')
                            <div class="min-w-0 break-words font-bold">{{ $column['name'] }}</div>
                        @endif

                        @if(($column['position'] ?? '') !== '')
                            <div class="min-w-0 break-words font-bold">{{ $column['position'] }}</div>
                        @endif
                    </div>

                    <div class="flex items-end gap-1.5 border-t border-border px-1.5 py-1">
                        <span class="shrink-0">Date:</span>
                        @if(($column['date'] ?? '') !== '')
                            <span class="min-w-0 flex-1 break-words">{{ $column['date'] }}</span>
                        @else
                            <span aria-hidden class="h-[1.15em] min-w-0 flex-1 border-b border-border"></span>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    @endforeach
</div>
