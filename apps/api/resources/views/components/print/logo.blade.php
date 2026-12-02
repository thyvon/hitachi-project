@props(['src'])

{{-- Single source of truth for the print-header logo footprint (height-bound
     at 11 mm like the official letterhead) so every printable document
     renders it identically; the empty placeholder keeps header rows aligned
     when no logo is set. --}}
@if($src)
    <img src="{{ $src }}" alt="" class="h-[11mm] w-auto object-contain">
@else
    <div aria-hidden class="h-[11mm] w-[52mm]"></div>
@endif
