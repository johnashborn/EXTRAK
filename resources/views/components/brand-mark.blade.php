{{-- The EXTRACK Crossing mark (public/images/brand/extrack-mark.svg) in the BISU colours: #330066 arms (white on the dark theme), #FFCC00 gem. --}}
@props(['label' => null])
<svg {{ $attributes->merge(['class' => 'brand-mark']) }} viewBox="0 0 256 256" xmlns="http://www.w3.org/2000/svg"
     @if ($label) role="img" aria-label="{{ $label }}" @else aria-hidden="true" focusable="false" @endif>
    <path fill="var(--mark-arms, #330066)" d="M24 24H66L121 79L79 121L24 66ZM232 24H190L135 79L177 121L232 66ZM24 232H66L121 177L79 135L24 190ZM232 232H190L135 177L177 135L232 190Z"/>
    <path fill="#FFCC00" d="M128 86L170 128L128 170L86 128Z"/>
</svg>
