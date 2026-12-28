@extends('layouts.admin')
@section('title', $draw->exists ? 'Edit lucky draw' : 'New lucky draw')

@section('content')
@include('admin.lucky_draws.style')
<div class="la">
    <div class="la-hero">
        <div><h2>{{ $draw->exists ? 'Edit lucky draw' : 'New lucky draw' }}</h2><p>Set the dates, limits and what entrants must send.</p></div>
        <a class="la-btn" href="{{ route('admin.lucky-draws.index') }}">← Back</a>
    </div>
    <form method="POST" class="la-card la-form"
          action="{{ $draw->exists ? route('admin.lucky-draws.update', $draw) : route('admin.lucky-draws.store') }}">
        @csrf
        @if ($draw->exists) @method('PUT') @endif
        @if ($errors->any()) <p class="wide la-error">{{ $errors->first() }}</p> @endif

        <label class="wide">Name <input name="name" value="{{ old('name', $draw->name) }}" required></label>
        <label class="wide">Description <textarea name="description" rows="4">{{ old('description', $draw->description) }}</textarea></label>
        <label>Opens <input type="datetime-local" name="starts_at" value="{{ old('starts_at', $draw->starts_at?->format('Y-m-d\TH:i')) }}" required></label>
        <label>Closes <input type="datetime-local" name="ends_at" value="{{ old('ends_at', $draw->ends_at?->format('Y-m-d\TH:i')) }}" required></label>
        <label class="wide">Entry limit (empty means unlimited) <input type="number" min="1" name="max_entries" value="{{ old('max_entries', $draw->max_entries) }}"></label>
        @foreach (['link_mode' => 'Link', 'photo_mode' => 'Photo'] as $field => $label)
            <label>{{ $label }}
                <select name="{{ $field }}">
                    @foreach (['optional' => 'Optional', 'required' => 'Required', 'off' => 'Not asked'] as $v => $text)
                        <option value="{{ $v }}" @selected(old($field, $draw->$field ?? 'optional') === $v)>{{ $text }}</option>
                    @endforeach
                </select>
            </label>
        @endforeach
        <label class="wide"><input type="checkbox" name="auto_accept" value="1" @checked(old('auto_accept', $draw->auto_accept))> Accept entries automatically</label>
        <div class="wide"><button class="la-btn la-primary">Save lucky draw</button></div>
    </form>
</div>
@endsection