@extends('layouts.admin')
@section('title', 'Lucky Draws')

@section('content')
@include('admin.lucky_draws.style')
<div class="la">
    <div class="la-hero">
        <div><h2>🎁 Lucky draws</h2><p>Create draws, review entries and pick winners.</p></div>
        <a class="la-btn" href="{{ route('admin.lucky-draws.create') }}">+ New lucky draw</a>
    </div>
    <div class="la-stats">
        @foreach (['live' => ['Live', 'green'], 'upcoming' => ['Upcoming', ''], 'past' => ['Past', 'red']] as $k => [$label, $color])
            <div class="la-card la-stat {{ $color }}">{{ $label }}<b>{{ $draws->where('state', $k)->count() }}</b></div>
        @endforeach
        <div class="la-card la-stat amber">Total entries<b>{{ $draws->sum('entries_count') }}</b></div>
    </div>
    <div class="la-card la-table">
        <table>
            <thead><tr><th>Name</th><th>Status</th><th>Entries</th><th>Accepting</th><th>Closes</th><th></th></tr></thead>
            <tbody>
            @forelse ($draws as $draw)
                <tr>
                    <td><strong>{{ $draw->name }}</strong></td>
                    <td><span class="la-pill {{ $draw->state }}">{{ ucfirst($draw->state) }}</span></td>
                    <td>{{ $draw->entries_count }} / {{ $draw->max_entries ?? 'Unlimited' }}</td>
                    <td>{{ $draw->auto_accept ? 'Automatic' : 'Manual' }}</td>
                    <td>{{ $draw->ends_at->format('d M Y, H:i') }}</td>
                    <td><a class="la-btn la-primary la-sm" href="{{ route('admin.lucky-draws.show', $draw) }}">Open entries</a></td>
                </tr>
            @empty
                <tr><td colspan="6" class="la-empty">No lucky draws yet. Create the first one.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection