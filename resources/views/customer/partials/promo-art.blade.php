{{-- Decorative, scalable artwork keeps the promotional text accessible in HTML. --}}
<svg class="shop-promo-art" viewBox="0 0 240 170" fill="none" aria-hidden="true" focusable="false">
    <ellipse cx="124" cy="151" rx="91" ry="10" fill="#10213d" opacity=".12"/>
    @switch($art)
        @case('pickup')
            <path d="M44 69 119 39l75 30-75 32z" fill="#f9df8a" stroke="#172d45" stroke-width="3"/>
            <path d="M44 69v64l75 30v-62z" fill="#e7b83b" stroke="#172d45" stroke-width="3"/>
            <path d="m119 101 75-32v64l-75 30z" fill="#f4cf55" stroke="#172d45" stroke-width="3"/>
            <path d="m79 55 76 30v24l-18 8V93L61 63" fill="#fff4cd"/>
            <path d="m66 110 28 11M66 121l18 7" stroke="#172d45" stroke-width="4" stroke-linecap="round"/>
            <circle cx="185" cy="40" r="27" fill="#172d45" stroke="#fff" stroke-width="4"/>
            <path d="m172 40 9 9 17-19" stroke="#f4cf55" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/>
            @break
        @case('delivery')
            <path d="M27 57h120v75H27z" fill="#fff" stroke="#172d45" stroke-width="3"/>
            <path d="M147 79h36l30 30v23h-66z" fill="#f4cf55" stroke="#172d45" stroke-width="3" stroke-linejoin="round"/>
            <path d="M158 87h21l21 22h-42z" fill="#294b70"/>
            <path d="M29 116h116" stroke="#f4cf55" stroke-width="9"/>
            <rect x="49" y="77" width="66" height="21" rx="3" fill="#172d45"/>
            <path d="M60 87h43" stroke="#f4cf55" stroke-width="4"/>
            <circle cx="63" cy="135" r="17" fill="#172d45"/><circle cx="63" cy="135" r="7" fill="#dbe2e8"/>
            <circle cx="179" cy="135" r="17" fill="#172d45"/><circle cx="179" cy="135" r="7" fill="#dbe2e8"/>
            <path d="M17 75H7M17 90H2M17 105H9" stroke="#172d45" stroke-width="4" stroke-linecap="round"/>
            @break
        @case('online')
            <g transform="rotate(9 120 85)">
                <rect x="76" y="8" width="92" height="149" rx="13" fill="#172d45" stroke="#536d8a" stroke-width="3"/>
                <rect x="83" y="25" width="78" height="115" rx="4" fill="#f5f7fa"/>
                <path d="M110 17h23" stroke="#a9bad2" stroke-width="3" stroke-linecap="round"/>
                <rect x="90" y="33" width="64" height="15" rx="3" fill="#f4cf55"/>
                <rect x="91" y="58" width="26" height="29" rx="3" fill="#dbe2e8"/><rect x="127" y="58" width="26" height="29" rx="3" fill="#dbe2e8"/>
                <path d="m99 79 11-12M135 79l11-12" stroke="#294b70" stroke-width="5"/>
                <path d="M92 95h23M128 95h23" stroke="#536d8a" stroke-width="3"/>
                <rect x="91" y="107" width="62" height="21" rx="3" fill="#172d45"/>
                <path d="M110 117h23" stroke="#f4cf55" stroke-width="3"/>
            </g>
            <circle cx="185" cy="108" r="23" fill="#f4cf55" stroke="#fff" stroke-width="4"/>
            <path d="m176 108 6 6 12-13" stroke="#172d45" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>
            @break
        @default
            <rect x="42" y="81" width="155" height="65" rx="9" fill="#f4cf55" stroke="#172d45" stroke-width="3"/>
            <path d="M88 81V66a8 8 0 0 1 8-8h48a8 8 0 0 1 8 8v15" stroke="#172d45" stroke-width="8"/>
            <path d="M42 103h155" stroke="#172d45" stroke-width="3"/>
            <rect x="108" y="95" width="23" height="20" rx="3" fill="#172d45"/>
            <path d="m65 74 27-42 12 8-23 34" fill="#a9bad2" stroke="#172d45" stroke-width="3"/>
            <path d="m82 34 10-14 31 19-9 14z" fill="#294b70" stroke="#172d45" stroke-width="3"/>
            <circle cx="182" cy="35" r="23" fill="#fff" stroke="#172d45" stroke-width="3"/>
            <path d="M175 28a7 7 0 0 1 14 0c0 5-7 5-7 10M182 45v1" stroke="#172d45" stroke-width="3" stroke-linecap="round"/>
    @endswitch
</svg>
