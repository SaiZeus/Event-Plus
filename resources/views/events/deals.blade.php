@extends('layouts.master')

@section('title', __('Deals'))

@section('content')

<div class="dl">

    <header class="dl-hero">
        <div class="container">
            <h1>{{ __('Deals') }}</h1>
            <p>{{ __('Bring a guest or partner at a special price.') }}</p>
        </div>
    </header>

    <div class="container dl-list">
        @forelse($events as $event)
            <a href="{{ route('deals.show', $event) }}" class="dl-item">
                <img src="{{ $event->image ? asset('storage/' . $event->image) : asset('assets/img/about/img06.jpg') }}" alt="" loading="lazy">

                <div class="dl-item__body">
                    <h2>{{ $event->title }}</h2>
                    @if($event->event_date)
                        <p>{{ \Carbon\Carbon::parse($event->event_date)->format('d M Y') }}</p>
                    @endif
                    <p>{{ $event->location }}</p>
                </div>

                <div class="dl-item__price">
                    <span>{{ __('Guest / Partner') }}</span>
                    <strong>{{ number_format((float) $event->extra_person_price) }} MMK</strong>
                </div>
            </a>
        @empty
            <div class="dl-empty">
                <p>{{ __('There are no deals right now.') }}</p>
                <a href="{{ url('/') }}#events-section">{{ __('Browse all events') }}</a>
            </div>
        @endforelse
    </div>

</div>

<style>
    .dl { background: #f6f5fa; min-height: 70vh; padding-bottom: 3rem; }
    .dl-hero { background: #17122b; color: #fff; padding-bottom: 2.5rem; }
    .dl-hero h1 { color: #fff; font-weight: 800; margin-bottom: .4rem; }
    .dl-hero p { color: rgba(255,255,255,.8); margin: 0; }
    .dl-list { display: grid; gap: 1rem; padding-top: 2rem; max-width: 860px; }
    .dl-item { display: grid; grid-template-columns: 140px 1fr auto; gap: 1.25rem; align-items: center;
        padding: .9rem; background: #fff; border: 1px solid #e6e3ef; border-radius: 14px;
        color: #17122b; text-decoration: none; }
    .dl-item:hover, .dl-item:focus-visible { border-color: #db2777; color: #17122b; }
    .dl-item img { width: 140px; height: 100px; object-fit: cover; border-radius: 8px; }
    .dl-item h2 { font-size: 1.15rem; font-weight: 700; margin-bottom: .35rem; }
    .dl-item p { margin: 0; color: #5f5a72; font-size: .9rem; }
    .dl-item__price { text-align: right; padding-right: .5rem; }
    .dl-item__price span { display: block; font-size: .8rem; color: #5f5a72; }
    .dl-item__price strong { color: #db2777; font-size: 1.15rem; }
    .dl-empty { text-align: center; padding: 3rem 1rem; }

    @media (max-width: 575px) {
        .dl-item { grid-template-columns: 90px 1fr; }
        .dl-item img { width: 90px; height: 90px; }
        .dl-item__price { grid-column: 1 / -1; text-align: left; }
    }
</style>

@endsection