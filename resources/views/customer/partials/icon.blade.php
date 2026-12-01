<svg class="customer-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor"
     stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    @switch($icon)
        @case('search')
            <circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/>
            @break
        @case('Electrical')
            <path d="m13 2-9 12h7l-1 8 10-13h-7z"/>
            @break
        @case('Tools')
            <path d="m14 4 6 6-3 3-2-2-9 10-3-3 10-9-2-2zM12 3l3-1 7 7-1 3"/>
            @break
        @case('Hardware')
            <path d="m12 2 9 5v10l-9 5-9-5V7z"/><circle cx="12" cy="12" r="4"/>
            @break
        @case('Others')
            <path d="m3 7 9-4 9 4v13H3zM3 7h18M8 12h8M8 16h8"/>
            @break
        @case('home')
            <path d="m3 10 9-7 9 7v10H3zM9 20v-7h6v7"/>
            @break
        @case('order')
            <rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/>
            <rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>
            @break
        @case('cart')
            <path d="M2 3h3l3 12h11l3-8H6"/><circle cx="9" cy="20" r="1"/><circle cx="18" cy="20" r="1"/>
            @break
        @case('orders')
            <rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 8h6M9 12h6M9 16h6"/>
            @break
        @case('bell')
            <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/>
            @break
        @default
            <circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7h.01"/>
    @endswitch
</svg>
