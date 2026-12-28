@extends('layouts.admin')
@section('title', $draw->name)

@section('content')
@include('admin.lucky_draws.style')
@php
    $statuses = ['pending' => 'Pending', 'accepted' => 'Accepted', 'rejected' => 'Rejected'];
    $tab = request('tab');
    if (!is_string($tab) || !isset($statuses[$tab])) {
        $tab = ($counts['pending'] ?? 0) > 0 ? 'pending' : 'accepted';
    }
    // Each tab has its own list and page numbers.
    $list = $draw->entries()->where('status', $tab)->latest()->paginate(20)->withQueryString()->fragment('entries');
    $winners = $draw->entries()->where('is_winner', true)->get();
@endphp
<div class="la">
    <div class="la-hero">
        <div>
            <h2>{{ $draw->name }}</h2>
            <p><span class="la-pill {{ $draw->state }}">{{ ucfirst($draw->state) }}</span> Closes {{ $draw->ends_at->format('d M Y, H:i') }}</p>
        </div>
        <div class="la-row">
            <a class="la-btn" href="{{ route('admin.lucky-draws.index') }}">← Back</a>
            <a class="la-btn" href="{{ route('admin.lucky-draws.edit', $draw) }}">Edit</a>
            <form method="POST" action="{{ route('admin.lucky-draws.destroy', $draw) }}" onsubmit="return confirm('Delete this draw and all its entries?')">
                @csrf @method('DELETE') <button class="la-btn la-red">Delete draw</button>
            </form>
        </div>
    </div>

    @if ($winners->isNotEmpty())
        <section class="la-winners" aria-label="Winners">
            <h3>🏆 {{ $winners->count() === 1 ? 'Our winner' : 'Our winners' }} 🎉</h3>
            <div class="la-podium">
                @foreach ($winners as $w)
                    <div class="la-winner">
                        <div class="crown" aria-hidden="true">👑</div>
                        @if ($w->photo)
                            <img class="la-thumb" src="{{ route('admin.lucky-draw-entries.photo', $w) }}" alt="Photo from {{ $w->name }}">
                        @else
                            <div class="la-avatar" aria-hidden="true">{{ mb_substr($w->name, 0, 1) }}</div>
                        @endif
                        <strong>{{ $w->name }}</strong>
                        <span>{{ $w->phone }}</span>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    <div class="la-stats">
        @foreach (['accepted' => 'green', 'pending' => 'amber', 'rejected' => 'red'] as $k => $color)
            <div class="la-card la-stat {{ $color }}">{{ $statuses[$k] }}<b>{{ $counts[$k] ?? 0 }}</b></div>
        @endforeach
    </div>

    <div class="la-card la-tools">
        <form method="POST" action="{{ route('admin.lucky-draws.accept-all', $draw) }}">
            @csrf <button class="la-btn la-green">✓ Accept all pending</button>
        </form>
        <form method="POST" action="{{ route('admin.lucky-draws.pick', $draw) }}" class="la-row"
              onsubmit="return confirm('Select winners now? Any earlier winners will be replaced.')">
            @csrf
            <input type="number" name="winners" min="1" max="{{ $counts['accepted'] ?? 0 }}" required placeholder="Number of winners" aria-label="Number of winners">
            <button class="la-btn la-primary">🎲 Select winners</button>
        </form>
    </div>
    @error('winners') <p class="la-error">{{ $message }}</p> @enderror

    <nav class="la-tabs" id="entries" aria-label="Entry status">
        @foreach ($statuses as $k => $label)
            <a class="la-tab {{ $tab === $k ? 'on' : '' }}" @if ($tab === $k) aria-current="page" @endif
               href="{{ route('admin.lucky-draws.show', [$draw, 'tab' => $k]) }}#entries">{{ $label }} ({{ $counts[$k] ?? 0 }})</a>
        @endforeach
    </nav>

    <div class="la-card la-table">
        <table>
            <thead><tr><th>Photo</th><th>Name</th><th>Contact</th><th>Link</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>
            @forelse ($list as $e)
                <tr class="{{ $e->is_winner ? 'win' : '' }}">
                    <td>
                        @if ($e->photo)
                            <a href="{{ route('admin.lucky-draw-entries.photo', $e) }}" target="_blank"><img class="la-thumb" loading="lazy" src="{{ route('admin.lucky-draw-entries.photo', $e) }}" alt="Photo from {{ $e->name }}"></a>
                        @else
                            <span class="la-avatar" aria-hidden="true">{{ mb_substr($e->name, 0, 1) }}</span>
                        @endif
                    </td>
                    <td><strong>{{ $e->name }}</strong> @if ($e->is_winner) <span class="la-pill winner">👑 Winner</span> @endif</td>
                    <td>{{ $e->phone }}<br>{{ $e->email }}</td>
                    <td>@if ($e->link) <a href="{{ $e->link }}" target="_blank" rel="noopener noreferrer">Open link</a> @else – @endif</td>
                    <td><span class="la-pill {{ $e->status }}">{{ ucfirst($e->status) }}</span></td>
                    <td>
                        <div class="la-actions">
                            <form method="POST" action="{{ route('admin.lucky-draw-entries.status', $e) }}" class="la-actions">
                                @csrf @method('PATCH')
                                @if ($e->status !== 'accepted') <button class="la-btn la-green la-sm" name="status" value="accepted">Accept</button> @endif
                                @if ($e->status !== 'rejected') <button class="la-btn la-red la-sm" name="status" value="rejected">Reject</button> @endif
                            </form>
                            @if (Route::has('admin.lucky-draw-entries.destroy'))
                                <form method="POST" action="{{ route('admin.lucky-draw-entries.destroy', $e) }}" onsubmit="return confirm('Delete this entry? This cannot be undone.')">
                                    @csrf @method('DELETE') <button class="la-btn la-sm">🗑 Delete</button>
                                </form>
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="la-empty">No {{ $tab }} entries.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div style="margin-top:16px">{{ $list->links() }}</div>
</div>
@endsection