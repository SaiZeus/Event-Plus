@extends('layouts.master')

@section('content')
<div class="ld">
    <header class="ld-hero"><div class="container">
        <div class="ld-gift" aria-hidden="true">🎁</div>
        <h1>{{ __('Lucky Draw') }}</h1>
        <p>{{ __('Enter a live draw, or see what is coming next.') }}</p>
    </div></header>

    <div class="container ld-body">
        @foreach (['live' => 'Live now', 'upcoming' => 'Upcoming', 'past' => 'Past'] as $state => $title)
            @if (isset($groups[$state]))
                <h2>{{ __($title) }}</h2>
                <div class="ld-grid">
                    @foreach ($groups[$state] as $draw)
                        <a class="ld-ticket ld-ticket--{{ $state }}" href="{{ route('lucky-draw.show', $draw) }}">
                            <div class="ld-ticket__top"><span class="ld-ticket__icon" aria-hidden="true">{{ ['live' => '🎉', 'upcoming' => '⏳', 'past' => '🏁'][$state] }}</span><h3>{{ $draw->name }}</h3></div>
                            <div class="ld-ticket__stub">
                                <span>{{ $state === 'upcoming' ? __('Opens') : ($state === 'live' ? __('Closes') : __('Closed')) }}
                                    {{ ($state === 'upcoming' ? $draw->starts_at : $draw->ends_at)->translatedFormat('d M Y, H:i') }}</span>
                                <strong>{{ $state === 'live' ? __('Enter') : __('View') }}</strong>
                            </div>
                        </a>
                    @endforeach
                </div>
            @endif
        @endforeach
        @if ($groups->isEmpty()) <p class="ld-empty">{{ __('No lucky draws yet. Check back soon.') }}</p> @endif
    </div>
</div>
@include('lucky_draw.style')
@endsection