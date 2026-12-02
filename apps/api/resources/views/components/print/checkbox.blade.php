@props(['checked' => false])

{{-- The official form's ☐/☑: a fixed 11px ruled square with the checkmark
     only when the value is selected (Chromium falls back to a system face
     for the glyph — the sheet fonts don't carry it). --}}
<span
    @class([
        'print-checkbox inline-flex size-[11px] shrink-0 items-center justify-center border border-foreground align-middle text-[9px] leading-none font-bold',
        'is-checked' => $checked,
    ])
>{{ $checked ? '✓' : '' }}</span>
