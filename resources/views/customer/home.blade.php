<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>TMTA Construction Supply</title>
    @include('customer.partials.assets')
</head>

<body class="dashboard-theme customer-theme customer-home">

<div class="app">

    <!-- SIDEBAR -->
    @include('customer.partials.sidebar')


    <!-- MAIN CONTENT -->
    <main class="main-content">

        <div class="home-showcase">
        <header class="customer-page-heading home-welcome">
            <p class="home-eyebrow"><span aria-hidden="true"></span> BUILT FOR YOUR NEXT BIG IDEA</p>
            <h1>Great projects<br>start with the<br><em>right supplies.</em></h1>
            <p class="home-welcome-description">The everyday essentials. The finishing touches. Everything you need to turn “one day” into day one.</p>
            <div class="home-welcome-actions">
                @module('customer', 'order')<a class="home-primary-link" href="{{ route('customer.order') }}">Find your supplies <span aria-hidden="true">↗</span></a>@endmodule
                <a class="home-secondary-link" href="#departments">Explore departments <span aria-hidden="true">↓</span></a>
            </div>
            <div class="home-welcome-footer"><span>HARDWARE &amp; CONSTRUCTION</span><span class="home-brand-stamp" aria-hidden="true">TMTA<span>LET'S BUILD.</span></span></div>
        </header>

        <!-- FEATURED PRODUCT SLIDES -->
        <section class="hero featured-carousel" data-product-carousel aria-label="Featured products">
            @if($featuredProducts->isNotEmpty())
                <div class="carousel-slides" aria-live="polite">
                    @foreach($featuredProducts as $product)
                        <article class="product-slide {{ $loop->first ? 'active' : '' }}"
                                 data-carousel-slide
                                 aria-hidden="{{ $loop->first ? 'false' : 'true' }}">
                            <div class="product-slide-copy">
                                <p class="slide-eyebrow">PRODUCT SPOTLIGHT <span>{{ sprintf('%02d', $loop->iteration) }}</span></p>
                                <h2>{{ $product['name'] }}</h2>
                                <p class="slide-description">{{ $product['category'] }} supplies for your next project.</p>
                                <p class="slide-price">₱{{ number_format($product['price'], 2) }} <span>/ {{ $product['unit'] }}</span></p>
                                @if(\App\Support\ModuleAccess::allows('customer', 'order'))
                                    <a class="slide-cta" href="{{ route('customer.order', ['search' => $product['name']]) }}">Shop this product <span aria-hidden="true">→</span></a>
                                @endif
                            </div>

                            <div class="product-slide-visual">
                                @if($product['image_url'])
                                    <img src="{{ $product['image_url'] }}" alt="{{ $product['name'] }}" loading="{{ $loop->first ? 'eager' : 'lazy' }}" @if($loop->first) fetchpriority="high" @endif>
                                @else
                                    <div class="product-slide-placeholder" aria-hidden="true">
                                        <span>TMTA</span>
                                        <strong>{{ sprintf('%02d', $loop->iteration) }}</strong>
                                    </div>
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>

                @if($featuredProducts->count() > 1)
                    <div class="carousel-controls">
                        <div class="carousel-indicators" aria-label="Choose a featured product">
                            @foreach($featuredProducts as $product)
                                <button class="carousel-indicator {{ $loop->first ? 'active' : '' }}"
                                        type="button"
                                        data-carousel-to="{{ $loop->index }}"
                                        aria-label="Show Product {{ $loop->iteration }}"
                                        aria-current="{{ $loop->first ? 'true' : 'false' }}"></button>
                            @endforeach
                        </div>
                        <div class="carousel-arrows">
                            <button type="button" data-carousel-prev aria-label="Previous product">←</button>
                            <button type="button" data-carousel-next aria-label="Next product">→</button>
                        </div>
                    </div>
                @endif
            @else
                <article class="product-slide active">
                    <div class="product-slide-copy">
                        <p class="slide-eyebrow">TMTA Construction Supply</p>
                        <h2>Build your next project</h2>
                        <p class="slide-product-name">Quality products for your next project.</p>
                        @if(\App\Support\ModuleAccess::allows('customer', 'order'))
                            <a class="slide-cta" href="{{ route('customer.order') }}">Browse products <span aria-hidden="true">→</span></a>
                        @endif
                    </div>
                    <div class="product-slide-visual">
                        <div class="product-slide-placeholder" aria-hidden="true">
                            <span>TMTA</span>
                            <strong>01</strong>
                        </div>
                    </div>
                </article>
            @endif
        </section>
        </div>

        <section class="storefront-benefits" aria-label="Shopping at TMTA">
            <div>@include('customer.partials.icon', ['icon' => 'order'])<span><strong>Find your supplies</strong><small>Browse by department</small></span></div>
            <div>@include('customer.partials.icon', ['icon' => 'home'])<span><strong>Choose how to receive</strong><small>Pickup or delivery at checkout</small></span></div>
            <div>@include('customer.partials.icon', ['icon' => 'Hardware'])<span><strong>Plan with confidence</strong><small>See prices and available stock</small></span></div>
        </section>

        <!-- PRODUCT CATEGORIES -->
        <section class="categories" id="departments">

            <div class="section-heading">

                <div><p class="storefront-eyebrow">FIND YOUR STARTING POINT</p><h2>
                    Shop by department
                </h2></div>

                @module('customer', 'order')<a href="{{ route('customer.order') }}">View all products →</a>@endmodule

            </div>


            <!-- CATEGORY GRID -->
            <div class="category-grid">


                <!-- ELECTRICAL -->
                <button
                    class="category-card"
                    @disabled(!\App\Support\ModuleAccess::allows('customer', 'order')) onclick="goToCategory('Electrical')">

                    <div class="category-icon electrical">
                        @include('customer.partials.icon', ['icon' => 'Electrical'])
                    </div>

                    <h3>
                        Electrical
                    </h3>

                    <p>
                        Electrical supplies and equipment
                    </p>

                </button>


                <!-- TOOLS -->
                <button
                    class="category-card"
                    @disabled(!\App\Support\ModuleAccess::allows('customer', 'order')) onclick="goToCategory('Tools')">

                    <div class="category-icon tools">
                        @include('customer.partials.icon', ['icon' => 'Tools'])
                    </div>

                    <h3>
                        Tools
                    </h3>

                    <p>
                        Tools and equipment
                    </p>

                </button>


                <!-- HARDWARE -->
                <button
                    class="category-card"
                    @disabled(!\App\Support\ModuleAccess::allows('customer', 'order')) onclick="goToCategory('Hardware')">

                    <div class="category-icon hardware">
                        @include('customer.partials.icon', ['icon' => 'Hardware'])
                    </div>

                    <h3>
                        Hardware
                    </h3>

                    <p>
                        Construction hardware
                    </p>

                </button>


                <!-- OTHERS -->
                <button
                    class="category-card"
                    @disabled(!\App\Support\ModuleAccess::allows('customer', 'order')) onclick="goToCategory('Others')">

                    <div class="category-icon others">
                        @include('customer.partials.icon', ['icon' => 'Others'])
                    </div>

                    <h3>
                        Others
                    </h3>

                    <p>
                        Other available products
                    </p>

                </button>


            </div>

        </section>

        @module('customer', 'order')
        <section class="home-projects" aria-labelledby="homeProjectsTitle">
            <div class="section-heading"><div><p class="storefront-eyebrow">WHAT'S ON YOUR TO-DO LIST?</p><h2 id="homeProjectsTitle">A little inspiration. A lot of possibility.</h2></div></div>
            <div class="home-project-grid">
                <a class="home-project home-project-tools" href="{{ route('customer.order', ['category' => 'Tools']) }}">
                    <div class="home-project-copy"><span class="home-project-label">THE WEEKEND FIX</span><h3>Small fixes.<br>Big difference.</h3><p>Get the tools to tackle your next repair.</p><span class="home-project-cta">Explore tools <span aria-hidden="true">↗</span></span></div>
                    <div class="home-project-art">@include('customer.partials.promo-art', ['art' => 'help'])</div>
                </a>
                <a class="home-project home-project-build" href="{{ route('customer.order', ['category' => 'Hardware']) }}">
                    <div class="home-project-copy"><span class="home-project-label">FROM THE GROUND UP</span><h3>Bring your<br>big plans to life.</h3><p>Start strong with construction essentials.</p><span class="home-project-cta">Shop hardware <span aria-hidden="true">↗</span></span></div>
                    <div class="home-project-art"><img src="{{ asset('images/products/hollow-block-6-cutout.png') }}" alt="Concrete hollow block" loading="lazy" width="1536" height="1024"></div>
                </a>
            </div>
        </section>
        @endmodule
        @include('customer.partials.shopping-promos')
    </main>

</div>


<!-- CATEGORY NAVIGATION -->
<script>

(() => {
    const carousel = document.querySelector('[data-product-carousel]');
    if (!carousel) return;

    const slides = [...carousel.querySelectorAll('[data-carousel-slide]')];
    const indicators = [...carousel.querySelectorAll('[data-carousel-to]')];
    if (slides.length < 2) return;

    let activeIndex = 0;
    let rotation;

    const showSlide = (index) => {
        activeIndex = (index + slides.length) % slides.length;
        slides.forEach((slide, position) => {
            const isActive = position === activeIndex;
            slide.classList.toggle('active', isActive);
            slide.setAttribute('aria-hidden', String(!isActive));
        });
        indicators.forEach((indicator, position) => {
            const isActive = position === activeIndex;
            indicator.classList.toggle('active', isActive);
            indicator.setAttribute('aria-current', String(isActive));
        });
    };

    const stopRotation = () => window.clearInterval(rotation);
    const startRotation = () => {
        stopRotation();
        if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            rotation = window.setInterval(() => showSlide(activeIndex + 1), 6000);
        }
    };

    carousel.querySelector('[data-carousel-prev]')?.addEventListener('click', () => {
        showSlide(activeIndex - 1);
        startRotation();
    });
    carousel.querySelector('[data-carousel-next]')?.addEventListener('click', () => {
        showSlide(activeIndex + 1);
        startRotation();
    });
    indicators.forEach((indicator) => indicator.addEventListener('click', () => {
        showSlide(Number(indicator.dataset.carouselTo));
        startRotation();
    }));

    carousel.addEventListener('mouseenter', stopRotation);
    carousel.addEventListener('mouseleave', startRotation);
    carousel.addEventListener('focusin', stopRotation);
    carousel.addEventListener('focusout', (event) => {
        if (!carousel.contains(event.relatedTarget)) startRotation();
    });
    startRotation();
})();

function goToCategory(category) {

    window.location.href =
        "{{ route('customer.order') }}?category=" +
        encodeURIComponent(category);

}

</script>

</body>
</html>
