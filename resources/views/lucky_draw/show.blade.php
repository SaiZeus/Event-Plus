@extends('layouts.master')

@section('content')
<div class="ld">
    <header class="ld-hero"><div class="container">
        <a class="ld-back" href="{{ route('lucky-draw.index') }}">{{ __('All lucky draws') }}</a>
        <div class="ld-gift" aria-hidden="true">🎁</div>
        <h1>{{ $draw->name }}</h1>
        <p>{{ $draw->starts_at->translatedFormat('d M Y, H:i') }} – {{ $draw->ends_at->translatedFormat('d M Y, H:i') }}</p>
    </div></header>

    <div class="container ld-body">
        <div class="ld-panel">
            @if ($draw->description) <p style="white-space:pre-line">{{ $draw->description }}</p> @endif
            @if (session('ld_success')) <div class="alert alert-success" role="status">{{ session('ld_success') }}</div> @endif
            @if (session('ld_error')) <div class="alert alert-danger" role="alert">{{ session('ld_error') }}</div> @endif
            @if ($errors->any()) <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div> @endif

            @if ($draw->state === 'upcoming')
                <div class="ld-state"><span aria-hidden="true">⏳</span><h2>{{ __('Entries are not open yet.') }}</h2></div>
            @elseif ($draw->state === 'past')
                <div class="ld-state"><span aria-hidden="true">🏁</span><h2>{{ __('This lucky draw has ended.') }}</h2></div>
            @elseif ($draw->isFull())
                <div class="ld-state"><span aria-hidden="true">🎟️</span><h2>{{ __('All places are taken.') }}</h2></div>
            @else
                <h2>{{ __('Your entry') }}</h2>
                <form method="POST" action="{{ route('lucky-draw.store', $draw) }}" enctype="multipart/form-data"
                      onsubmit="this.querySelector('button').disabled = true">
                    @csrf
                    <label>{{ __('Name') }} <input name="name" value="{{ old('name') }}" autocomplete="name" required maxlength="120"></label>
                    <label>{{ __('Phone number') }} <input name="phone" type="tel" value="{{ old('phone') }}" autocomplete="tel" required></label>
                    <label>{{ __('Email') }} <input name="email" type="email" value="{{ old('email') }}" autocomplete="email" required></label>
                    @if ($draw->link_mode !== 'off')
                        <label>{{ __('Facebook Link') }} {{ $draw->link_mode === 'optional' ? '(' . __('optional') . ')' : '' }}
                            <input name="link" type="url" placeholder="https://" value="{{ old('link') }}" @required($draw->link_mode === 'required')></label>
                    @endif
                    @if ($draw->photo_mode !== 'off')
                        <label>{{ __('Running Record') }} {{ $draw->photo_mode === 'optional' ? '(' . __('optional') . ')' : '' }}
                            <input name="photo" type="file" accept="image/jpeg,image/png,image/webp" @required($draw->photo_mode === 'required')></label>
                    @endif
                    <button class="ld-btn" type="submit">{{ __('Send entry') }}</button>
                </form>
            @endif
        </div>
    </div>
</div>
@include('lucky_draw.style')
@endsection