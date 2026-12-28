@extends('layouts.admin')

@section('title', 'Extra Person Settings')
@section('page-title', 'Extra Person Settings')

@section('content')

@php
    $availableFields = [
        'viber' => ['Viber number', 'fa-comment-dots'],
        'father_name' => ['Father name', 'fa-user'],
        'blood_type' => ['Blood type', 'fa-droplet'],
        'tshirt_size' => ['T-shirt size', 'fa-shirt'],
        'has_medical_condition' => ['Medical condition', 'fa-heart-pulse'],
        'itra' => ['ITRA details', 'fa-mountain'],
        'experience' => ['Running experience', 'fa-person-running'],
        'address' => ['Address', 'fa-location-dot'],
    ];

    $selectedFields = old('extra_person_enabled_fields', $event->extra_person_enabled_fields ?? []);
    $selectedFields = is_array($selectedFields) ? $selectedFields : [];

    $categoryMode = old('extra_person_category_mode', $event->extra_person_category_mode ?? 'same');

    $switches = [
        'extra_person_counts_overall_capacity' => ['Count toward event capacity', 'Each extra person takes one place from the whole event.'],
        'extra_person_counts_category_capacity' => ['Count toward category capacity', 'Each extra person takes one place from their ticket category.'],
    ];
@endphp

<style>
.xp { --p: #6d28d9; --p-dark: #4c1d95; --p-soft: #f4f0fe; --ink: #1e1b33; --muted: #625f78; --line: #e6e3f0;
      max-width: 1120px; margin: 0 auto; color: var(--ink); font-size: 14px; line-height: 1.5; }
.xp *, .xp *::before, .xp *::after { box-sizing: border-box; }
.xp h2 { margin: 0; font-size: 26px; font-weight: 800; letter-spacing: -.02em; }
.xp h3 { margin: 0 0 2px; font-size: 16px; font-weight: 750; }
.xp p { margin: 0; color: var(--muted); }
.xp-head { margin-bottom: 22px; }
.xp-alert { padding: 12px 16px; border-radius: 12px; margin-bottom: 16px; background: #ecfdf3; color: #166534; }
.xp-alert.is-error { background: #fff1f2; color: #9f1239; }
.xp-alert ul { margin: 6px 0 0; padding-left: 20px; }
.xp-layout { display: grid; grid-template-columns: minmax(0, 1fr) 320px; gap: 24px; align-items: start; }
.xp-panel { background: #fff; border: 1px solid var(--line); border-radius: 18px; }
.xp-section { padding: 24px 26px; border-bottom: 1px solid var(--line); }
.xp-section:last-child { border-bottom: 0; }
.xp-section > p { margin-bottom: 16px; }

.xp-switch { display: flex; align-items: center; justify-content: space-between; gap: 18px; padding: 12px 0; margin: 0; cursor: pointer; }
.xp-switch strong { display: block; }
.xp-switch small, .xp-field small { display: block; color: var(--muted); font-size: 12.5px; }
.xp-switch input { appearance: none; -webkit-appearance: none; flex-shrink: 0; width: 46px; height: 26px; margin: 0; border-radius: 99px;
      background: #cbc7da; position: relative; cursor: pointer; transition: background .15s; }
.xp-switch input::after { content: ""; position: absolute; top: 3px; left: 3px; width: 20px; height: 20px; border-radius: 50%; background: #fff; transition: transform .15s; }
.xp-switch input:checked { background: var(--p); }
.xp-switch input:checked::after { transform: translateX(20px); }

.xp-two { display: grid; grid-template-columns: 1fr 1fr; gap: 18px; }
.xp-field label { display: block; margin-bottom: 7px; font-weight: 700; }
.xp-input { display: flex; align-items: center; border: 1px solid #d8d4e6; border-radius: 12px; overflow: hidden; margin-bottom: 6px; }
.xp-input:focus-within { border-color: var(--p); box-shadow: 0 0 0 3px #ddd0fb; }
.xp-input input { flex: 1; min-width: 0; width: 100%; border: 0; outline: 0; padding: 11px 14px; font-size: 18px; font-weight: 700; color: var(--ink); }
.xp-input span { padding: 0 14px; color: var(--muted); font-weight: 600; }
.xp-input button { width: 46px; align-self: stretch; border: 0; background: var(--p-soft); color: var(--p-dark); font-size: 20px; cursor: pointer; }
.xp-input input[type=number] { -moz-appearance: textfield; }
.xp-input input::-webkit-inner-spin-button { -webkit-appearance: none; }

.xp-choices { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
.xp-fields { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 10px; }
.xp-option { position: relative; margin: 0; cursor: pointer; }
.xp-option input { position: absolute; opacity: 0; }
.xp-option > span { display: flex; align-items: center; gap: 11px; height: 100%; padding: 13px 14px; border: 1.5px solid var(--line); border-radius: 12px; transition: border-color .15s, background .15s; }
.xp-option i { width: 20px; text-align: center; color: var(--muted); }
.xp-option small { display: block; color: var(--muted); font-size: 12.5px; }
.xp-option input:checked + span { border-color: var(--p); background: var(--p-soft); }
.xp-option input:checked + span i { color: var(--p); }
.xp-option input:focus-visible + span, .xp-switch input:focus-visible, .xp-btn:focus-visible, .xp-input button:focus-visible { outline: 3px solid #b79cf5; outline-offset: 2px; }

/* The ticket preview */
.xp-side { position: sticky; top: 20px; }
.xp-ticket { border-radius: 18px; background: var(--p-dark); color: #fff; overflow: hidden; }
.xp-ticket p { color: #d9ccfb; }
.xp-ticket-top { padding: 22px; }
.xp-price { font-size: 32px; font-weight: 800; letter-spacing: -.02em; margin: 4px 0; font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
.xp-tear { position: relative; border-top: 2px dashed #8b6fd6; }
.xp-tear::before, .xp-tear::after { content: ""; position: absolute; top: -12px; width: 22px; height: 22px; border-radius: 50%; background: #f6f5fa; }
.xp-tear::before { left: -12px; } .xp-tear::after { right: -12px; }
.xp-ticket-bottom { padding: 20px 22px 22px; }
.xp-seats { display: flex; flex-wrap: wrap; gap: 8px; margin: 10px 0; }
.xp-seat { display: grid; place-items: center; width: 34px; height: 34px; border-radius: 50%; border: 1.5px dashed #c4b0f7; }
.xp-seat.is-owner { border: 0; background: #fff; color: var(--p-dark); }
.xp-state { display: inline-block; margin-top: 8px; padding: 3px 12px; border-radius: 99px; background: rgba(255,255,255,.16); font-weight: 700; font-size: 12.5px; }
.xp-ticket.is-on .xp-state { background: #bbf7d0; color: #14532d; }

.xp-actions { display: flex; flex-direction: column; gap: 10px; margin-top: 14px; }
.xp-btn { display: flex; align-items: center; justify-content: center; gap: 8px; min-height: 46px; border-radius: 12px; border: 1px solid var(--line); background: #fff; color: var(--ink); font-weight: 700; text-decoration: none; cursor: pointer; }
.xp-btn.is-primary { border-color: var(--p); background: var(--p); color: #fff; }
.xp-btn.is-primary:hover { background: #5b21b6; }

@media (max-width: 900px) { .xp-layout { grid-template-columns: 1fr; } .xp-side { position: static; } }
@media (max-width: 560px) { .xp-two, .xp-choices { grid-template-columns: 1fr; } .xp-section { padding: 20px 16px; } }
@media (prefers-reduced-motion: reduce) { .xp * { transition: none !important; } }
</style>

<div class="xp">

    <div class="xp-head">
        <h2>{{ $event->title }}</h2>
        <p>Let original ticket holders register extra people.</p>
    </div>

    @if(session('success'))
        <div class="xp-alert" role="status">{{ session('success') }}</div>
    @endif

    @if($errors->any())
        <div class="xp-alert is-error" role="alert">
            <strong>Please correct the following:</strong>
            <ul>
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.events.extra-person.update', $event) }}" class="xp-layout" id="xpForm">
        @csrf
        @method('PUT')

        <div class="xp-panel">

            <div class="xp-section">
                <label class="xp-switch">
                    <span>
                        <strong>Extra Person registration</strong>
                        <small>Turn on to show this option on the event page.</small>
                    </span>
                    <input type="checkbox" name="extra_person_enabled" id="xpEnabled" value="1"
                           {{ old('extra_person_enabled', $event->extra_person_enabled ?? false) ? 'checked' : '' }}>
                </label>
            </div>

            <div class="xp-section">
                <h3>Price and allowance</h3>
                <p>Local and foreign participants pay the same price.</p>

                <div class="xp-two">
                    <div class="xp-field">
                        <label for="xpPrice">Price per extra person</label>
                        <div class="xp-input">
                            <input type="number" id="xpPrice" name="extra_person_price" min="0" max="99999999" step="0.01" required
                                   value="{{ old('extra_person_price', $event->extra_person_price ?? 0) }}">
                            <span>MMK</span>
                        </div>
                        <small>Enter 0 to make it free.</small>
                    </div>

                    <div class="xp-field">
                        <label for="xpAllowance">Extra people per ticket</label>
                        <div class="xp-input">
                            <button type="button" data-step="-1" aria-label="Decrease">−</button>
                            <input type="number" id="xpAllowance" name="extra_person_allowance" min="0" max="100" step="1" required
                                   value="{{ old('extra_person_allowance', $event->extra_person_allowance ?? 0) }}" style="text-align:center">
                            <button type="button" data-step="1" aria-label="Increase">+</button>
                        </div>
                        <small>The most one original ticket can add.</small>
                    </div>
                </div>
            </div>

            <div class="xp-section">
                <h3>Ticket category</h3>
                <p>Which category does the extra person get?</p>

                <div class="xp-choices" role="radiogroup" aria-label="Ticket category">
                    <label class="xp-option">
                        <input type="radio" name="extra_person_category_mode" value="same" {{ $categoryMode === 'same' ? 'checked' : '' }} required>
                        <span><i class="fa-solid fa-link" aria-hidden="true"></i>
                            <span><strong>Same as original</strong><small>Follows the ticket holder.</small></span></span>
                    </label>
                    <label class="xp-option">
                        <input type="radio" name="extra_person_category_mode" value="select" {{ $categoryMode === 'select' ? 'checked' : '' }}>
                        <span><i class="fa-solid fa-list-check" aria-hidden="true"></i>
                            <span><strong>Customer chooses</strong><small>Any category in this event.</small></span></span>
                    </label>
                </div>
            </div>

            <div class="xp-section">
                <h3>Capacity</h3>
                @foreach($switches as $name => [$title, $help])
                    <label class="xp-switch">
                        <span><strong>{{ $title }}</strong><small>{{ $help }}</small></span>
                        <input type="checkbox" name="{{ $name }}" value="1" {{ old($name, $event->{$name} ?? true) ? 'checked' : '' }}>
                    </label>
                @endforeach
            </div>

            <div class="xp-section">
                <h3>Extra questions</h3>
                <p>Basic details such as name and NRC / passport are always collected. If T-shirt size is off, no shirt is reserved for extra people.</p>

                <div class="xp-fields">
                    @foreach($availableFields as $field => [$label, $icon])
                        <label class="xp-option">
                            <input type="checkbox" name="extra_person_enabled_fields[]" value="{{ $field }}"
                                   {{ in_array($field, $selectedFields, true) ? 'checked' : '' }}>
                            <span><i class="fa-solid {{ $icon }}" aria-hidden="true"></i>{{ $label }}</span>
                        </label>
                    @endforeach
                </div>
            </div>

        </div>

        <aside class="xp-side">
            <div class="xp-ticket" id="xpTicket">
                <div class="xp-ticket-top">
                    <p>Each extra person pays</p>
                    <div class="xp-price" id="xpPricePreview"></div>
                    <span class="xp-state" id="xpState"></span>
                </div>
                <div class="xp-tear"></div>
                <div class="xp-ticket-bottom">
                    <p>One original ticket</p>
                    <div class="xp-seats" id="xpSeats" aria-hidden="true"></div>
                    <p id="xpSummary" aria-live="polite"></p>
                </div>
            </div>

            <div class="xp-actions">
                <button type="submit" class="xp-btn is-primary">
                    <i class="fa-solid fa-check" aria-hidden="true"></i> Save settings
                </button>
                <a href="{{ route('admin.events.index') }}" class="xp-btn">Back to events</a>
            </div>
        </aside>
    </form>
</div>

<script>
(function () {
    const byId = id => document.getElementById(id);
    const price = byId('xpPrice'), allowance = byId('xpAllowance'), enabled = byId('xpEnabled');

    function preview() {
        const amount = Math.max(0, parseFloat(price.value) || 0);
        const count = Math.min(100, Math.max(0, parseInt(allowance.value, 10) || 0));

        byId('xpPricePreview').textContent = amount ? amount.toLocaleString('en-US') + ' MMK' : 'Free';
        byId('xpState').textContent = enabled.checked ? 'On' : 'Off';
        byId('xpTicket').classList.toggle('is-on', enabled.checked);

        byId('xpSeats').innerHTML = '<span class="xp-seat is-owner"><i class="fa-solid fa-user"></i></span>' +
            '<span class="xp-seat"><i class="fa-solid fa-plus"></i></span>'.repeat(Math.min(count, 10));

        byId('xpSummary').textContent = count
            ? 'can add up to ' + count + (count === 1 ? ' extra person.' : ' extra people.')
            : 'cannot add anyone. Set at least 1.';
    }

    document.querySelectorAll('[data-step]').forEach(button => button.addEventListener('click', () => {
        const next = (parseInt(allowance.value, 10) || 0) + Number(button.dataset.step);
        allowance.value = Math.min(100, Math.max(0, next));
        preview();
    }));

    byId('xpForm').addEventListener('input', preview);
    byId('xpForm').addEventListener('change', preview);
    preview();
})();
</script>

@endsection