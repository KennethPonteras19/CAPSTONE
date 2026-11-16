<section class="shop-promos" aria-labelledby="shopPromosTitle">
    <header class="shop-promos-heading">
        <p class="storefront-eyebrow">YOUR PROJECT. YOUR WAY.</p>
        <h2 id="shopPromosTitle">More ways to shop TMTA</h2>
        <p>Find what you need, then choose the way that works for you.</p>
    </header>
    <div class="shop-promos-grid">
        <article class="shop-promo shop-promo-pickup">
            <div class="shop-promo-visual">@include('customer.partials.promo-art', ['art' => 'pickup'])</div>
            <div class="shop-promo-copy"><span class="shop-promo-kicker">ORDER. SCHEDULE. COLLECT.</span><h3>Click it.<br>Pick it up.</h3><p>Order your supplies online and choose a pickup schedule at checkout.</p>
            @module('customer', 'order')<a href="{{ route('customer.order') }}">Shop for pickup <span aria-hidden="true">→</span></a>@endmodule</div>
        </article>
        <article class="shop-promo shop-promo-delivery">
            <div class="shop-promo-visual">@include('customer.partials.promo-art', ['art' => 'delivery'])</div>
            <div class="shop-promo-copy"><span class="shop-promo-kicker">KEEP YOUR PROJECT MOVING</span><h3>Your supplies.<br>Delivered.</h3><p>Choose delivery at checkout. Review the delivery charge before ordering.</p>
            @module('customer', 'order')<a href="{{ route('customer.order') }}">Shop for delivery <span aria-hidden="true">→</span></a>@endmodule</div>
        </article>
        <article class="shop-promo shop-promo-online">
            <div class="shop-promo-visual">@include('customer.partials.promo-art', ['art' => 'online'])</div>
            <div class="shop-promo-copy"><span class="shop-promo-kicker">A HARDWARE STORE IN YOUR HAND</span><h3>Find it.<br>Make it happen.</h3><p>Browse products, check available stock, and build your cart from your phone.</p>
            @module('customer', 'order')<a href="{{ route('customer.order') }}">Browse products <span aria-hidden="true">→</span></a>@endmodule</div>
        </article>
        <article class="shop-promo shop-promo-help">
            <div class="shop-promo-visual">@include('customer.partials.promo-art', ['art' => 'help'])</div>
            <div class="shop-promo-copy"><span class="shop-promo-kicker">LET'S GET YOU STARTED</span><h3>Big project?<br>Start with us.</h3><p>Find our store hours and contact details for your hardware and supply questions.</p>
            @module('customer', 'more')<a href="{{ route('customer.more') }}#contact">Contact the store <span aria-hidden="true">→</span></a>@endmodule</div>
        </article>
    </div>
    <div class="shop-promo-banner">
        <span class="shop-promo-banner-brand">TMTA<span>HARDWARE &amp; CONSTRUCTION SUPPLY</span></span>
        <strong>LET'S BUILD.</strong>
        <div><p>From the little fixes<br>to the big plans.</p>@module('customer', 'more')<a href="{{ route('customer.more') }}">Get to know your store →</a>@endmodule</div>
    </div>
</section>
