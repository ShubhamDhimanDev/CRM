<div id="splash" aria-hidden="true">
    @if (! empty($brand['logoUrl']))
        <img src="{{ $brand['logoUrl'] }}" alt="">
    @else
        <p>{{ $brand['name'] ?? '' }}</p>
    @endif
    <div class="splash-mark"></div>
</div>
