@props(['src'])

@if($src)
    <img class="product-thumbnail" src="{{ $src }}" alt="" loading="lazy">
@else
    <span class="product-thumbnail product-photo-placeholder" aria-hidden="true"></span>
@endif
