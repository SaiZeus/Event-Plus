@extends('layouts.master')

@section('title', $event->title)

@section('content')

@php
    /*
    |--------------------------------------------------------------------------
    | View state
    |--------------------------------------------------------------------------
    */
    $date     = $event->event_date ? \Carbon\Carbon::parse($event->event_date) : null;
    $hasTime  = $date && $date->format('His') !== '000000';

    $statusKey  = $event->status === 'live' ? 'live' : ($event->status === 'upcoming' ? 'upcoming' : 'ended');
    $statusText = ['live' => __('Live now'), 'upcoming' => __('Upcoming'), 'ended' => __('Ended')][$statusKey];

    $soldOut  = $isEventSoldOut ?? false;
    $minPrice = $event->ticketCategories->min('local_price');
    $hasMap   = (bool) ($event->latitude && $event->longitude);

    $posterUrl = $event->image
        ? asset('storage/' . $event->image)
        : asset('assets/img/about/img06.jpg');

    $phoneHref = $event->creator_phone ? preg_replace('/[^0-9+]/', '', $event->creator_phone) : null;

    $summary = \Illuminate\Support\Str::limit(strip_tags($event->description ?? ''), 300);

    // GROUP BUY: active deals prepared by EventController@show.
    $groupBuys     = collect(); // no group deals on this page
    $categoryNames = $event->ticketCategories->pluck('name', 'id');
    $formatMoney   = fn ($amount) => rtrim(rtrim(number_format((float) $amount, 2), '0'), '.');

    // EXTRA PERSON: only offered once the event enables it AND the verify route exists.
    $extraPersonRoute = 'events.extra-person.verify';
    $showExtraPerson  = (bool) $event->extra_person_enabled
        && \Illuminate\Support\Facades\Route::has($extraPersonRoute);

    // "Add to calendar" (Google Calendar) for events that haven't finished
    $calendarUrl = null;
    if ($date && in_array($statusKey, ['live', 'upcoming'], true)) {
        $calendarParams = [
            'action'   => 'TEMPLATE',
            'text'     => $event->title,
            'details'  => $summary,
            'location' => $event->location,
        ];

        if ($hasTime) {
            $calendarParams['dates'] = $date->format('Ymd\THis') . '/' . $date->copy()->addHours(2)->format('Ymd\THis');
            $calendarParams['ctz']   = config('app.timezone');
        } else {
            $calendarParams['dates'] = $date->format('Ymd') . '/' . $date->copy()->addDay()->format('Ymd');
        }

        $calendarUrl = 'https://calendar.google.com/calendar/render?' . http_build_query(array_filter($calendarParams));
    }
@endphp

<div class="ev">

    {{-- =========================================================
    HERO
    ========================================================= --}}

    <header class="ev-hero">

        <div class="container">

            <a href="{{ route('deals.index') }}" class="ev-back">
                <i class="fas fa-chevron-left" aria-hidden="true"></i>
                <span>{{ __('All deals') }}</span>
            </a>

            <div class="row ev-hero__row">

                <div class="col-lg-7">

                    <span class="ev-badge ev-badge--{{ $statusKey }}">
                        <span class="ev-badge__dot" aria-hidden="true"></span>
                        {{ $statusText }}
                    </span>

                    <h1 class="ev-title">{{ $event->title }}</h1>

                    <ul class="ev-chips">

                        @if($date)
                            <li>
                                <i class="fas fa-calendar-alt" aria-hidden="true"></i>
                                <span>{{ $date->format('D, d M Y') }}@if($hasTime), {{ $date->format('g:i A') }}@endif</span>
                            </li>
                        @endif

                        @if(filled($event->location))
                            <li>
                                <i class="fas fa-map-marker-alt" aria-hidden="true"></i>
                                <span>{{ $event->location }}</span>
                            </li>
                        @endif

                    </ul>

                    @if($event->creator_name)
                        <p class="ev-by">{{ __('Organised by') }} <strong>{{ $event->creator_name }}</strong></p>
                    @endif

                    <div class="ev-actions">

                        @if($statusKey === 'live' && ! $soldOut && $event->ticketCategories->isNotEmpty())
                            <a href="#tickets" class="ev-btn ev-btn--primary">
                                <span>{{ __('Get tickets') }}</span>
                                <i class="fas fa-chevron-down" aria-hidden="true"></i>
                            </a>
                        @endif

                        @if($calendarUrl)
                            <a href="{{ $calendarUrl }}" class="ev-btn ev-btn--ghost" target="_blank" rel="noopener">
                                <i class="fas fa-calendar-plus" aria-hidden="true"></i>
                                <span>{{ __('Add to calendar') }}</span>
                            </a>
                        @endif

                    </div>

                </div>

                <div class="col-lg-5">

                    <div class="ev-ticket-wrap">

                        <article class="ev-ticket" aria-label="{{ $event->title }} ticket">

                            <div class="ev-ticket__media">
                                <img src="{{ $posterUrl }}" alt="{{ $event->title }}">
                            </div>

                            <div class="ev-ticket__stub">

                                @if($statusKey === 'live' && $soldOut)

                                    <p class="ev-stub__label">{{ __('Tickets') }}</p>
                                    <p class="ev-stub__value">{{ __('Sold out') }}</p>

                                @elseif($statusKey === 'live' && $minPrice !== null)

                                    <p class="ev-stub__label">{{ __('Tickets from') }}</p>
                                    <p class="ev-stub__value">{{ number_format($minPrice) }} <small>{{ __('MMK') }}</small></p>

                                @elseif($statusKey === 'upcoming')

                                    <p class="ev-stub__label">{{ __('Registration') }}</p>
                                    <p class="ev-stub__value ev-stub__value--sm">{{ __('Opens when the event goes live') }}</p>

                                @elseif($statusKey === 'ended')

                                    <p class="ev-stub__value ev-stub__value--sm">{{ __('This event has ended') }}</p>

                                @else

                                    <p class="ev-stub__value ev-stub__value--sm">{{ __('Tickets to be announced') }}</p>

                                @endif

                            </div>

                        </article>

                    </div>

                </div>

            </div>

        </div>

    </header>


    {{-- =========================================================
    MAIN CONTENT
    ========================================================= --}}

    <main class="ev-main">

        <div class="container">

            <div class="ev-stack">

                {{-- ABOUT + FACTS --}}
                <div class="row g-4">

                    <div class="col-lg-8">

                        <section class="ev-card h-100">

                            <h2 class="ev-h">{{ __('About this event') }}</h2>

                            <div class="ev-prose">{!! nl2br(e($event->description)) !!}</div>

                        </section>

                    </div>

                    <div class="col-lg-4">

                        <aside class="ev-card ev-facts h-100" aria-label="{{ __('Event details') }}">

                            <h2 class="ev-h">{{ __('Event details') }}</h2>

                            <dl>

                                @if($date)
                                    <div class="ev-fact">
                                        <span class="ev-fact__icon" aria-hidden="true"><i class="fas fa-calendar-alt"></i></span>
                                        <div>
                                            <dt>{{ __('Date') }}</dt>
                                            <dd>{{ $date->format('l, d F Y') }}</dd>
                                        </div>
                                    </div>
                                @endif

                                @if($hasTime)
                                    <div class="ev-fact">
                                        <span class="ev-fact__icon" aria-hidden="true"><i class="fas fa-clock"></i></span>
                                        <div>
                                            <dt>{{ __('Time') }}</dt>
                                            <dd>{{ $date->format('g:i A') }}</dd>
                                        </div>
                                    </div>
                                @endif

                                @if(filled($event->location))
                                    <div class="ev-fact">
                                        <span class="ev-fact__icon" aria-hidden="true"><i class="fas fa-map-marker-alt"></i></span>
                                        <div>
                                            <dt>{{ __('Location') }}</dt>
                                            <dd>{{ $event->location }}</dd>
                                        </div>
                                    </div>
                                @endif

                                @if($event->creator_name)
                                    <div class="ev-fact">
                                        <span class="ev-fact__icon" aria-hidden="true"><i class="fas fa-user-circle"></i></span>
                                        <div>
                                            <dt>{{ __('Organiser') }}</dt>
                                            <dd>{{ $event->creator_name }}</dd>
                                        </div>
                                    </div>
                                @endif

                                @if($event->creator_phone)
                                    <div class="ev-fact">
                                        <span class="ev-fact__icon" aria-hidden="true"><i class="fas fa-phone-alt"></i></span>
                                        <div>
                                            <dt>{{ __('Phone') }}</dt>
                                            <dd><a href="tel:{{ $phoneHref }}">{{ $event->creator_phone }}</a></dd>
                                        </div>
                                    </div>
                                @endif

                                @if($event->creator_email)
                                    <div class="ev-fact">
                                        <span class="ev-fact__icon" aria-hidden="true"><i class="fas fa-envelope"></i></span>
                                        <div>
                                            <dt>{{ __('Email') }}</dt>
                                            <dd><a href="mailto:{{ $event->creator_email }}">{{ $event->creator_email }}</a></dd>
                                        </div>
                                    </div>
                                @endif

                            </dl>

                        </aside>

                    </div>

                </div>


                {{-- WHAT'S INCLUDED --}}
                @if($event->items && $event->items->count() > 0)

                    <section class="ev-card">

                        <h2 class="ev-h">{{ __('What\'s included with your entry') }}</h2>

                        <div class="row g-3">

                            @foreach($event->items as $item)

                                @php $itemTitle = $item->title ?? __('Event perk'); @endphp

                                <div class="col-6 col-md-4 col-lg-3">

                                    <div class="ev-item">

                                        @if($item->image)
                                            <button
                                                type="button"
                                                class="event-item-image-button"
                                                data-image="{{ asset('storage/' . $item->image) }}"
                                                data-title="{{ $itemTitle }}"
                                                aria-label="View larger image: {{ $itemTitle }}"
                                            >
                                                <img
                                                    src="{{ asset('storage/' . $item->image) }}"
                                                    alt=""
                                                    loading="lazy"
                                                >
                                            </button>
                                        @else
                                            <div class="ev-item__placeholder" aria-hidden="true">
                                                <i class="fas fa-box-open"></i>
                                            </div>
                                        @endif

                                        <p class="ev-item__title">{{ $itemTitle }}</p>

                                    </div>

                                </div>

                            @endforeach

                        </div>

                    </section>

                @endif


                {{-- MAP --}}
                @if($hasMap)

                    <section class="ev-card" id="location">

                        <div class="ev-map-head">

                            <h2 class="ev-h mb-0">{{ __('Location') }}</h2>

                            <a
                                class="ev-btn ev-btn--outline ev-btn--sm"
                                href="https://www.google.com/maps/dir/?api=1&destination={{ $event->latitude }},{{ $event->longitude }}"
                                target="_blank"
                                rel="noopener"
                            >
                                <i class="fas fa-location-arrow" aria-hidden="true"></i>
                                <span>{{ __('Get directions') }}</span>
                            </a>

                        </div>

                        <div id="event-details-map" role="region" aria-label="{{ __('Map showing the event location') }}"></div>

                        @if(filled($event->location))
                            <p class="ev-map-address">
                                <i class="fas fa-map-marker-alt" aria-hidden="true"></i>
                                <span>{{ $event->location }}</span>
                            </p>
                        @endif

                    </section>

                @endif


                {{-- TICKETS --}}
                <section id="tickets" class="ev-tickets" aria-label="{{ __('Tickets') }}">

                    @if($errors->any())
                        <div class="ev-callout ev-callout--error" role="alert">
                            <span class="ev-callout__icon" aria-hidden="true"><i class="fas fa-exclamation-circle"></i></span>
                            <div>
                                <h2>{{ __('Check your details') }}</h2>
                                <ul>
                                    @foreach($errors->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        </div>
                    @endif

                    @if($event->status === 'live')

                        @if($soldOut)

                            <div class="ev-callout ev-callout--error">
                                <span class="ev-callout__icon" aria-hidden="true"><i class="fas fa-ticket-alt"></i></span>
                                <div>
                                    <h2>{{ __('This event is sold out') }}</h2>
                                    <p>{{ __('Every ticket has been taken, so registration is closed for now.') }}</p>
                                </div>
                            </div>

                        @elseif($event->ticketCategories->isEmpty())

                            <div class="ev-callout">
                                <span class="ev-callout__icon" aria-hidden="true"><i class="fas fa-ticket-alt"></i></span>
                                <div>
                                    <h2>{{ __('No tickets on sale yet') }}</h2>
                                    <p>{{ __('The organiser hasn\'t added ticket types for this event. Please check back soon.') }}</p>
                                </div>
                            </div>

                        @else

                            {{-- STEP 1: CHOOSE TICKETS --}}
                            <div class="ev-card">

                                <div class="ev-steps" id="ev-steps" data-step="1">

                                    <span class="ev-step" data-s="1">
                                        <span class="ev-step__n">1</span>
                                        {{ __('Choose tickets') }}
                                    </span>

                                    <span class="ev-steps__line" aria-hidden="true"></span>

                                    <span class="ev-step" data-s="2">
                                        <span class="ev-step__n">2</span>
                                        {{ __('Participant details') }}
                                    </span>

                                </div>

                                <h2 class="ev-h">{{ __('Add a guest / partner') }}</h2>
                                    <div class="alert alert-warning d-flex gap-2 align-items-start" role="note">
                                        <i class="fas fa-exclamation-circle mt-1" aria-hidden="true"></i>
                                        <div>
                                            <strong>{{ __('Please note') }}:</strong>
                                            {{ __('Guest / Partner tickets do not include all the items given with original tickets, such as a T-shirt or medal.') }}
                                        </div>
                                    </div>

                                @if($showExtraPerson)
                                    <div class="ev-xp" id="extra-person-panel">
                                        <div class="ev-registration-modes" role="group" aria-label="{{ __('Do you already have a ticket?') }}">
                                            <button type="button" class="ev-registration-mode is-active" data-way="have" aria-pressed="true">
                                                <i class="fas fa-ticket-alt" aria-hidden="true"></i>
                                                <span><strong>{{ __('I already have a ticket') }}</strong><small>{{ __('Verify it, then add your guest / partner') }}</small></span>
                                            </button>
                                            <button type="button" class="ev-registration-mode" data-way="together" aria-pressed="false">
                                                <i class="fas fa-user-friends" aria-hidden="true"></i>
                                                <span><strong>{{ __('Buy both together') }}</strong><small>{{ __('Your ticket and your guest / partner ticket') }}</small></span>
                                            </button>
                                        </div>

                                        <div id="xp-have">
                                        <label for="xp-nationality" class="form-label">{{ __('Original ticket holder nationality') }}</label>
                                        <select id="xp-nationality" class="form-select mb-3">
                                            <option value="Myanmar">{{ __('Myanmar') }}</option>
                                            <option value="Foreigner">{{ __('Foreigner') }}</option>
                                        </select>

                                        <div id="xp-nrc-box">
                                            <label class="form-label">{{ __('NRC number') }}</label>
                                            <div class="row g-2">
                                                <div class="col-6 col-md-3">
                                                    <select id="xp-state" class="form-select" aria-label="{{ __('NRC state') }}">
                                                        <option value="">{{ __('State') }}</option>
                                                    <option value="1">၁/</option>
                                                    <option value="2">၂/</option>
                                                    <option value="3">၃/</option>
                                                    <option value="4">၄/</option>
                                                    <option value="5">၅/</option>
                                                    <option value="6">၆/</option>
                                                    <option value="7">၇/</option>
                                                    <option value="8">၈/</option>
                                                    <option value="9">၉/</option>
                                                    <option value="10">၁၀/</option>
                                                    <option value="11">၁၁/</option>
                                                    <option value="12">၁၂/</option>
                                                    <option value="13">၁၃/</option>
                                                    <option value="14">၁၄/</option>
                                                    </select>
                                                </div>
                                                <div class="col-6 col-md-3">
                                                    <select id="nrc_district_xp" class="form-select" aria-label="{{ __('NRC district') }}">
                                                        <option value="">{{ __('District') }}</option>
                                                    </select>
                                                </div>
                                                <div class="col-6 col-md-3">
                                                    <select id="xp-type" class="form-select" aria-label="{{ __('NRC type') }}">
                                                        <option value="">{{ __('Type') }}</option>
                                                    <option value="နိုင်">နိုင်</option>
                                                    <option value="ဧည့်">ဧည့်</option>
                                                    <option value="စ">စ</option>
                                                    <option value="ပြု">ပြု</option>
                                                    <option value="သ">သ</option>
                                                    <option value="သီ">သီ</option>
                                                    </select>
                                                </div>
                                                <div class="col-6 col-md-3">
                                                    <input type="text" id="xp-number" class="form-control" inputmode="numeric" maxlength="6" placeholder="123456" aria-label="{{ __('NRC number, 6 digits') }}">
                                                </div>
                                            </div>
                                        </div>

                                        <div id="xp-passport-box" hidden>
                                            <label for="xp-passport" class="form-label">{{ __('Passport number') }}</label>
                                            <input type="text" id="xp-passport" class="form-control" maxlength="100" autocomplete="off" placeholder="{{ __('Passport no.') }}">
                                        </div>

                                        {{-- The full NRC or passport that gets verified --}}
                                        <input type="hidden" id="extra-person-sponsor-nrc">

                                        <button type="button" id="verify-extra-person-sponsor" class="ev-btn ev-btn--primary ev-btn--sm mt-3">{{ __('Verify original ticket') }}</button>

                                        <div id="extra-person-verification-message" class="mt-2 small" role="status" aria-live="polite"></div>
                                        </div>

                                        <div id="xp-together" hidden>
                                            <label for="xp-own-category" class="form-label">{{ __('Your ticket type') }}</label>
                                            <select id="xp-own-category" class="form-select">
                                                <option value="">{{ __('Choose your ticket') }}</option>
                                                @foreach($event->ticketCategories as $category)
                                                    @php $full = $category->capacity !== null && $category->tickets_sold >= $category->capacity; @endphp
                                                    <option value="{{ $category->id }}" @disabled($full)>
                                                        {{ $category->name }}: {{ $formatMoney($category->local_price) }} {{ __('MMK') }}{{ $full ? ' (' . __('sold out') . ')' : '' }}
                                                    </option>
                                                @endforeach
                                            </select>
                                            <p class="small text-muted mt-2 mb-0">{{ __('Then choose your guest / partner tickets below.') }}</p>
                                        </div>
                                    </div>
                                @endif

                                <div class="ev-cats" id="ev-ticket-categories">

                                    @foreach($event->ticketCategories as $category)

                                        @php
                                            $categoryRemaining = $category->capacity !== null
                                                ? max(0, $category->capacity - $category->tickets_sold)
                                                : null;

                                            $eventRemainingForCategory = $overallTicketsRemaining !== null
                                                ? $overallTicketsRemaining
                                                : null;

                                            if ($categoryRemaining !== null && $eventRemainingForCategory !== null) {
                                                $categoryMax = min($categoryRemaining, $eventRemainingForCategory);
                                            } elseif ($categoryRemaining !== null) {
                                                $categoryMax = $categoryRemaining;
                                            } elseif ($eventRemainingForCategory !== null) {
                                                $categoryMax = $eventRemainingForCategory;
                                            } else {
                                                $categoryMax = 999;
                                            }

                                            $isCategorySoldOut = $categoryMax <= 0;
                                        @endphp

                                        <div class="ev-cat {{ $isCategorySoldOut ? 'is-soldout' : '' }}">

                                            <div class="ev-cat__shape">

                                                <div class="ev-cat__main">

                                                    <h3 class="ev-cat__name">{{ $category->name }}</h3>

                                                    <p class="ev-cat__price">{{ number_format($category->local_price) }} {{ __('MMK') }}</p>

                                                    @if($isCategorySoldOut)
                                                        <span class="ev-tag ev-tag--out">{{ __('Sold out') }}</span>
                                                    @elseif($categoryRemaining !== null)
                                                        <span class="ev-tag {{ $categoryRemaining <= 10 ? 'ev-tag--low' : '' }}">
                                                            {{ __($categoryRemaining <= 10 ? 'Only :count left' : ':count left', ['count' => $categoryRemaining]) }}
                                                        </span>
                                                    @endif

                                                </div>

                                                <div class="ev-cat__stub">

                                                    <div class="ev-stepper" role="group" aria-label="Quantity for {{ $category->name }}">

                                                        <button
                                                            class="btn-minus"
                                                            type="button"
                                                            data-id="{{ $category->id }}"
                                                            aria-label="Remove one {{ $category->name }} ticket"
                                                        >
                                                            <i class="fas fa-minus" aria-hidden="true"></i>
                                                        </button>

                                                        <input
                                                            type="number"
                                                            class="ticket-qty"
                                                            id="qty-{{ $category->id }}"
                                                            data-id="{{ $category->id }}"
                                                            data-name="{{ $category->name }}"
                                                            data-local-price="{{ $category->local_price }}"
                                                            data-foreign-price="{{ $category->foreign_price ?? '' }}"
                                                            data-max="{{ $categoryMax }}"
                                                            data-event-max="{{ $overallTicketsRemaining !== null ? $overallTicketsRemaining : 999 }}"
                                                            value="0"
                                                            min="0"
                                                            readonly
                                                            aria-label="{{ $category->name }} quantity"
                                                        >

                                                        <button
                                                            class="btn-plus"
                                                            type="button"
                                                            data-id="{{ $category->id }}"
                                                            aria-label="Add one {{ $category->name }} ticket"
                                                            @if($isCategorySoldOut) disabled @endif
                                                        >
                                                            <i class="fas fa-plus" aria-hidden="true"></i>
                                                        </button>

                                                    </div>

                                                </div>

                                            </div>

                                        </div>

                                    @endforeach

                                </div>

                                {{-- GROUP BUY: optional deals --}}
                                @if($groupBuys->isNotEmpty())

                                    <div class="ev-gb" id="ev-gb">

                                        <div class="ev-gb__head">
                                            <h3>{{ __('Choose your Group Buy deal') }}</h3>
                                            <p>Select a deal to automatically add its minimum number of tickets. You can add more tickets afterward; your selected deal will stay the same.</p>
                                        </div>

                                        <div class="ev-gb__list">

                                            @foreach($groupBuys as $deal)

                                                @php
                                                    $dealQty  = (int) $deal['quantity'];
                                                    $dealName = filled($deal['name']) ? $deal['name'] : $dealQty . ' ' . __('tickets');
                                                    $dealDiscountType = $deal['discount_type'] ?? 'fixed';
                                                    $dealDiscountText = $dealDiscountType === 'percentage'
                                                        ? $formatMoney($deal['discount_amount']) . '%'
                                                        : $formatMoney($deal['discount_amount']) . ' MMK';

                                                    if ($deal['ticket_scope'] === 'selected_categories') {
                                                        $dealScopeNames = collect($deal['allowed_ticket_category_ids'] ?? [])
                                                            ->map(fn ($id) => $categoryNames[$id] ?? null)
                                                            ->filter()
                                                            ->implode(', ');

                                                        $dealScopeText = __('Mix of:') . ' ' . $dealScopeNames;
                                                    } else {
                                                        $dealScopeText = __('All the same ticket type');
                                                    }
                                                @endphp

                                                <button
                                                    type="button"
                                                    class="ev-gb-deal"
                                                    data-deal-id="{{ $deal['id'] }}"
                                                    aria-pressed="false"
                                                >
                                                    <span class="ev-gb-deal__name">{{ $dealName }}</span>
                                                    <span class="ev-gb-deal__save">{{ __('Save') }} {{ $dealDiscountText }} / {{ __('ticket') }}</span>
                                                    <span class="ev-gb-deal__meta">{{ __('Minimum') }} {{ $dealQty }} {{ __('tickets') }}. {{ $dealScopeText }}.</span>
                                                    <span class="ev-gb-deal__state">{{ __('Select') }}</span>
                                                </button>

                                            @endforeach

                                        </div>

                                        <p class="ev-gb__status" id="ev-gb-status" role="status" aria-live="polite" hidden></p>

                                        <button type="button" class="ev-gb__clear" id="ev-gb-clear" hidden>{{ __('Remove group buy') }}</button>

                                    </div>

                                @endif

                            </div>

                            {{-- STEP 2: PARTICIPANT DETAILS --}}
                            <div id="checkout-section" style="display: none;">

                                <form
                                    action="{{ route('events.waiver', $event) }}"
                                    method="POST"
                                    id="checkout-form"
                                >
                                    @csrf

                                    <input type="hidden" name="event_id" id="event_id" value="{{ $event->id }}">

                                    {{-- GROUP BUY: selected deal and customer-entered group name --}}
                                    <input type="hidden" name="group_buy_id" id="group_buy_id" value="" disabled>

                                    {{-- EXTRA PERSON: sent only after the sponsor is verified --}}
                                    <input type="hidden" name="registration_type" id="registration_type" value="extra_person" disabled>
                                    <input type="hidden" name="sponsor_attendee_id" id="extra-person-sponsor-id" value="" disabled>
                                    <input type="hidden" name="sponsor_nrc_passport" id="extra-person-sponsor-nrc-value" value="" disabled>

                                    <h2 class="ev-h ev-h--plain">{{ __('Participant details') }}</h2>

                                    <div id="group-name-field" class="mb-4" style="display: none;">
                                        <label for="group_name" class="form-label">{{ __('Group name') }} <span class="required-star">*</span></label>
                                        <input
                                            type="text"
                                            name="group_name"
                                            id="group_name"
                                            class="form-control"
                                            maxlength="255"
                                            placeholder="{{ __('Enter your group or team name') }}"
                                            disabled
                                        >
                                        <small class="text-muted">{{ __('This name will identify your group registration.') }}</small>
                                    </div>

                                    <div id="attendee-forms-container"></div>

                                    <div class="checkout-summary">

                                        <div class="row align-items-center g-3">

                                            <div class="col-md-6">
                                                <p class="ev-summary-note">
                                                    {{ __('Check each participant\'s details before you continue. The next step is the waiver.') }}
                                                </p>
                                            </div>

                                            <div class="col-md-6">

                                                <div class="summary-line">
                                                    <span>{{ __('Subtotal') }}</span>
                                                    <span class="fw-bold"><span id="subtotal-amount">0</span> {{ __('MMK') }}</span>
                                                </div>

                                                <div class="summary-line summary-line--discount" id="discount-row" style="display: none;">
                                                    <span id="discount-label">{{ __('Discount') }}</span>
                                                    <span class="fw-bold">- <span id="discount-amount">0</span> {{ __('MMK') }}</span>
                                                </div>

                                                <div class="summary-line total-line">
                                                    <span>{{ __('Total') }}</span>
                                                    <span class="ev-total"><span id="grand-total">0</span> {{ __('MMK') }}</span>
                                                </div>

                                                <button type="submit" class="ev-btn ev-btn--primary ev-btn--block payment-btn">
                                                    <span>{{ __('Continue to waiver') }}</span>
                                                    <i class="fas fa-chevron-right" aria-hidden="true"></i>
                                                </button>

                                            </div>

                                        </div>

                                    </div>

                                </form>

                            </div>

                        @endif

                    @elseif($event->status === 'upcoming')

                        <div class="ev-callout">
                            <span class="ev-callout__icon" aria-hidden="true"><i class="fas fa-clock"></i></span>
                            <div>
                                <h2>{{ __('Registration isn\'t open yet') }}</h2>
                                <p>{{ __('Tickets go on sale when the event goes live. Check back then to book your place.') }}</p>
                            </div>
                        </div>

                    @else

                        <div class="ev-callout">
                            <span class="ev-callout__icon" aria-hidden="true"><i class="fas fa-flag-checkered"></i></span>
                            <div>
                                <h2>{{ __('This event has ended') }}</h2>
                                <p>{{ __('Registration is closed. See what\'s coming up next.') }}</p>
                                <a href="{{ url('/') }}#events-section" class="ev-btn ev-btn--outline ev-btn--sm">{{ __('Browse events') }}</a>
                            </div>
                        </div>

                    @endif

                </section>

            </div>

        </div>

    </main>


    {{-- FLOATING SELECTION BAR (appears after you pick tickets) --}}
    @if($event->status === 'live' && ! $soldOut && $event->ticketCategories->isNotEmpty())
        <div class="ev-bar" id="ev-bar" aria-hidden="true">
            <div class="ev-bar__info">
                <strong id="ev-bar-count">{{ __('0 tickets') }}</strong>
                <span><span id="ev-bar-total">0</span> {{ __('MMK') }}</span>
            </div>
            <a href="#checkout-section" class="ev-btn ev-btn--primary ev-btn--sm">{{ __('Add details') }}</a>
        </div>
    @endif


    {{-- IMAGE MODAL --}}
    <div
        id="event-image-modal"
        class="event-image-modal"
        role="dialog"
        aria-modal="true"
        aria-label="{{ __('Image preview') }}"
        aria-hidden="true"
    >
        <div class="event-image-modal-content">
            <button type="button" class="event-image-modal-close" id="event-image-modal-close" aria-label="{{ __('Close image') }}">
                <i class="fas fa-times" aria-hidden="true"></i>
            </button>
            <img id="event-modal-image" src="" alt="">
            <div id="event-modal-title" class="event-image-modal-title"></div>
        </div>
    </div>

</div>

@endsection


{{-- =========================================================
STYLES
========================================================= --}}

@push('styles')

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css" crossorigin="anonymous" referrerpolicy="no-referrer">
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,600;12..96,800&display=swap" rel="stylesheet">

<style>

/* =========================================================
   TOKENS (shared look with the home page)
========================================================= */

.ev {
    --ev-ink: #17122b;
    --ev-muted: #6b6580;
    --ev-pink: #db2777;
    --ev-pink-dark: #be185d;
    --ev-violet: #7c3aed;
    --ev-live: #e11d48;
    --ev-line: #e6e1f3;
    --ev-field: #d9d3ea;
    --ev-bg: #faf8ff;
    --ev-display: 'Bricolage Grotesque', system-ui, -apple-system, 'Segoe UI', sans-serif;

    color: var(--ev-ink);
}

html {
    scroll-behavior: smooth;
}

.ev [id] {
    scroll-margin-top: 90px;
}


/* =========================================================
   HERO
========================================================= */

.ev-hero {
    position: relative;
    padding: clamp(1.25rem, 3vw, 2rem) 0 clamp(4.5rem, 9vw, 7rem);
    overflow-x: clip;
    background:
        radial-gradient(55% 80% at 88% 40%, rgba(124, 58, 237, 0.42), transparent 70%),
        var(--ev-ink);
    color: #fff;
}

.ev-hero__row {
    align-items: center;
    row-gap: 3rem;
}

.ev-back {
    display: inline-flex;
    align-items: center;
    gap: 0.6rem;
    min-height: 2.75rem;
    margin-bottom: 1.25rem;
    color: rgba(255, 255, 255, 0.82);
    font-size: 0.95rem;
    font-weight: 600;
    text-decoration: none;
    transition: color 0.2s ease;
}

.ev-back:hover {
    color: #fff;
}

.ev-back i {
    font-size: 0.75rem;
}

.ev-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.55rem;
    padding: 0.4rem 0.95rem;
    border: 1px solid rgba(255, 255, 255, 0.22);
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.08);
    font-size: 0.9rem;
    font-weight: 600;
    line-height: 1.2;
}

.ev-badge__dot {
    width: 0.55rem;
    height: 0.55rem;
    border-radius: 50%;
    background: #c4b5fd;
}

.ev-badge--live .ev-badge__dot {
    background: #ff3b5c;
    animation: ev-pulse 1.8s ease-out infinite;
}

.ev-badge--ended .ev-badge__dot {
    background: #8b86a0;
}

@keyframes ev-pulse {
    0%   { box-shadow: 0 0 0 0 rgba(255, 59, 92, 0.65); }
    100% { box-shadow: 0 0 0 0.65rem rgba(255, 59, 92, 0); }
}

.ev-title {
    margin: 1.15rem 0 1.25rem;
    color: #fff;
    font-family: var(--ev-display);
    font-size: clamp(2.1rem, 5vw, 3.9rem);
    font-weight: 800;
    line-height: 1.04;
    letter-spacing: -0.025em;
    overflow-wrap: anywhere;
    text-wrap: balance;
}

.ev-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 0.75rem;
    margin: 0 0 1.1rem;
    padding: 0;
    list-style: none;
}

.ev-chips li {
    display: inline-flex;
    align-items: center;
    gap: 0.65rem;
    max-width: 100%;
    padding: 0.6rem 1rem;
    border-radius: 14px;
    background: rgba(255, 255, 255, 0.08);
    font-size: 1rem;
    line-height: 1.3;
}

.ev-chips i {
    color: #f9a8d4;
}

.ev-by {
    margin: 0 0 1.75rem;
    color: rgba(255, 255, 255, 0.82);
    font-size: 1rem;
}

.ev-by strong {
    color: #fff;
}

.ev-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 0.75rem;
}


/* ---------- Buttons ---------- */

.ev-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.6rem;
    min-height: 3rem;
    padding: 0.75rem 1.6rem;
    border: 1.5px solid transparent;
    border-radius: 999px;
    background: transparent;
    font-size: 1rem;
    font-weight: 700;
    line-height: 1;
    text-decoration: none !important;
    cursor: pointer;
    transition:
        transform 0.2s ease,
        background-color 0.2s ease,
        border-color 0.2s ease,
        box-shadow 0.2s ease,
        color 0.2s ease;
}

.ev-btn:focus-visible {
    outline: 3px solid var(--ev-violet);
    outline-offset: 3px;
}

.ev-hero .ev-btn:focus-visible {
    outline-color: #fff;
}

.ev-btn--sm {
    min-height: 2.6rem;
    padding: 0.6rem 1.2rem;
    font-size: 0.95rem;
}

.ev-btn--block {
    width: 100%;
}

.ev-btn--primary {
    background: var(--ev-pink);
    color: #fff !important;
    box-shadow: 0 10px 24px rgba(219, 39, 119, 0.3);
}

.ev-btn--primary:hover:not(:disabled) {
    background: var(--ev-pink-dark);
    transform: translateY(-2px);
    box-shadow: 0 14px 30px rgba(219, 39, 119, 0.4);
}

.ev-btn--primary:disabled {
    opacity: 0.7;
    cursor: wait;
}

.ev-btn--primary i {
    font-size: 0.8rem;
    transition: transform 0.25s ease;
}

.ev-btn--primary:hover:not(:disabled) i {
    transform: translateX(3px);
}

.ev-hero .ev-btn--primary:hover i {
    transform: translateY(3px);
}

.ev-btn--ghost {
    border-color: rgba(255, 255, 255, 0.4);
    color: #fff !important;
}

.ev-btn--ghost:hover {
    border-color: #fff;
    background: rgba(255, 255, 255, 0.12);
}

.ev-btn--outline {
    border-color: var(--ev-ink);
    color: var(--ev-ink) !important;
}

.ev-btn--outline:hover {
    background: var(--ev-ink);
    color: #fff !important;
}


/* ---------- Hero ticket ---------- */

.ev-ticket-wrap {
    max-width: 440px;
    margin-inline: auto;
    transform: rotate(-2deg);
    filter: drop-shadow(0 28px 36px rgba(8, 4, 24, 0.5));
    animation: ev-drop 0.9s cubic-bezier(0.2, 0.9, 0.25, 1.05) both;
}

@keyframes ev-drop {
    from { opacity: 0; transform: translateY(-30px) rotate(-7deg); }
    to   { opacity: 1; transform: translateY(0) rotate(-2deg); }
}

.ev-ticket {
    --stub: 124px;
    --notch: 14px;

    overflow: hidden;
    border-radius: 22px;
    background: #fbf9ff;

    -webkit-mask:
        radial-gradient(circle var(--notch) at 0 calc(100% - var(--stub)), #0000 97%, #000) left / 51% 100% no-repeat,
        radial-gradient(circle var(--notch) at 100% calc(100% - var(--stub)), #0000 97%, #000) right / 51% 100% no-repeat;
            mask:
        radial-gradient(circle var(--notch) at 0 calc(100% - var(--stub)), #0000 97%, #000) left / 51% 100% no-repeat,
        radial-gradient(circle var(--notch) at 100% calc(100% - var(--stub)), #0000 97%, #000) right / 51% 100% no-repeat;
}

.ev-ticket__media {
    aspect-ratio: 16 / 11;
    background: #e9e3f8;
}

.ev-ticket__media img {
    display: block;
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.ev-ticket__stub {
    position: relative;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.2rem;
    height: var(--stub);
    padding: 0 1.25rem;
    color: var(--ev-ink);
    text-align: center;
}

.ev-ticket__stub::before {
    content: "";
    position: absolute;
    top: 0;
    left: 24px;
    right: 24px;
    border-top: 2px dashed rgba(23, 18, 43, 0.22);
}

.ev-stub__label {
    margin: 0;
    color: var(--ev-muted);
    font-size: 0.9rem;
    font-weight: 600;
}

.ev-stub__value {
    margin: 0;
    font-family: var(--ev-display);
    font-size: clamp(1.7rem, 4vw, 2.2rem);
    font-weight: 800;
    line-height: 1.1;
    letter-spacing: -0.02em;
}

.ev-stub__value small {
    color: var(--ev-muted);
    font-size: 0.9rem;
    font-weight: 700;
    letter-spacing: 0;
}

.ev-stub__value--sm {
    font-size: 1.2rem;
    line-height: 1.25;
}


/* =========================================================
   MAIN
========================================================= */

.ev-main {
    position: relative;
    z-index: 3;
    margin-top: -2rem;
    padding: clamp(2rem, 5vw, 3.25rem) 0 clamp(7rem, 12vw, 9rem);
    border-radius: 32px 32px 0 0;
    background: var(--ev-bg);
}

.ev-stack {
    display: grid;
    gap: 1.5rem;
}

.ev-card {
    padding: clamp(1.25rem, 3vw, 1.9rem);
    border: 1px solid var(--ev-line);
    border-radius: 22px;
    background: #fff;
    box-shadow: 0 1px 2px rgba(23, 18, 43, 0.04), 0 12px 28px rgba(23, 18, 43, 0.05);
}

.ev-h {
    margin: 0 0 1.1rem;
    font-family: var(--ev-display);
    font-size: 1.4rem;
    font-weight: 800;
    line-height: 1.2;
    letter-spacing: -0.015em;
}

.ev-h--plain {
    margin-bottom: 1.25rem;
}

.ev-prose {
    max-width: 68ch;
    color: #4b4563;
    font-size: 1.0625rem;
    line-height: 1.75;
    overflow-wrap: anywhere;
}


/* ---------- Facts ---------- */

.ev-facts dl {
    display: grid;
    gap: 1.1rem;
    margin: 0;
}

.ev-fact {
    display: flex;
    align-items: flex-start;
    gap: 0.9rem;
}

.ev-fact__icon {
    display: grid;
    flex: none;
    place-items: center;
    width: 2.5rem;
    height: 2.5rem;
    border-radius: 12px;
    background: #f3edfc;
    color: var(--ev-pink);
}

.ev-fact dt {
    margin: 0;
    color: var(--ev-muted);
    font-size: 0.875rem;
    font-weight: 600;
}

.ev-fact dd {
    margin: 0.1rem 0 0;
    font-weight: 600;
    overflow-wrap: anywhere;
}

.ev-fact a {
    color: var(--ev-ink);
    text-decoration: underline;
    text-decoration-color: rgba(23, 18, 43, 0.3);
    text-underline-offset: 3px;
}

.ev-fact a:hover {
    text-decoration-color: var(--ev-ink);
}


/* ---------- Included items ---------- */

.ev-item {
    height: 100%;
}

.event-item-image-button,
.ev-item__placeholder {
    position: relative;
    display: block;
    width: 100%;
    aspect-ratio: 4 / 3;
    margin: 0 0 0.7rem;
    padding: 0;
    overflow: hidden;
    border: 0;
    border-radius: 14px;
    background: #f0eafc;
}

.event-item-image-button {
    cursor: zoom-in;
}

.event-item-image-button img {
    display: block;
    width: 100%;
    height: 100%;
    object-fit: cover;
    transition: transform 0.4s ease;
}

.event-item-image-button:hover img {
    transform: scale(1.06);
}

.event-item-image-button::after {
    content: "\f00e";
    position: absolute;
    right: 10px;
    bottom: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 32px;
    height: 32px;
    border-radius: 50%;
    background: var(--ev-pink);
    color: #fff;
    font-family: "Font Awesome 5 Free";
    font-size: 0.75rem;
    font-weight: 900;
    opacity: 0;
    transform: scale(0.8);
    transition: opacity 0.2s ease, transform 0.2s ease;
}

.event-item-image-button:hover::after,
.event-item-image-button:focus-visible::after {
    opacity: 1;
    transform: scale(1);
}

.event-item-image-button:focus-visible {
    outline: 3px solid var(--ev-violet);
    outline-offset: 3px;
}

.ev-item__placeholder {
    display: grid;
    place-items: center;
    color: #a78bfa;
    font-size: 1.6rem;
}

.ev-item__title {
    margin: 0;
    font-size: 0.95rem;
    font-weight: 600;
    line-height: 1.4;
}


/* ---------- Map ---------- */

.ev-map-head {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem 1rem;
    margin-bottom: 1.1rem;
}

#event-details-map {
    width: 100%;
    height: 380px;
    overflow: hidden;
    border: 1px solid var(--ev-line);
    border-radius: 16px;
    background: #eef1f5;
}

.ev-map-address {
    display: flex;
    align-items: flex-start;
    gap: 0.65rem;
    margin: 0.9rem 0 0;
    color: #4b4563;
    font-weight: 600;
}

.ev-map-address i {
    margin-top: 0.25rem;
    color: var(--ev-pink);
}

.leaflet-container {
    font-family: inherit;
    z-index: 1;
}

.ev-pin-wrap {
    background: transparent;
    border: 0;
}

.ev-pin {
    position: relative;
    display: block;
    width: 34px;
    height: 34px;
    border: 3px solid #fff;
    border-radius: 50% 50% 50% 0;
    background: var(--ev-pink);
    box-shadow: 0 6px 14px rgba(23, 18, 43, 0.35);
    transform: rotate(-45deg);
}

.ev-pin::after {
    content: "";
    position: absolute;
    inset: 9px;
    border-radius: 50%;
    background: #fff;
}


/* =========================================================
   TICKETS
========================================================= */

.ev-tickets {
    display: grid;
    gap: 1.5rem;
}

/* ---------- Steps ---------- */

.ev-steps {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.75rem;
    margin-bottom: 1.5rem;
}

.ev-step {
    display: inline-flex;
    align-items: center;
    gap: 0.6rem;
    color: var(--ev-muted);
    font-size: 0.95rem;
    font-weight: 600;
}

.ev-step__n {
    display: grid;
    place-items: center;
    width: 1.9rem;
    height: 1.9rem;
    border: 1.5px solid var(--ev-field);
    border-radius: 50%;
    background: #fff;
    font-size: 0.875rem;
    font-weight: 700;
    transition: background-color 0.2s ease, border-color 0.2s ease, color 0.2s ease;
}

.ev-steps__line {
    flex: 1 1 2rem;
    max-width: 4rem;
    height: 2px;
    background: var(--ev-line);
}

.ev-steps[data-step="1"] .ev-step[data-s="1"],
.ev-steps[data-step="2"] .ev-step[data-s="2"] {
    color: var(--ev-ink);
}

.ev-steps[data-step="1"] .ev-step[data-s="1"] .ev-step__n,
.ev-steps[data-step="2"] .ev-step[data-s="2"] .ev-step__n {
    border-color: var(--ev-pink);
    background: var(--ev-pink);
    color: #fff;
}

.ev-steps[data-step="2"] .ev-step[data-s="1"] .ev-step__n {
    border-color: var(--ev-ink);
    background: var(--ev-ink);
    color: #fff;
    font-size: 0;
}

.ev-steps[data-step="2"] .ev-step[data-s="1"] .ev-step__n::after {
    content: "\f00c";
    font-family: "Font Awesome 5 Free";
    font-size: 0.7rem;
    font-weight: 900;
}


/* ---------- Ticket categories ---------- */

.ev-cats {
    display: grid;
    gap: 1rem;
}

.ev-cat {
    --stub: 176px;
    --n: 12px;

    filter:
        drop-shadow(0 1px 2px rgba(23, 18, 43, 0.10))
        drop-shadow(0 8px 16px rgba(23, 18, 43, 0.06));
}

.ev-cat__shape {
    display: grid;
    grid-template-columns: minmax(0, 1fr) var(--stub);
    overflow: hidden;
    border-radius: 18px;
    background: #fff;

    -webkit-mask:
        radial-gradient(circle var(--n) at calc(100% - var(--stub)) 0, #0000 97%, #000) top / 100% 51% no-repeat,
        radial-gradient(circle var(--n) at calc(100% - var(--stub)) 100%, #0000 97%, #000) bottom / 100% 51% no-repeat;
            mask:
        radial-gradient(circle var(--n) at calc(100% - var(--stub)) 0, #0000 97%, #000) top / 100% 51% no-repeat,
        radial-gradient(circle var(--n) at calc(100% - var(--stub)) 100%, #0000 97%, #000) bottom / 100% 51% no-repeat;
}

.ev-cat__main {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 0.35rem;
    padding: 1.15rem 1.4rem;
}

.ev-cat__name {
    margin: 0;
    font-family: var(--ev-display);
    font-size: 1.2rem;
    font-weight: 800;
    line-height: 1.2;
    overflow-wrap: anywhere;
}

.ev-cat__price {
    margin: 0;
    color: var(--ev-pink);
    font-size: 1.05rem;
    font-weight: 700;
}

.ev-tag {
    display: inline-block;
    margin-top: 0.15rem;
    padding: 0.2rem 0.65rem;
    border-radius: 999px;
    background: #ecfdf3;
    color: #166534;
    font-size: 0.8125rem;
    font-weight: 700;
}

.ev-tag--low {
    background: #fff4e0;
    color: #92400e;
}

.ev-tag--out {
    background: #ffe4e6;
    color: #9f1239;
}

.ev-cat.is-soldout .ev-cat__name,
.ev-cat.is-soldout .ev-cat__price {
    opacity: 0.5;
}

/* GROUP BUY: a ticket type that the chosen deal doesn't allow */
.ev-cat.is-dim {
    opacity: 0.5;
}

.ev-cat__stub {
    display: flex;
    align-items: center;
    justify-content: center;
    border-left: 2px dashed rgba(23, 18, 43, 0.2);
}

.ev-stepper {
    display: flex;
    align-items: center;
    gap: 0.25rem;
}

.ev-stepper button {
    display: grid;
    flex: none;
    place-items: center;
    width: 2.5rem;
    height: 2.5rem;
    padding: 0;
    border: 1.5px solid var(--ev-field);
    border-radius: 50%;
    background: #fff;
    color: var(--ev-ink);
    font-size: 0.8rem;
    cursor: pointer;
    transition: background-color 0.2s ease, border-color 0.2s ease, color 0.2s ease;
}

.ev-stepper button:hover:not(:disabled) {
    border-color: var(--ev-pink);
    background: var(--ev-pink);
    color: #fff;
}

.ev-stepper button:disabled {
    opacity: 0.35;
    cursor: not-allowed;
}

.ev-stepper button:focus-visible {
    outline: 3px solid var(--ev-violet);
    outline-offset: 2px;
}

.ev-stepper .ticket-qty {
    width: 2.6rem;
    height: 2.5rem;
    padding: 0;
    border: 0;
    background: transparent;
    color: var(--ev-ink);
    font-family: var(--ev-display);
    font-size: 1.35rem;
    font-weight: 800;
    text-align: center;
    -moz-appearance: textfield;
    appearance: textfield;
}

.ev-stepper .ticket-qty::-webkit-outer-spin-button,
.ev-stepper .ticket-qty::-webkit-inner-spin-button {
    margin: 0;
    -webkit-appearance: none;
}

.ev-stepper .ticket-qty:focus {
    outline: none;
}


.tshirt-stock-message {
    display: block;
    margin-top: 0.35rem;
    color: var(--ev-muted);
    font-size: 0.82rem;
}

/* ---------- T-shirt size chips ---------- */

.ev-size-field {
    position: relative;
}

/* The real <select> stays in the form (for submit + "required") but is hidden */
.ev .attendee-card .ev-size-field select.attendee-tshirt-size {
    position: absolute;
    left: 0;
    bottom: 0;
    width: 1px;
    height: 1px;
    min-height: 0;
    padding: 0;
    border: 0;
    opacity: 0;
    pointer-events: none;
}

.ev-sizes {
    display: flex;
    flex-wrap: wrap;
    gap: 0.6rem;
}

.ev-size {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    min-width: 4rem;
    min-height: 3.5rem;
    padding: 0.4rem 0.7rem;
    border: 2px solid #c4b5fd;
    border-radius: 14px;
    background: #f5f3ff;
    color: #5b21b6;
    font-weight: 800;
    line-height: 1.2;
    cursor: pointer;
    transition: transform 0.15s ease, background-color 0.15s ease, border-color 0.15s ease;
}

.ev-size:hover {
    transform: translateY(-2px);
    border-color: var(--ev-violet);
}

.ev-size:focus-visible {
    outline: 3px solid var(--ev-violet);
    outline-offset: 2px;
}

.ev-size.is-selected {
    border-color: transparent;
    background: linear-gradient(135deg, #7c3aed, #db2777);
    color: #fff;
    box-shadow: 0 8px 18px rgba(219, 39, 119, 0.35);
}

/* Sold out: grey, faded, crossed out, cannot be chosen */
.ev-size.is-soldout,
.ev-size.is-soldout:hover {
    border: 2px dashed #c9c9cf;
    background: #ededf0;
    color: #8d8d96;
    opacity: 0.45;
    transform: none;
    box-shadow: none;
    cursor: not-allowed;
}

.ev-size.is-soldout .ev-size__name {
    text-decoration: line-through;
    text-decoration-thickness: 2px;
}

.ev-size__note {
    font-size: 0.68rem;
    font-weight: 700;
}

/* Colorful "please choose another size" message */
.ev-size-alert {
    display: flex;
    align-items: center;
    gap: 0.8rem;
    margin-bottom: 0.8rem;
    padding: 0.9rem 1rem;
    border-radius: 14px;
    background: linear-gradient(100deg, #e11d48, #db2777 50%, #ea580c);
    color: #fff;
    font-weight: 700;
    line-height: 1.4;
    box-shadow: 0 10px 24px rgba(225, 29, 72, 0.35);
    animation: ev-shake 0.5s ease 2;
}

.ev-size-alert[hidden] {
    display: none;
}

.ev-size-alert i {
    flex: none;
    font-size: 1.5rem;
}

.ev-size-alert.is-done {
    background: linear-gradient(100deg, #15803d, #0f766e);
    box-shadow: 0 10px 24px rgba(21, 128, 61, 0.3);
    animation: none;
}

.ev-size-field.needs-change .ev-sizes {
    padding: 0.8rem;
    border: 2px solid #f43f5e;
    border-radius: 16px;
    background: #fff7ed;
    animation: ev-glow 1.4s ease-in-out infinite;
}

@keyframes ev-shake {
    0%, 100% { transform: translateX(0); }
    25%      { transform: translateX(-7px); }
    75%      { transform: translateX(7px); }
}

@keyframes ev-glow {
    0%, 100% { box-shadow: 0 0 0 0 rgba(244, 63, 94, 0.45); }
    50%      { box-shadow: 0 0 0 7px rgba(244, 63, 94, 0); }
}

/* ---------- Registration type ---------- */

.ev-xp { margin-bottom: 1.25rem; }
.ev-xp[hidden] { display: none; }
.ev-xp__row { display: flex; flex-wrap: wrap; gap: 0.6rem; }
.ev-xp__row .form-control { flex: 1 1 240px; }

.ev-chart { border: 1px solid #e6e3f0; border-radius: 12px; padding: 12px; overflow-x: auto; }
.ev-chart__head { display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 6px; }
.ev-chart button { border: 1px solid #d8d4e6; border-radius: 99px; background: #fff; padding: 3px 12px; font-size: 13px; }
.ev-chart[data-unit="in"] [data-chart-unit="in"], .ev-chart[data-unit="cm"] [data-chart-unit="cm"] { background: #6d28d9; border-color: #6d28d9; color: #fff; }
.ev-chart table { width: 100%; border-collapse: collapse; font-size: 14px; text-align: center; }
.ev-chart th, .ev-chart td { padding: 5px 6px; border-bottom: 1px solid #efedf5; }
.ev-chart[data-unit="in"] .u-cm, .ev-chart[data-unit="cm"] .u-in { display: none; }

/* T-shirt size and size chart sit on their own row, below the dropdowns */
.ev-shirt-row { margin-top: 1.25rem; padding-top: 0.75rem; border-top: 1px solid #e6e3f0; }
.ev-shirt-row:first-child { margin-top: 0; padding-top: 0; border-top: 0; }

.ev-registration-modes {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 0.85rem;
    margin: 0 0 1.4rem;
}

.ev-registration-mode {
    display: flex;
    align-items: center;
    gap: 0.9rem;
    width: 100%;
    padding: 1rem 1.1rem;
    border: 1.5px solid var(--ev-field);
    border-radius: 16px;
    background: #fff;
    color: var(--ev-ink);
    text-align: left;
    cursor: pointer;
    transition: border-color 0.2s ease, background-color 0.2s ease, box-shadow 0.2s ease;
}

.ev-registration-mode > i {
    display: grid;
    flex: none;
    place-items: center;
    width: 2.7rem;
    height: 2.7rem;
    border-radius: 12px;
    background: #f3edfc;
    color: var(--ev-violet);
    font-size: 1.1rem;
}

.ev-registration-mode span { display: grid; gap: 0.15rem; }
.ev-registration-mode strong { font-size: 1rem; }
.ev-registration-mode small { color: var(--ev-muted); font-size: 0.85rem; }

.ev-registration-mode:hover,
.ev-registration-mode.is-active {
    border-color: var(--ev-pink);
    background: #fdf2f8;
    box-shadow: 0 0 0 3px rgba(219, 39, 119, 0.10);
}

.ev-registration-mode.is-active > i { background: var(--ev-pink); color: #fff; }
.ev-registration-mode:focus-visible { outline: 3px solid var(--ev-violet); outline-offset: 2px; }

/* ---------- Group buy deals ---------- */

.ev-gb[hidden] {
    display: none !important;
}

.ev-gb {
    margin-top: 1.75rem;
    padding-top: 1.5rem;
    border-top: 2px dashed var(--ev-line);
}

.ev-gb__head h3 {
    margin: 0 0 0.25rem;
    font-family: var(--ev-display);
    font-size: 1.2rem;
    font-weight: 800;
}

.ev-gb__head p {
    margin: 0 0 1rem;
    color: var(--ev-muted);
}

.ev-gb__list {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
    gap: 0.9rem;
}

.ev-gb-deal {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 0.3rem;
    width: 100%;
    padding: 1rem 1.15rem;
    border: 1.5px solid var(--ev-field);
    border-radius: 16px;
    background: #fff;
    color: var(--ev-ink);
    text-align: left;
    cursor: pointer;
    transition: border-color 0.2s ease, background-color 0.2s ease, box-shadow 0.2s ease;
}

.ev-gb-deal:hover:not(:disabled) {
    border-color: var(--ev-pink);
}

.ev-gb-deal:focus-visible {
    outline: 3px solid var(--ev-violet);
    outline-offset: 2px;
}

.ev-gb-deal:disabled {
    opacity: 0.55;
    cursor: not-allowed;
}

.ev-gb-deal.is-active {
    border-color: var(--ev-pink);
    background: #fdf2f8;
    box-shadow: 0 0 0 3px rgba(219, 39, 119, 0.15);
}

.ev-gb-deal__name {
    font-family: var(--ev-display);
    font-size: 1.05rem;
    font-weight: 800;
    line-height: 1.25;
    overflow-wrap: anywhere;
}

.ev-gb-deal__save {
    color: var(--ev-pink);
    font-weight: 700;
}

.ev-gb-deal__meta {
    color: var(--ev-muted);
    font-size: 0.9rem;
    line-height: 1.45;
}

.ev-gb-deal__state {
    margin-top: 0.35rem;
    padding: 0.2rem 0.7rem;
    border-radius: 999px;
    background: #f3edfc;
    color: var(--ev-violet);
    font-size: 0.8rem;
    font-weight: 700;
}

.ev-gb-deal.is-active .ev-gb-deal__state {
    background: var(--ev-pink);
    color: #fff;
}

.ev-gb__status {
    margin: 1rem 0 0;
    padding: 0.75rem 1rem;
    border-radius: 12px;
    background: #f3edfc;
    color: #4b4563;
    font-weight: 600;
}

.ev-gb__status.is-ready {
    background: #ecfdf3;
    color: #166534;
}

.ev-gb__clear {
    margin-top: 0.6rem;
    padding: 0;
    border: 0;
    background: none;
    color: var(--ev-muted);
    font-weight: 600;
    text-decoration: underline;
    cursor: pointer;
}

.ev-gb__clear:hover {
    color: var(--ev-ink);
}

.ev-gb__clear:focus-visible {
    outline: 3px solid var(--ev-violet);
    outline-offset: 3px;
}


/* ---------- Callouts ---------- */

.ev-callout {
    display: flex;
    align-items: flex-start;
    gap: 1rem;
    padding: 1.5rem;
    border: 1.5px solid var(--ev-line);
    border-radius: 22px;
    background: #fff;
}

.ev-callout__icon {
    display: grid;
    flex: none;
    place-items: center;
    width: 3rem;
    height: 3rem;
    border-radius: 14px;
    background: #f3edfc;
    color: var(--ev-pink);
    font-size: 1.2rem;
}

.ev-callout h2 {
    margin: 0 0 0.3rem;
    font-family: var(--ev-display);
    font-size: 1.3rem;
    font-weight: 800;
}

.ev-callout p {
    margin: 0;
    color: var(--ev-muted);
}

.ev-callout p + .ev-btn {
    margin-top: 1rem;
}

.ev-callout ul {
    margin: 0;
    padding-left: 1.1rem;
    color: #7f1d33;
}

.ev-callout--error {
    border-color: #fecdd3;
    background: #fff1f2;
}

.ev-callout--error .ev-callout__icon {
    background: #ffe4e6;
    color: var(--ev-live);
}


/* =========================================================
   PARTICIPANT FORMS (markup is generated by the script below)
========================================================= */

.ev .attendee-card {
    position: relative;
    margin-bottom: 1.25rem;
    overflow: hidden;
    border: 1px solid var(--ev-line);
    border-radius: 20px;
    background: #fff;
    box-shadow: 0 1px 2px rgba(23, 18, 43, 0.04), 0 12px 28px rgba(23, 18, 43, 0.05);
}

.attendee-card__head {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem 1rem;
    padding: 1rem 1.4rem;
    background: var(--ev-ink);
    color: #fff;
}

.attendee-card__title {
    margin: 0;
    color: #fff;
    font-family: var(--ev-display);
    font-size: 1.15rem;
    font-weight: 800;
}

.attendee-card__cat {
    padding: 0.3rem 0.8rem;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.14);
    font-size: 0.875rem;
    font-weight: 600;
}

.attendee-card__body {
    padding: 1.4rem;
}

.ev .attendee-section {
    margin-bottom: 1.6rem;
}

.ev .attendee-section:last-child {
    margin-bottom: 0;
}

.ev .attendee-section-title {
    display: flex;
    align-items: center;
    gap: 0.6rem;
    margin: 0 0 1rem;
    padding-bottom: 0.65rem;
    border-bottom: 1px solid var(--ev-line);
    font-family: var(--ev-display);
    font-size: 1.05rem;
    font-weight: 800;
}

.ev .attendee-section-title i {
    color: var(--ev-pink);
    font-size: 0.95rem;
}

.ev .form-label {
    margin-bottom: 0.4rem;
    color: var(--ev-ink);
    font-size: 0.9rem;
    font-weight: 600;
}

.ev .required-star {
    color: var(--ev-pink);
    font-weight: 800;
}

.ev .attendee-card .form-control:not(textarea),
.ev .attendee-card .form-select {
    height: 3rem;
    min-height: 3rem;
    padding: 0.5rem 1rem;
    border: 1.5px solid var(--ev-field);
    border-radius: 12px;
    background-color: #fff;
    color: var(--ev-ink);
    font-size: 1rem;
    transition: border-color 0.2s ease, box-shadow 0.2s ease;
}

.ev .attendee-card .form-select {
    padding-right: 2.25rem;
}

.ev .attendee-card textarea.form-control {
    min-height: 5.5rem;
    padding: 0.75rem 1rem;
    border: 1.5px solid var(--ev-field);
    border-radius: 12px;
    background-color: #fff;
    color: var(--ev-ink);
    font-size: 1rem;
    resize: vertical;
}

.ev .attendee-card .form-control::placeholder,
.ev .attendee-card textarea::placeholder {
    color: #8a849c;
}

.ev .attendee-card .form-control:focus,
.ev .attendee-card .form-select:focus,
.ev .attendee-card textarea.form-control:focus {
    border-color: var(--ev-violet);
    box-shadow: 0 0 0 4px rgba(124, 58, 237, 0.18);
    outline: none;
}

.ev .promo-input-wrap {
    display: flex;
    align-items: center;
    height: 3rem;
    overflow: hidden;
    border: 1.5px solid var(--ev-field);
    border-radius: 12px;
    background: #fff;
}

.ev .promo-input-wrap .form-control {
    border: 0 !important;
    box-shadow: none !important;
}

.ev .btn-apply-promo {
    height: 100%;
    padding: 0 1.1rem;
    border: 0;
    background: var(--ev-pink);
    color: #fff;
    font-size: 0.9rem;
    font-weight: 700;
    white-space: nowrap;
}


/* ---------- Summary ---------- */

.ev .checkout-summary {
    margin-top: 1.5rem;
    padding: clamp(1.25rem, 3vw, 1.75rem);
    border: 1px solid var(--ev-line);
    border-radius: 22px;
    background: #fff;
    box-shadow: 0 1px 2px rgba(23, 18, 43, 0.04), 0 12px 28px rgba(23, 18, 43, 0.06);
}

.ev-summary-note {
    margin: 0;
    max-width: 38ch;
    color: var(--ev-muted);
    line-height: 1.6;
}

.ev .summary-line {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    margin-bottom: 0.65rem;
    color: #4b4563;
}

.ev .summary-line--discount {
    color: #166534;
}

.ev .total-line {
    margin: 0.9rem 0 1.25rem;
    padding-top: 1rem;
    border-top: 2px dashed var(--ev-line);
    color: var(--ev-ink);
    font-weight: 700;
}

.ev-total {
    font-family: var(--ev-display);
    font-size: 1.75rem;
    font-weight: 800;
    letter-spacing: -0.02em;
}


/* =========================================================
   FLOATING BAR
========================================================= */

.ev-bar {
    position: fixed;
    bottom: max(14px, env(safe-area-inset-bottom));
    left: 50%;
    z-index: 1030;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    width: min(640px, calc(100% - 24px));
    padding: 0.7rem 0.7rem 0.7rem 1.4rem;
    border-radius: 999px;
    background: var(--ev-ink);
    box-shadow: 0 18px 40px rgba(8, 4, 24, 0.4);
    color: #fff;
    transform: translate(-50%, 160%);
    visibility: hidden;
    transition: transform 0.3s ease, visibility 0s linear 0.3s;
}

.ev-bar.is-visible {
    transform: translate(-50%, 0);
    visibility: visible;
    transition: transform 0.3s ease;
}

.ev-bar__info {
    display: flex;
    flex-direction: column;
    line-height: 1.25;
}

.ev-bar__info span {
    color: rgba(255, 255, 255, 0.75);
    font-size: 0.9rem;
}


/* =========================================================
   IMAGE MODAL
========================================================= */

.event-image-modal {
    position: fixed;
    inset: 0;
    z-index: 99999;
    display: none;
    align-items: center;
    justify-content: center;
    padding: 24px;
    background: rgba(23, 18, 43, 0.92);
    backdrop-filter: blur(8px);
}

.event-image-modal.active {
    display: flex;
}

.event-image-modal-content {
    position: relative;
    display: flex;
    flex-direction: column;
    align-items: center;
    max-width: min(950px, 95vw);
    max-height: 92vh;
}

.event-image-modal img {
    display: block;
    width: auto;
    max-width: 100%;
    height: auto;
    max-height: 82vh;
    border-radius: 18px;
    background: #fff;
    box-shadow: 0 20px 70px rgba(0, 0, 0, 0.6);
    object-fit: contain;
}

.event-image-modal-title {
    margin-top: 0.8rem;
    color: #fff;
    font-size: 1rem;
    font-weight: 600;
    text-align: center;
}

.event-image-modal-close {
    position: absolute;
    top: -16px;
    right: -16px;
    z-index: 2;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 44px;
    height: 44px;
    border: 0;
    border-radius: 50%;
    background: var(--ev-pink);
    color: #fff;
    font-size: 1.05rem;
    cursor: pointer;
    box-shadow: 0 6px 20px rgba(0, 0, 0, 0.3);
    transition: background-color 0.2s ease;
}

.event-image-modal-close:hover {
    background: var(--ev-pink-dark);
}

.event-image-modal-close:focus-visible {
    outline: 3px solid #fff;
    outline-offset: 3px;
}


/* =========================================================
   SMALL SCREENS
========================================================= */

@media (max-width: 767px) {

    #event-details-map {
        height: 280px;
    }

    .ev-actions .ev-btn {
        flex: 1 1 100%;
    }

    .ev-cat {
        --stub: 150px;
    }

    .ev-cat__main {
        padding: 1rem 1.1rem;
    }

    .ev-callout {
        flex-direction: column;
    }

    .attendee-card__head,
    .attendee-card__body {
        padding-inline: 1.1rem;
    }

    .ev-bar {
        padding-left: 1.1rem;
    }

}


/* =========================================================
   REDUCED MOTION
========================================================= */

@media (prefers-reduced-motion: reduce) {

    html {
        scroll-behavior: auto;
    }

    .ev *,
    .ev *::before,
    .ev *::after {
        animation: none !important;
        transition: none !important;
    }

}

</style>

@endpush


{{-- =========================================================
SCRIPTS
========================================================= --}}

@push('scripts')

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>

<script>
/* Translations for text created by JavaScript */
const LANG = {!! \Illuminate\Support\Js::from((object) trans()->getLoader()->load(app()->getLocale(), '*', '*')) !!};
const tr = key => LANG[key] || key;

const districtOptions = {
  "1": [
    "၀မန", "ကပတ", "ကမတ", "ခပန", "ခလဖ", "ဆဒန", "ဆပရ", "ဆဘန", "တဆလ", "တနန", "ဒဖယ", "နမန", "ပတအ", "ပနဒ", "ပဝန", "ဖကန", "ဗမန", "မကတ", "မကန", "မခဘ", "မစန", "မညန", "မမန", "မလန", "ရှကန", "ရှဗယ", "လဂျန", "ဟပန", "အဂျယ"
  ],
  "2": [
    "ဒမဆ", "ဖဆန", "ဖရဆ", "ဘလခ", "မစန", "ရတန", "ရသန", "လကန"
  ],
  "3": [
    "ကကရ", "ကဆက", "ကဒတ", "ကဒန", "ကမမ", "စကလ", "ပကန", "ဖပန", "ဘဂလ", "ဘသဆ", "ဘအန", "မဝတ", "ရသန", "လဘန", "လသန", "ဝလမ", "သတက", "သတန"
  ],
  "4": [
    "ကခန", "ကပလ", "ဆမန", "တဇန", "တတန", "ထတလ", "ပလဝ", "ဖလန", "မတန", "မတပ", "ရခဒ", "ရဇန", "ဟခန"
  ],
  "5": [
    "ကနန", "ကဘလ", "ကမန", "ကလတ", "ကလထ", "ကလန", "ကလဝ", "ကသန", "ခတန", "ခပန", "ခဥတ", "ခဥန", "ငဇန", "စကန", "ဆလက", "တဆန", "တမန", "ထခန", "ဒပယ", "နယန", "ပလန", "ပလဘ", "ဖပန", "ဗမန", "ဘတလ", "မကန", "မမတ", "မမန", "မရန", "မလန", "ယမပ", "ရဘန", "ရဥန", "လရန", "လဟန", "ဝလန", "ဝသန", "ဟမလ", "အတန", "အရတ"
  ],
  "6": [
    "ကစန", "ကရရ", "ကလအ", "ကသန", "ခမန", "တသရ", "ထဝန", "ပလတ", "ပလန", "ဘပန", "မတန", "မမန", "ရဖြန", "လလန", "သရခ"
  ],
  "7": [
    "ကကန", "ကတခ", "ကပက", "ကဝန", "ဇကန", "ညလပ", "တငန", "ထတပ", "ဒဥန", "နတလ", "ပခတ", "ပခန", "ပတဆ", "ပတတ", "ပတန", "ပနက", "ပမန", "ဖမန", "မညန", "မလန", "ရကန", "ရတန", "ရတရှ", "လပတ", "ဝမန", "သကန", "သဆန", "သနပ", "သဝတ", "အတန", "အဖန"
  ],
  "8": [
    "ကထန", "ကမန", "ခမန", "ဂဂန", "ငဖန", "စတရ", "စလန", "ဆပဝ", "ဆဖန", "ဆမန", "တတက", "ထလန", "နမန", "ပခက", "ပဖြန", "ပမန", "မကန", "မတန", "မထန", "မဘန", "မမန", "မလန", "မသန", "ရစက", "ရနခ", "သရန", "အလန"
  ],
  "9": [
    "ကဆန", "ကပတ", "ခမစ", "ခအစ", "ငဇန", "ငသရ", "စကတ", "စကန", "ဇဗသ", "ဇယသ", "ညဥန", "တကတ", "တကန", "တတဥ", "တသန", "ဒခသ", "နထက", "ပကခ", "ပဗသ", "ပဘန", "ပမန", "ပသက", "ပဥလ", "မကန", "မခန", "မတရ", "မထလ", "မမန", "မရတ", "မရမ", "မနမ", "မနတ", "မလန", "မသန", "မဟမ", "ရမသ", "လဝန", "ဝတန", "သစန", "သပက", "အမစ", "အမရ", "ဥတသ"
  ],
  "10": [
    "ကထန", "ကမရ", "ခဆန", "ခဇန", "ပမန", "ဘလန", "မဒန", "မလမ", "ရမန", "လမန", "သထန", "သဖြရ"
  ],
  "11": [
    "ကတန", "ကတလ", "ကဖန", "ဂမန", "စတန", "တကန", "တပဝ", "ပဏတ", "ပတန", "ဘသတ", "မတန", "မပတ", "မပန", "မအတ", "မအန", "မဥန", "ရဗန", "ရသတ", "သတန", "အမန"
  ],
  "12": [
    "ကကက", "ကခက", "ကတတ", "ကတန", "ကမတ", "ကမန", "ကမရ", "ခရန", "စခန", "ဆကခ", "ဆကန", "တကန", "တတထ", "တတန", "တမန", "ထတပ", "ဒဂဆ", "ဒဂတ", "ဒဂန", "ဒဂမ", "ဒဂရ", "ဒပန", "ဒလန", "ပဇတ", "ပဘတ", "ဗတထ", "ဗဟန", "မဂတ", "မဂဒ", "မဘန", "မရက", "ရကန", "ရပသ", "လကန", "လမတ", "လမန", "လသန", "လသယ", "သကတ", "သခန", "သဃက", "သလန", "အစန", "အလန", "ဥကတ", "ဥကန", "ဥကမ"
  ],
  "13": [
    "ကခန", "ကတတ", "ကတန", "ကတလ", "ကမဆ", "ကမန", "ကရန", "ကလတ", "ကလဒ", "ကလန", "ကလဖ", "ကသန", "ကဟန", "ခမန", "ခရဟ", "ခလန", "ဆဆန", "ဆဖန", "ညရန", "တကန", "တခလ", "တမည", "တယန", "တလန", "နကန", "နခတ", "နခန", "နခန", "နခဝ", "နဆန", "နတန", "နတယ", "နဖန", "နဖန", "နမတ", "နဝန", "ပခန", "ပဆန", "ပတယ", "ပပက", "ပယန", "ပလတ", "ပလန", "ပဝန", "ဖခန", "မကန", "မကန", "မခန", "မငန", "မဆတ", "မဆန", "မတတ", "မတန", "မတန", "မနန", "မပန", "မပန", "မဖန", "မဖန", "မဗတ", "မဘန", "မမဆ", "မမတ", "မမတ", "မမန", "မမန", "မယန", "မယန", "မရတ", "မရန", "မလန", "မဟရ", "ယလန", "ရငန", "ရစန", "ရဖန", "လကတ", "လခတ", "လခန", "လရန", "လလန", "လဟန", "သနန", "သပန", "ဟတန", "ဟပတ", "ဟပန", "အခန", "အတန"
  ],
  "14": [
    "ကကထ", "ကကန", "ကခန", "ကပန", "ကလန", "ငဆန", "ငပတ", "ငရက", "ငသခ", "ငသယ", "ဇလန", "ညတန", "ဒဒရ", "ဒနဖြ", "ပစလ", "ပတန", "ပသန", "ဖပန", "ဘကလ", "မမက", "မမန", "မအန", "မအပ", "ရကန", "ရသယ", "လပတ", "လမန", "ဝခမ", "သပန", "ဟကကျ", "ဟသတ", "အဂပ", "အမတ", "အမန"
  ]
};

const countriesList = [
    "Albania", "Algeria", "Andorra", "Angola", "Antigua and Barbuda", "Argentina", "Armenia", "Australia", "Austria", "Azerbaijan", "Bahamas", "Bahrain", "Bangladesh", "Barbados", "Belarus", "Belgium", "Belize", "Benin", "Bhutan", "Bolivia", "Bosnia and Herzegovina", "Botswana", "Brazil", "Brunei", "Bulgaria", "Burkina Faso", "Burundi", "Cambodia", "Cameroon", "Canada", "Cape Verde", "Central African Republic", "Chad", "Chile", "China", "Colombia", "Comoros", "Congo", "Costa Rica", "Croatia", "Cuba", "Cyprus", "Czech Republic", "Denmark", "Djibouti", "Dominica", "Dominican Republic", "East Timor", "Ecuador", "Egypt", "El Salvador", "Equatorial Guinea", "Eritrea", "Estonia", "Ethiopia", "Fiji", "Finland", "France", "Gabon", "Gambia", "Georgia", "Germany", "Ghana", "Greece", "Grenada", "Guatemala", "Guinea", "Guinea-Bissau", "Guyana", "Haiti", "Honduras", "Hungary", "Iceland", "India", "Indonesia", "Iran", "Iraq", "Ireland", "Israel", "Italy", "Ivory Coast", "Jamaica", "Japan", "Jordan", "Kazakhstan", "Kenya", "Kiribati", "Korea, North", "Korea, South", "Kuwait", "Kyrgyzstan", "Laos", "Latvia", "Lebanon", "Lesotho", "Liberia", "Libya", "Liechtenstein", "Lithuania", "Luxembourg", "Macedonia", "Madagascar", "Malawi", "Malaysia", "Maldives", "Mali", "Malta", "Marshall Islands", "Mauritania", "Mauritius", "Mexico", "Micronesia", "Moldova", "Monaco", "Mongolia", "Montenegro", "Morocco", "Mozambique", "Namibia", "Nauru", "Nepal", "Netherlands", "New Zealand", "Nicaragua", "Niger", "Nigeria", "Norway", "Oman", "Pakistan", "Palau", "Panama", "Papua New Guinea", "Paraguay", "Peru", "Philippines", "Poland", "Portugal", "Qatar", "Romania", "Russian Federation", "Rwanda", "St Kitts & Nevis", "St Lucia", "Saint Vincent & the Grenadines", "Samoa", "San Marino", "Sao Tome & Principe", "Saudi Arabia", "Senegal", "Serbia", "Seychelles", "Sierra Leone", "Singapore", "Slovakia", "Slovenia", "Solomon Islands", "Somalia", "South Africa", "South Sudan", "Spain", "Sri Lanka", "Sudan", "Suriname", "Swaziland", "Sweden", "Switzerland", "Syria", "Taiwan", "Tajikistan", "Tanzania", "Thailand", "Togo", "Tonga", "Trinidad & Tobago", "Tunisia", "Turkey", "Turkmenistan", "Tuvalu", "Uganda", "Ukraine", "United Arab Emirates", "United Kingdom", "United States", "Uruguay", "Uzbekistan", "Vanuatu", "Vatican City", "Venezuela", "Vietnam", "Yemen", "Zambia", "Zimbabwe"
];

const enabledFields = {!! \Illuminate\Support\Js::from($event->enabled_fields ?? [
    'viber',
    'father_name',
    'blood_type',
    'tshirt_size',
    'has_medical_condition',
    'itra',
    'experience',
    'address'
]) !!};

const eventTshirtSizes = {!! \Illuminate\Support\Js::from($event->tshirt_sizes ?? ['S', 'M', 'L', 'XL', '2XL', '3XL', '4XL', '5XL']) !!};
const tshirtSizeChart = {!! \Illuminate\Support\Js::from($event->tshirt_size_chart) !!};
const enableTshirt = {!! \Illuminate\Support\Js::from((bool) ($event->enable_tshirt ?? false)) !!};
const tshirtInventoryMode = {!! \Illuminate\Support\Js::from($event->tshirt_inventory_mode ?? 'shared') !!};
const eventTshirtStocks = {!! \Illuminate\Support\Js::from(
    ($event->tshirtStocks ?? collect())->map(function ($stock) {
        return [
            'ticket_category_id' => $stock->ticket_category_id,
            'size' => $stock->size,
            'quantity' => (int) $stock->quantity,
        ];
    })->values()->all()
) !!};

const enableBibNumber = {!! \Illuminate\Support\Js::from((bool) ($event->enable_bib_number ?? true)) !!};

/* EXTRA PERSON */
const extraPersonEnabled = {!! \Illuminate\Support\Js::from($showExtraPerson) !!};
const extraPersonPrice = {!! \Illuminate\Support\Js::from((float) $event->extra_person_price) !!};
const extraPersonEnabledFields = {!! \Illuminate\Support\Js::from($event->extra_person_enabled_fields ?? []) !!};
const extraPersonVerifyUrl = {!! \Illuminate\Support\Js::from($showExtraPerson ? route($extraPersonRoute, $event) : null) !!};
const extraPersonAllowance = {!! \Illuminate\Support\Js::from((int) $event->extra_person_allowance) !!};
const extraPersonCategoryMode = {!! \Illuminate\Support\Js::from($event->extra_person_category_mode ?? 'same') !!};
const csrfToken = {!! \Illuminate\Support\Js::from(csrf_token()) !!};

/* Escapes text before it goes into generated HTML */
function esc(value) {
    const div = document.createElement('div');
    div.textContent = value == null ? '' : String(value);
    return div.innerHTML;
}

@if($hasMap)
/* MAP */
document.addEventListener('DOMContentLoaded', function () {
    const mapElement = document.getElementById('event-details-map');
    if (!mapElement || typeof L === 'undefined') return;

    const lat = parseFloat(@json($event->latitude));
    const lng = parseFloat(@json($event->longitude));
    if (!Number.isFinite(lat) || !Number.isFinite(lng)) return;

    const eventMap = L.map(mapElement, { scrollWheelZoom: false }).setView([lat, lng], 16);

    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a> contributors'
    }).addTo(eventMap);

    const pin = L.divIcon({
        className: 'ev-pin-wrap',
        html: '<span class="ev-pin"></span>',
        iconSize: [34, 34],
        iconAnchor: [17, 34],
        popupAnchor: [0, -30]
    });

    const popup = document.createElement('div');
    const popupTitle = document.createElement('strong');
    popupTitle.textContent = @json($event->title);
    popup.appendChild(popupTitle);
    popup.appendChild(document.createElement('br'));
    popup.appendChild(document.createTextNode(@json($event->location ?? '')));

    L.marker([lat, lng], { icon: pin }).addTo(eventMap).bindPopup(popup);

    setTimeout(function () { eventMap.invalidateSize(); }, 300);
});
@endif

/* IMAGE POPUP */
document.addEventListener('DOMContentLoaded', function () {
    const modal = document.getElementById('event-image-modal');
    const modalImage = document.getElementById('event-modal-image');
    const modalTitle = document.getElementById('event-modal-title');
    const closeButton = document.getElementById('event-image-modal-close');
    let lastFocused = null;

    if (!modal || !modalImage) return;

    document.querySelectorAll('.event-item-image-button').forEach(function (button) {
        button.addEventListener('click', function () {
            const title = this.getAttribute('data-title') || '';

            lastFocused = this;
            modalImage.src = this.getAttribute('data-image');
            modalImage.alt = title;
            modalTitle.textContent = title;

            modal.classList.add('active');
            modal.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden';

            if (closeButton) closeButton.focus();
        });
    });

    function closeImageModal() {
        modal.classList.remove('active');
        modal.setAttribute('aria-hidden', 'true');
        modalImage.src = '';
        document.body.style.overflow = '';

        if (lastFocused) lastFocused.focus();
    }

    if (closeButton) closeButton.addEventListener('click', closeImageModal);

    modal.addEventListener('click', function (e) {
        if (e.target === modal) closeImageModal();
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && modal.classList.contains('active')) closeImageModal();
    });
});

/* TICKETS + PARTICIPANT FORMS */
document.addEventListener('DOMContentLoaded', function () {
    const qtyInputs = document.querySelectorAll('.ticket-qty');
    const container = document.getElementById('attendee-forms-container');
    const checkoutSection = document.getElementById('checkout-section');
    const checkoutForm = document.getElementById('checkout-form');
    const subtotalEl = document.getElementById('subtotal-amount');
    const discountEl = document.getElementById('discount-amount');
    const grandTotalEl = document.getElementById('grand-total');
    const discountRow = document.getElementById('discount-row');
    const discountLabel = document.getElementById('discount-label');

    const stepsEl = document.getElementById('ev-steps');
    const bar = document.getElementById('ev-bar');
    const barCount = document.getElementById('ev-bar-count');
    const barTotal = document.getElementById('ev-bar-total');

    let appliedPromos = {};
    let checkoutVisible = false;

    // Previous registration data, flashed after a reservation conflict.
    const restoredAttendees = {!! \Illuminate\Support\Js::from(old('attendees', [])) !!};
    const restoredGroupBuyId = {!! \Illuminate\Support\Js::from(old('group_buy_id')) !!};
    const restoredGroupName = {!! \Illuminate\Support\Js::from(old('group_name', '')) !!};
    const restoredType = {!! \Illuminate\Support\Js::from(old('registration_type')) !!};
    const restoredSponsorNrc = {!! \Illuminate\Support\Js::from(old('sponsor_nrc_passport', '')) !!};

    const serverAvailableTshirtSizes = {!! \Illuminate\Support\Js::from(session('tshirt_available_sizes', [])) !!};
    const unavailableTshirtIndices = {!! \Illuminate\Support\Js::from(session('tshirt_unavailable_indices', [])) !!};

    let restoredPromoIds = {};

    /* ---------------------------------------------------------
       GROUP BUY
       The selected deal sets the minimum ticket count. Customers
       can add more tickets without changing the selected deal.
       The server checks eligibility and pricing again at checkout.
    --------------------------------------------------------- */
    const groupBuyDeals = {!! \Illuminate\Support\Js::from($groupBuys->values()->all()) !!};

    const dealButtons = document.querySelectorAll('.ev-gb-deal');
    const registrationModeButtons = document.querySelectorAll('.ev-registration-mode[data-mode]');
    const groupBuyPanel = document.getElementById('ev-gb');
    let registrationMode = 'extra_person';
    const dealStatus = document.getElementById('ev-gb-status');
    const dealClear = document.getElementById('ev-gb-clear');
    const groupBuyInput = document.getElementById('group_buy_id');
    const groupNameField = document.getElementById('group-name-field');
    const groupNameInput = document.getElementById('group_name');
    const submitButton = checkoutForm ? checkoutForm.querySelector('[type="submit"]') : null;
    let activeDeal = null;

    function formatMoney(value) {
        return new Intl.NumberFormat().format(value);
    }

    function dealCategoryAllowed(deal, catId) {
        return deal.ticket_scope !== 'selected_categories' ||
            deal.allowed_ticket_category_ids.indexOf(parseInt(catId, 10)) !== -1;
    }

    function dealCategoryNames(deal) {
        const names = [];

        qtyInputs.forEach(function (input) {
            if (dealCategoryAllowed(deal, input.getAttribute('data-id'))) {
                names.push(input.getAttribute('data-name'));
            }
        });

        return names;
    }

    // How many tickets could this deal still be filled with, given stock?
    function dealCapacity(deal) {
        const maxes = [];
        let eventMax = 999;

        qtyInputs.forEach(function (input) {
            if (!dealCategoryAllowed(deal, input.getAttribute('data-id'))) return;

            maxes.push(parseInt(input.getAttribute('data-max') || 0, 10));
            eventMax = Math.min(eventMax, parseInt(input.getAttribute('data-event-max') || 999, 10));
        });

        if (!maxes.length) return 0;

        const possible = deal.ticket_scope === 'same_category'
            ? Math.max.apply(null, maxes)
            : maxes.reduce(function (a, b) { return a + b; }, 0);

        return Math.min(possible, eventMax);
    }

    // Is this ticket type unavailable to the chosen deal right now?
    function dealLocksCategory(catId) {
        if (!activeDeal) return false;
        if (!dealCategoryAllowed(activeDeal, catId)) return true;

        if (activeDeal.ticket_scope === 'same_category') {
            return Array.prototype.some.call(qtyInputs, function (input) {
                return input.getAttribute('data-id') !== String(catId) && parseInt(input.value || 0, 10) > 0;
            });
        }

        return false;
    }

    function dealBlocksAdd(catId) {
        if (registrationMode === 'group' && !activeDeal) return true;
        if (!activeDeal) return false;

        return dealLocksCategory(catId);
    }

    function selectionFitsDeal(deal) {
        let total = 0;
        let used = 0;
        let ok = true;

        qtyInputs.forEach(function (input) {
            const qty = parseInt(input.value || 0, 10);
            if (qty <= 0) return;

            total += qty;
            used++;

            if (!dealCategoryAllowed(deal, input.getAttribute('data-id'))) ok = false;
        });

        if (deal.ticket_scope === 'same_category' && used > 1) ok = false;

        return ok;
    }

    function updateDealUI() {
        dealButtons.forEach(function (button) {
            const deal = groupBuyDeals.find(function (d) {
                return String(d.id) === button.getAttribute('data-deal-id');
            });
            if (!deal) return;

            const isActive = !!activeDeal && activeDeal.id === deal.id;
            const available = dealCapacity(deal) >= deal.quantity;
            const state = button.querySelector('.ev-gb-deal__state');

            button.classList.toggle('is-active', isActive);
            button.setAttribute('aria-pressed', isActive ? 'true' : 'false');
            button.disabled = !available && !isActive;

            if (state) {
                state.textContent = isActive ? tr('Selected') : (available ? tr('Select') : tr('Not enough tickets left'));
            }
        });

        if (dealClear) dealClear.hidden = !activeDeal;

        document.querySelectorAll('.ev-cat').forEach(function (cat) {
            const input = cat.querySelector('.ticket-qty');
            if (!input) return;

            cat.classList.toggle('is-dim', dealLocksCategory(input.getAttribute('data-id')));
        });

        if (!dealStatus) return;

        if (!activeDeal) {
            dealStatus.hidden = true;
            dealStatus.textContent = '';
            dealStatus.classList.remove('is-ready');
            return;
        }

        const total = getTotalSelectedTickets();
        const need = activeDeal.quantity;
        let message;

        if (total === 0) {
            message = activeDeal.ticket_scope === 'same_category'
                ? tr('Choose') + ' ' + need + ' ' + tr('tickets of the same type.')
                : tr('Choose') + ' ' + need + ' ' + tr('tickets from:') + ' ' + dealCategoryNames(activeDeal).join(', ') + '.';
        } else if (total < need) {
            message = total + ' ' + tr('of') + ' ' + need + ' ' + tr('minimum tickets chosen. Add') + ' ' + (need - total) + ' ' + tr('more to qualify.');
        } else {
            const discountText = activeDeal.discount_type === 'percentage'
                ? formatMoney(activeDeal.discount_amount) + '%'
                : formatMoney(activeDeal.discount_amount) + ' ' + tr('MMK');
            message = total + ' tickets selected. Your ' + need + '+ ticket group qualifies for ' + discountText + ' off.';
        }

        dealStatus.textContent = message;
        dealStatus.hidden = false;
        dealStatus.classList.toggle('is-ready', total >= need);
    }

    // The continue button waits until the group is complete.
    function updateSubmitState() {
        if (!submitButton) return;

        const total = getTotalSelectedTickets();
        const groupBlocked = registrationMode === 'group' &&
            (!activeDeal || total < activeDeal.quantity);
        const extraBlocked = isExtra() &&
            (!verifiedSponsor || total < 1 || total > verifiedSponsor.remaining);

        submitButton.disabled = groupBlocked || extraBlocked;
    }

    function fillMinimumTickets(deal) {
        qtyInputs.forEach(function (input) { input.value = 0; });

        let remaining = parseInt(deal.quantity, 10);

        if (deal.ticket_scope === 'same_category') {
            const suitableCategory = Array.prototype.find.call(qtyInputs, function (input) {
                return dealCategoryAllowed(deal, input.getAttribute('data-id')) &&
                    parseInt(input.getAttribute('data-max') || 0, 10) >= remaining &&
                    parseInt(input.getAttribute('data-event-max') || 0, 10) >= remaining;
            });

            if (!suitableCategory) return false;
            suitableCategory.value = remaining;
            return true;
        }

        for (const input of qtyInputs) {
            if (!dealCategoryAllowed(deal, input.getAttribute('data-id'))) continue;

            const categoryMax = parseInt(input.getAttribute('data-max') || 0, 10);
            const eventMax = parseInt(input.getAttribute('data-event-max') || 0, 10);
            const available = Math.max(0, Math.min(categoryMax, eventMax));
            const take = Math.min(remaining, available);

            if (take > 0) {
                input.value = take;
                remaining -= take;
            }
            if (remaining <= 0) break;
        }

        return remaining <= 0;
    }

    /* ---------------------------------------------------------
       EXTRA PERSON
       The server must verify the sponsor again at checkout.
    --------------------------------------------------------- */
    const extraPanel = document.getElementById('extra-person-panel');
    const extraNrcInput = document.getElementById('extra-person-sponsor-nrc');
    const extraVerifyButton = document.getElementById('verify-extra-person-sponsor');
    const extraMessage = document.getElementById('extra-person-verification-message');
    const extraTypeInput = document.getElementById('registration_type');
    const extraSponsorIdInput = document.getElementById('extra-person-sponsor-id');
    const extraSponsorNrcInput = document.getElementById('extra-person-sponsor-nrc-value');
    let verifiedSponsor = null;
    let together = false;        // buying the original and guest tickets in one order
    let renderingGuest = true;   // is the participant form being built for a guest?
    let verifyRequest = 0;

    function isExtra() {
        return registrationMode === 'extra_person';
    }

    function extraCategoryAllowed(catId) {
        return !!verifiedSponsor && (verifiedSponsor.categoryMode === 'select' ||
            String(catId) === String(verifiedSponsor.categoryId));
    }

    function canAdd(catId) {
        const input = document.getElementById('qty-' + catId);
        if (!input) return false;

        const total = getTotalSelectedTickets();

        // Extra Person is limited by the sponsor's allowance. The server checks capacity.
        if (isExtra()) return extraCategoryAllowed(catId) && total < verifiedSponsor.remaining;

        return parseInt(input.value || 0, 10) < parseInt(input.getAttribute('data-max') || 999, 10) &&
            total < parseInt(input.getAttribute('data-event-max') || 999, 10) &&
            !dealBlocksAdd(catId);
    }

    function setExtraMessage(text, type) {
        if (!extraMessage) return;
        extraMessage.textContent = text;
        extraMessage.className = 'mt-2 small' + (type ? ' text-' + type : '');
    }

    // Show only the allowed ticket types, at the Extra Person price.
    function updateExtraCategories() {
        qtyInputs.forEach(function (input) {
            const card = input.closest('.ev-cat');
            if (!card) return;

            const price = card.querySelector('.ev-cat__price');
            const tag = card.querySelector('.ev-tag');

            if (price && !price.dataset.original) price.dataset.original = price.textContent;
            if (card.dataset.soldout === undefined) {
                card.dataset.soldout = card.classList.contains('is-soldout') ? '1' : '0';
            }

            card.style.display = isExtra() && !extraCategoryAllowed(input.getAttribute('data-id')) ? 'none' : '';
            card.classList.toggle('is-soldout', !isExtra() && card.dataset.soldout === '1');
            if (tag) tag.style.display = isExtra() ? 'none' : '';
            if (price) {
                price.textContent = isExtra() ? formatMoney(extraPersonPrice) + ' ' + tr('MMK') : price.dataset.original;
            }
        });
    }

    function clearSponsor() {
        verifyRequest++; // ignore any request still in flight
        verifiedSponsor = null;

        [extraSponsorIdInput, extraSponsorNrcInput].forEach(function (field) {
            if (!field) return;
            field.value = '';
            field.disabled = true;
        });

        if (extraVerifyButton) extraVerifyButton.disabled = false;
        setExtraMessage('', '');
    }

    function verifySponsor(onSuccess) {
        const nrc = extraNrcInput.value.trim();

        clearSponsor();
        qtyInputs.forEach(function (input) { input.value = 0; });
        renderForms();
        updateButtonStates();

        if (!nrc) {
            setExtraMessage(tr('Complete the original ticket holder\'s NRC, or enter the passport number.'), 'danger');
            return;
        }

        const requestId = verifyRequest;
        extraVerifyButton.disabled = true;
        setExtraMessage(tr('Checking…'), 'muted');

        fetch(extraPersonVerifyUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken
            },
            body: JSON.stringify({ nrc_passport: nrc })
        })
        .then(function (response) { return response.json(); })
        .then(function (data) {
            if (requestId !== verifyRequest) return;
            extraVerifyButton.disabled = false;

            if (!data.valid) {
                setExtraMessage(data.message || tr('We could not verify this ticket.'), 'danger');
                return;
            }

            const remaining = Math.max(0, parseInt(data.remaining, 10) || 0);

            if (remaining === 0) {
                setExtraMessage(data.message || tr('This ticket has no Guest / Partner allowance left.'), 'danger');
                return;
            }

            verifiedSponsor = {
                id: data.sponsor_attendee_id,
                categoryId: data.sponsor_ticket_category_id,
                categoryMode: data.category_mode || 'same',
                remaining: remaining,
                price: parseFloat(data.extra_person_price ?? extraPersonPrice),
                fields: Array.isArray(data.enabled_fields) ? data.enabled_fields : extraPersonEnabledFields
            };

            extraSponsorIdInput.value = verifiedSponsor.id;
            extraSponsorNrcInput.value = nrc;
            extraSponsorIdInput.disabled = false;
            extraSponsorNrcInput.disabled = false;

            setExtraMessage(tr('Verified. You can add') + ' ' + tr('guest / partner') + ' ' + remaining + ' ' + tr('people') +
                ' (' + data.used + ' / ' + data.allowance + ' ' + tr('used') + ')', 'success');

            // Same-category events start with one participant already added.
            if (verifiedSponsor.categoryMode !== 'select') {
                const own = document.getElementById('qty-' + verifiedSponsor.categoryId);
                if (own) own.value = 1;
            }

            renderForms();
            updateButtonStates();
            if (onSuccess) onSuccess();
        })
        .catch(function () {
            if (requestId !== verifyRequest) return;
            extraVerifyButton.disabled = false;
            setExtraMessage(tr('Verification failed. Please try again.'), 'danger');
        });
    }

    if (extraVerifyButton) {
        extraVerifyButton.addEventListener('click', function () { verifySponsor(); });

        extraNrcInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                verifySponsor();
            }
        });

        // Changing the number cancels the earlier verification.
        extraNrcInput.addEventListener('input', function () {
            clearSponsor();
            qtyInputs.forEach(function (input) { input.value = 0; });
            renderForms();
            updateButtonStates();
        });
    }

    /* ---------- T-shirt size chart ---------- */
    function sizeChartRows() {
        const sizes = (tshirtSizeChart && tshirtSizeChart.sizes) || {};

        return eventTshirtSizes.filter(size => sizes[size]).map(size => [size, sizes[size]]);
    }

    function sizeChartHtml() {
        const rows = sizeChartRows();
        if (!rows.length) return '';

        const unit = tshirtSizeChart.unit === 'cm' ? 'cm' : 'in';
        const cell = value => {
            if (!value) return '<td>–</td>';
            const inches = unit === 'cm' ? value / 2.54 : value;
            const cm = unit === 'cm' ? value : value * 2.54;
            return `<td><span class="u-in">${+inches.toFixed(1)}</span><span class="u-cm">${+cm.toFixed(1)}</span></td>`;
        };

        return `
            <div class="col-lg-6">
                <div class="ev-chart" data-unit="${unit}">
                    <div class="ev-chart__head">
                        <strong>${tr('Size chart')}</strong>
                        <span>
                            <button type="button" data-chart-unit="in">${tr('inches')}</button>
                            <button type="button" data-chart-unit="cm">cm</button>
                        </span>
                    </div>
                    <table>
                        <thead><tr><th>${tr('Size')}</th><th>${tr('Length')}</th><th>${tr('Chest')}</th><th>${tr('Shoulder')}</th></tr></thead>
                        <tbody>${rows.map(([size, m]) =>
                            `<tr><th>${esc(size)}</th>${cell(m.length)}${cell(m.chest)}${cell(m.shoulder)}</tr>`).join('')}</tbody>
                    </table>
                </div>
            </div>`;
    }

    document.addEventListener('click', function (e) {
        const button = e.target.closest('[data-chart-unit]');
        if (button) button.closest('.ev-chart').dataset.unit = button.dataset.chartUnit;
    });

    function setRegistrationMode(mode) {
        registrationMode = mode;
        clearSponsor();
        if (extraPanel) extraPanel.hidden = mode !== 'extra_person';
        if (extraTypeInput) extraTypeInput.disabled = mode !== 'extra_person';

        registrationModeButtons.forEach(function (button) {
            const selected = button.getAttribute('data-mode') === mode;
            button.classList.toggle('is-active', selected);
            button.setAttribute('aria-pressed', selected ? 'true' : 'false');
        });

        if (groupBuyPanel) groupBuyPanel.hidden = mode !== 'group';

        if (mode === 'individual') {
            setDeal(null);
        } else {
            qtyInputs.forEach(function (input) { input.value = 0; });
            activeDeal = null;
            if (groupBuyInput) {
                groupBuyInput.value = '';
                groupBuyInput.disabled = true;
            }
            if (groupNameField && groupNameInput) {
                groupNameField.style.display = 'none';
                groupNameInput.disabled = true;
                groupNameInput.required = false;
                groupNameInput.value = '';
            }
            renderForms();
            updateButtonStates();
        }
    }

    registrationModeButtons.forEach(function (button) {
        button.addEventListener('click', function () {
            setRegistrationMode(button.getAttribute('data-mode'));
        });
    });

    function setDeal(deal) {
        activeDeal = deal;

        if (groupBuyInput) {
            groupBuyInput.disabled = !deal;
            groupBuyInput.value = deal ? deal.id : '';
        }

        if (groupNameField && groupNameInput) {
            groupNameField.style.display = deal ? 'block' : 'none';
            groupNameInput.disabled = !deal;
            groupNameInput.required = !!deal;
            if (!deal) groupNameInput.value = '';
        }

        if (deal) {
            if (!fillMinimumTickets(deal)) {
                activeDeal = null;
                if (groupBuyInput) {
                    groupBuyInput.value = '';
                    groupBuyInput.disabled = true;
                }
                if (groupNameField && groupNameInput) {
                    groupNameField.style.display = 'none';
                    groupNameInput.disabled = true;
                    groupNameInput.required = false;
                }
                if (dealStatus) {
                    dealStatus.hidden = false;
                    dealStatus.textContent = tr('There are not enough available tickets to start this deal.');
                    dealStatus.classList.remove('is-ready');
                }
            }
            renderForms();
        } else {
            qtyInputs.forEach(function (input) { input.value = 0; });
            renderForms();
        }

        updateButtonStates();
    }

    dealButtons.forEach(function (button) {
        button.addEventListener('click', function () {
            const deal = groupBuyDeals.find(function (d) {
                return String(d.id) === button.getAttribute('data-deal-id');
            });
            if (!deal) return;

            setDeal(activeDeal && activeDeal.id === deal.id ? null : deal);
        });
    });

    if (dealClear) {
        dealClear.addEventListener('click', function () { setDeal(null); });
    }

    function getTotalSelectedTickets() {
        let total = 0;
        qtyInputs.forEach(input => {
            total += parseInt(input.value || 0);
        });
        return total;
    }

    /* Floating bar: shows the running total until the details form is on screen */
    function updateBar() {
        if (!bar) return;

        const count = getTotalSelectedTickets() + (together && verifiedSponsor ? 1 : 0);
        const show = count > 0 && !checkoutVisible;

        if (barCount) barCount.textContent = count + ' ' + tr(count === 1 ? 'ticket' : 'tickets');
        if (barTotal && grandTotalEl) barTotal.textContent = grandTotalEl.textContent;

        bar.classList.toggle('is-visible', show);
        bar.setAttribute('aria-hidden', show ? 'false' : 'true');
    }

    if (checkoutSection && 'IntersectionObserver' in window) {
        new IntersectionObserver(function (entries) {
            checkoutVisible = entries[0].isIntersecting;
            updateBar();
        }).observe(checkoutSection);
    }

    // Recalculate T-shirt availability across every participant form.
    // A size can be selected only as many times as its remaining stock.
    function updateTshirtSizeAvailability() {
        if (!container) return;

        const selects = Array.from(container.querySelectorAll('.attendee-tshirt-size'));

        function stockFor(select, size) {
            const categoryId = select.getAttribute('data-category-id');

            return eventTshirtStocks.find(row =>
                String(row.size).toUpperCase() === String(size).toUpperCase() &&
                (tshirtInventoryMode === 'shared'
                    ? row.ticket_category_id === null
                    : String(row.ticket_category_id) === String(categoryId))
            );
        }

        selects.forEach(select => {

            // No stock limits when T-shirt stock is turned off
            if (!enableTshirt) return;

            // Keep the server-verified alternatives for attendees
            // whose original size was unavailable.
            if (select.dataset.serverAvailable === '1') {
                return;
            }

            Array.from(select.options).forEach(option => {
                if (!option.value) return;

                const stock = stockFor(select, option.value);
                const totalAvailable = stock ? Math.max(0, parseInt(stock.quantity || 0, 10)) : 0;

                const selectedByOtherAttendees = selects.filter(other =>
                    other !== select &&
                    other.value &&
                    String(other.value).toUpperCase() === String(option.value).toUpperCase() &&
                    (tshirtInventoryMode === 'shared' ||
                        String(other.getAttribute('data-category-id')) === String(select.getAttribute('data-category-id')))
                ).length;

                const isSelectedHere = select.value === option.value;
                const isFull = totalAvailable <= selectedByOtherAttendees;

                option.disabled = !isSelectedHere && isFull;
                const label = totalAvailable <= 0 ? tr('Sold out') : tr('Taken');
                option.dataset.note = label;
                option.textContent = option.value + (option.disabled ? ' — ' + label : '');
            });
        });

        selects.forEach(syncSizeChips);
    }

    /* Draws the size buttons from the hidden <select> */
    function syncSizeChips(select) {
        const field = select.closest('.ev-size-field');
        if (!field) return;

        const options = Array.from(select.options).filter(option => option.value);
        let group = field.querySelector('.ev-sizes');

        if (!group) {
            const alertBox = document.createElement('div');
            alertBox.className = 'ev-size-alert';
            alertBox.setAttribute('role', 'alert');
            alertBox.hidden = true;

            group = document.createElement('div');
            group.className = 'ev-sizes';
            group.setAttribute('role', 'group');
            group.setAttribute('aria-label', 'T-shirt size');

            options.forEach(option => {
                const chip = document.createElement('button');
                chip.type = 'button';
                chip.className = 'ev-size';
                chip.dataset.size = option.value;
                chip.innerHTML = '<span class="ev-size__name">' + esc(option.value) + '</span><span class="ev-size__note"></span>';
                group.appendChild(chip);
            });

            select.before(alertBox, group);
        }

        group.querySelectorAll('.ev-size').forEach(chip => {
            const option = options.find(o => o.value === chip.dataset.size);
            const soldOut = !option || option.disabled;
            const selected = !soldOut && select.value === chip.dataset.size;

            chip.classList.toggle('is-soldout', soldOut);
            chip.classList.toggle('is-selected', selected);
            chip.setAttribute('aria-disabled', soldOut ? 'true' : 'false');
            chip.setAttribute('aria-pressed', selected ? 'true' : 'false');
            chip.querySelector('.ev-size__note').textContent =
                soldOut ? ((option && option.dataset.note) || tr('Sold out')) : '';
        });
    }

    function showSizeAlert(field, message, done) {
        const alertBox = field.querySelector('.ev-size-alert');
        if (!alertBox) return;

        alertBox.innerHTML = '<i class="fas ' + (done ? 'fa-check-circle' : 'fa-exclamation-triangle') +
            '" aria-hidden="true"></i><span>' + esc(message) + '</span>';
        alertBox.classList.toggle('is-done', !!done);

        // Re-show so the shake plays again
        alertBox.hidden = true;
        void alertBox.offsetWidth;
        alertBox.hidden = false;

        field.classList.toggle('needs-change', !done);
    }

    if (container) {
        container.addEventListener('change', function (event) {
            if (event.target.matches('.attendee-tshirt-size')) {
                updateTshirtSizeAvailability();

                const field = event.target.closest('.ev-size-field');
                const alertBox = field && field.querySelector('.ev-size-alert');

                if (alertBox && !alertBox.hidden && event.target.value) {
                    event.target.classList.remove('is-invalid');
                    showSizeAlert(field, tr('Great! You chose size') + ' ' + event.target.value, true);
                }
            }
        });

        container.addEventListener('click', function (e) {
            const chip = e.target.closest('.ev-size');
            if (!chip) return;

            const field = chip.closest('.ev-size-field');
            const select = field.querySelector('.attendee-tshirt-size');

            if (chip.classList.contains('is-soldout')) {
                showSizeAlert(field, tr('Size :size is not available. Please choose a colored size.').replace(':size', chip.dataset.size));
                return;
            }

            select.value = chip.dataset.size;
            select.dispatchEvent(new Event('change', { bubbles: true }));
        });

        // Customer pressed Continue without choosing a required size
        container.addEventListener('invalid', function (e) {
            if (!e.target.matches('.attendee-tshirt-size')) return;

            showSizeAlert(e.target.closest('.ev-size-field'), tr('Please choose a T-shirt size to continue.'));
        }, true);
    }

    function updateButtonStates() {
        const totalSelectedTickets = getTotalSelectedTickets();

        document.querySelectorAll('.btn-plus').forEach(button => {
            const id = button.getAttribute('data-id');
            const input = document.getElementById('qty-' + id);
            if (!input) return;

            button.disabled = !canAdd(id);
        });

        document.querySelectorAll('.btn-minus').forEach(button => {
            const id = button.getAttribute('data-id');
            const input = document.getElementById('qty-' + id);
            if (!input) return;

            button.disabled = parseInt(input.value || 0) <= 0 ||
                (registrationMode === 'group' && activeDeal && totalSelectedTickets <= activeDeal.quantity);
        });

        updateDealUI();
        updateExtraCategories();
        updateSubmitState();
        updateBar();
    }

    document.querySelectorAll('.btn-plus').forEach(button => {
        button.addEventListener('click', () => {
            const id = button.getAttribute('data-id');
            const input = document.getElementById('qty-' + id);
            if (!input) return;

            if (canAdd(id)) {
                input.value = parseInt(input.value || 0, 10) + 1;
                renderForms();
                updateButtonStates();
            }
        });
    });

    document.querySelectorAll('.btn-minus').forEach(button => {
        button.addEventListener('click', () => {
            const id = button.getAttribute('data-id');
            const input = document.getElementById('qty-' + id);
            if (!input) return;

            const currentTotal = getTotalSelectedTickets();
            if (parseInt(input.value) > 0 &&
                !(registrationMode === 'group' && activeDeal && currentTotal <= activeDeal.quantity)) {
                input.value = parseInt(input.value) - 1;
                renderForms();
                updateButtonStates();
            }
        });
    });

    if (container) {
        container.addEventListener('click', function(e) {
            if (e.target && e.target.classList.contains('btn-apply-attendee-promo')) {
                const index = e.target.getAttribute('data-index');
                applyAttendeePromo(index);
            }
        });

        container.addEventListener('change', function(e) {
            if (e.target && e.target.classList.contains('nationality-select')) {
                const index = e.target.getAttribute('data-index');
                toggleNationality(index, e.target.value);
                calculateTotals();
            }

            if (e.target && e.target.classList.contains('nrc-state-select')) {
                const index = e.target.getAttribute('data-index');
                updateDistricts(index, e.target.value);
            }

            if (e.target && e.target.classList.contains('medical-select')) {
                const index = e.target.getAttribute('data-index');
                toggleMedical(index, e.target.value);
            }

            if (e.target && e.target.classList.contains('itra-select')) {
                const index = e.target.getAttribute('data-index');
                toggleITRA(index, e.target.value);
            }
        });
    }

    if (checkoutForm) {
        checkoutForm.addEventListener('submit', function (e) {
            // EXTRA PERSON: verified sponsor and a quantity within the allowance.
            const extraTotal = getTotalSelectedTickets();
            if (isExtra() && (!verifiedSponsor || extraTotal < 1 || extraTotal > verifiedSponsor.remaining)) {
                e.preventDefault();
                setExtraMessage(together
                    ? tr('Choose your ticket and at least one guest / partner ticket.')
                    : tr('Verify the original ticket and choose a quantity within your allowance.'), 'danger');
                return;
            }

            // GROUP BUY: at least the deal's minimum quantity is required.
            if (activeDeal && getTotalSelectedTickets() < activeDeal.quantity) {
                e.preventDefault();
                return;
            }

            const cards = container.querySelectorAll('.attendee-card');

            cards.forEach((card, index) => {
                const nationalitySelect = card.querySelector('.nationality-select');
                let combinedValue = '';

                if (nationalitySelect && nationalitySelect.value === 'Foreigner') {
                    const passportInput = card.querySelector(`input[name="attendees[${index}][passport_number]"]`);
                    combinedValue = passportInput ? passportInput.value : '';
                } else {
                    const state = card.querySelector(`select[name="attendees[${index}][nrc_state]"]`)?.value || '';
                    const district = card.querySelector(`select[name="attendees[${index}][nrc_district]"]`)?.value || '';
                    const naing = card.querySelector(`select[name="attendees[${index}][nrc_naing]"]`)?.value || '';
                    const number = card.querySelector(`input[name="attendees[${index}][nrc_number]"]`)?.value || '';

                    if (state && district && naing && number) {
                        combinedValue = `${state}/${district}(${naing})${number}`;
                    }
                }

                // Keep the previously submitted NRC/passport if the
                // customer did not change the visible NRC fields.
                if (!combinedValue) {
                    const previousNrc = card.querySelector(
                        `input[name="attendees[${index}][nrc_passport]"]`
                    );

                    if (previousNrc) {
                        combinedValue = previousNrc.value;
                    }
                }

                let hiddenNrcInput = card.querySelector(`input[name="attendees[${index}][nrc_passport]"]`);
                if (!hiddenNrcInput) {
                    hiddenNrcInput = document.createElement('input');
                    hiddenNrcInput.type = 'hidden';
                    hiddenNrcInput.name = `attendees[${index}][nrc_passport]`;
                    card.appendChild(hiddenNrcInput);
                }
                hiddenNrcInput.value = combinedValue;

                let hiddenPromoId = card.querySelector(`input[name="attendees[${index}][promo_code_id]"]`);
                if (appliedPromos[index] && appliedPromos[index].promo_code_id) {
                    if (!hiddenPromoId) {
                        hiddenPromoId = document.createElement('input');
                        hiddenPromoId.type = 'hidden';
                        hiddenPromoId.name = `attendees[${index}][promo_code_id]`;
                        card.appendChild(hiddenPromoId);
                    }
                    hiddenPromoId.value = appliedPromos[index].promo_code_id;
                } else if (hiddenPromoId && !restoredPromoIds[index]) {
                    hiddenPromoId.remove();
                }
            });

            /* Stop double submits */
            const submitBtn = checkoutForm.querySelector('[type="submit"]');
            if (submitBtn) {
                submitBtn.disabled = true;
                const label = submitBtn.querySelector('span');
                if (label) label.textContent = tr('Please wait…');
            }
        });

        /* Back button restores the page from cache: make the button usable again */
        window.addEventListener('pageshow', function (e) {
            if (!e.persisted) return;

            const submitBtn = checkoutForm.querySelector('[type="submit"]');
            if (submitBtn) {
                updateSubmitState();
                const label = submitBtn.querySelector('span');
                if (label) label.textContent = tr('Continue to waiver');
            }
        });
    }

    function applyAttendeePromo(index) {
        const promoInput = document.getElementById(`promo_code_${index}`);
        const msgBox = document.getElementById(`promo_msg_${index}`);
        const btn = document.querySelector(`.btn-apply-attendee-promo[data-index="${index}"]`);

        delete restoredPromoIds[index];

        const catIdInput = document.querySelector(`input[name="attendees[${index}][ticket_category_id]"]`);

        const code = promoInput.value.trim().toUpperCase();
        const eventId = document.getElementById('event_id').value;
        const categoryId = catIdInput ? catIdInput.value : '';

        if (!code) {
            delete appliedPromos[index];
            msgBox.textContent = tr('Promo code removed.');
            msgBox.className = 'mt-1 text-muted small';
            calculateTotals();
            return;
        }

        for (const idx in appliedPromos) {
            if (idx != index && appliedPromos[idx].code === code) {
                msgBox.textContent = tr('This promo code has already been applied to another ticket on this page.');
                msgBox.className = 'mt-1 text-danger small';
                delete appliedPromos[index];
                calculateTotals();
                return;
            }
        }

        btn.disabled = true;
        btn.textContent = '...';

        fetch(`/api/check-promo?code=${encodeURIComponent(code)}&event_id=${eventId}&ticket_category_id=${categoryId}`)
        .then(res => res.json())
        .then(data => {
            btn.disabled = false;
            btn.textContent = tr('Apply');

            if (data.valid) {
                appliedPromos[index] = {
                    code: code,
                    ticket_category_id: categoryId,
                    promo_code_id: data.promo_code_id,
                    discount_type: data.discount_type,
                    discount_value: parseFloat(data.discount_value)
                };

                msgBox.textContent = `${tr('Apply')} ✓ (${
                    data.discount_type === 'percentage'
                        ? data.discount_value + '%'
                        : new Intl.NumberFormat().format(data.discount_value) + ' ' + tr('MMK')
                })`;
                msgBox.className = 'mt-1 text-success small fw-bold';
            } else {
                delete appliedPromos[index];
                msgBox.textContent = data.message || tr('Invalid promo code.');
                msgBox.className = 'mt-1 text-danger small';
            }
            calculateTotals();
        })
        .catch(() => {
            btn.disabled = false;
            btn.textContent = tr('Apply');
            delete appliedPromos[index];
            msgBox.textContent = tr('Failed to check promo code.');
            msgBox.className = 'mt-1 text-danger small';
            calculateTotals();
        });
    }

    window.updateDistricts = function(index, stateVal) {
        const districtSelect = document.getElementById('nrc_district_' + index);
        if (!districtSelect) return;

        districtSelect.innerHTML = '<option value="">' + tr('District') + '</option>';

        if (districtOptions[stateVal]) {
            districtOptions[stateVal].forEach(dist => {
                let opt = document.createElement("option");
                opt.value = dist;
                opt.textContent = dist;
                districtSelect.appendChild(opt);
            });
        }
    };

    window.toggleNationality = function(index, value) {
        const nrcBox = document.getElementById('nrc-box-' + index);
        const passportBox = document.getElementById('passport-box-' + index);
        if (!nrcBox || !passportBox) return;

        const nrcInputs = nrcBox.querySelectorAll('select, input');
        const passportInputs = passportBox.querySelectorAll('select, input');

        if (value === 'Foreigner') {
            nrcBox.style.display = 'none';
            passportBox.style.display = 'flex';

            nrcInputs.forEach(i => {
                i.removeAttribute('required');
                i.disabled = true;
            });

            passportInputs.forEach(i => {
                i.disabled = false;
                if (i.name.includes('[passport_number]')) {
                    i.setAttribute('required', 'required');
                }
            });
        } else {
            nrcBox.style.display = 'flex';
            passportBox.style.display = 'none';

            passportInputs.forEach(i => {
                i.removeAttribute('required');
                i.disabled = true;
            });

            nrcInputs.forEach(i => {
                i.disabled = false;
                i.setAttribute('required', 'required');
            });
        }
    };

    window.toggleMedical = function(index, value) {
        const detailsBox = document.getElementById('medical-details-box-' + index);
        const textarea = detailsBox ? detailsBox.querySelector('textarea') : null;
        if (!detailsBox || !textarea) return;

        if (value === 'yes') {
            detailsBox.style.display = 'block';
            textarea.setAttribute('required', 'required');
        } else {
            detailsBox.style.display = 'none';
            textarea.removeAttribute('required');
            textarea.value = '';
        }
    };

    window.toggleITRA = function(index, value) {
        const detailsBox = document.getElementById('itra-details-box-' + index);
        const input = detailsBox ? detailsBox.querySelector('input') : null;
        if (!detailsBox || !input) return;

        if (value === 'yes') {
            detailsBox.style.display = 'block';
            input.setAttribute('required', 'required');
        } else {
            detailsBox.style.display = 'none';
            input.removeAttribute('required');
            input.value = '';
        }
    };

    function calculateTotals() {
        if (!container) return;

        let subtotal = 0;
        let promoDiscountTotal = 0;
        let groupDiscountTotal = 0;
        const cards = container.querySelectorAll('.attendee-card');
        const groupQualifies = registrationMode === 'group' &&
            activeDeal && cards.length >= parseInt(activeDeal.quantity, 10);

        cards.forEach((card, index) => {
            const select = card.querySelector('.nationality-select');
            const localPrice = parseFloat(select.getAttribute('data-local'));
            const foreignPriceAttr = select.getAttribute('data-foreign');
            const foreignPrice = foreignPriceAttr !== '' ? parseFloat(foreignPriceAttr) : localPrice;
            const itemPrice = select.value === 'Foreigner' ? foreignPrice : localPrice;
            subtotal += itemPrice;

            let promoDiscount = 0;
            if (appliedPromos[index]) {
                const promo = appliedPromos[index];

                promoDiscount = promo.discount_type === 'percentage'
                    ? (itemPrice * promo.discount_value) / 100
                    : promo.discount_value;

                promoDiscount = Math.min(promoDiscount, itemPrice);
                promoDiscountTotal += promoDiscount;

                let hiddenPromoId = card.querySelector(`input[name="attendees[${index}][promo_code_id]"]`);
                if (!hiddenPromoId) {
                    hiddenPromoId = document.createElement('input');
                    hiddenPromoId.type = 'hidden';
                    hiddenPromoId.name = `attendees[${index}][promo_code_id]`;
                    card.appendChild(hiddenPromoId);
                }
                hiddenPromoId.value = promo.promo_code_id;
            } else {
                let hiddenPromoId = card.querySelector(`input[name="attendees[${index}][promo_code_id]"]`);

                if (hiddenPromoId && !restoredPromoIds[index]) {
                    hiddenPromoId.remove();
                }
            }

            if (groupQualifies) {
                const categoryInput = card.querySelector(`input[name="attendees[${index}][ticket_category_id]"]`);
                const categoryId = categoryInput ? categoryInput.value : null;
                const remainingTicketPrice = Math.max(0, itemPrice - promoDiscount);

                if (dealCategoryAllowed(activeDeal, categoryId)) {
                    let ticketGroupDiscount = activeDeal.discount_type === 'percentage'
                        ? remainingTicketPrice * (parseFloat(activeDeal.discount_amount) / 100)
                        : (parseFloat(activeDeal.discount_amount) || 0);

                    ticketGroupDiscount = Math.min(ticketGroupDiscount, remainingTicketPrice);
                    groupDiscountTotal += ticketGroupDiscount;
                }
            }
        });

        const totalDiscount = promoDiscountTotal + groupDiscountTotal;
        const grandTotal = Math.max(0, subtotal - totalDiscount);

        if (subtotalEl) subtotalEl.textContent = new Intl.NumberFormat().format(subtotal);
        if (grandTotalEl) grandTotalEl.textContent = new Intl.NumberFormat().format(grandTotal);

        if (discountLabel) {
            discountLabel.textContent = groupDiscountTotal > 0
                ? tr('Promo + per-ticket Group Buy discount')
                : (promoDiscountTotal > 0 ? tr('Promo discount') : tr('Discount'));
        }

        if (discountEl && discountRow) {
            if (totalDiscount > 0) {
                discountEl.textContent = new Intl.NumberFormat().format(totalDiscount);
                discountRow.style.display = 'flex';
            } else {
                discountRow.style.display = 'none';
            }
        }

        updateBar();
    }

    function isFieldEnabled(fieldKey) {
        const fieldsToUse = isExtra() && renderingGuest
            ? (verifiedSponsor ? verifiedSponsor.fields : [])
            : enabledFields;

        return Array.isArray(fieldsToUse) && fieldsToUse.includes(fieldKey);
    }

    function renderForms() {
        if (!container) return;

        const currentCards = container.querySelectorAll('.attendee-card');
        const activeTicketsList = [];

        currentCards.forEach((card, index) => {
            const catIdInput = card.querySelector(`input[name="attendees[${index}][ticket_category_id]"]`);
            if (catIdInput) {
                activeTicketsList.push({
                    catId: catIdInput.value,
                    promo: appliedPromos[index] || null
                });
            }
        });

        container.innerHTML = '';
        appliedPromos = {};
        let formIndex = 0;

        const tickets = Array.from(qtyInputs, function (input) {
            return { input: input, qty: parseInt(input.value), guest: isExtra() };
        });
        const own = together && verifiedSponsor
            ? document.getElementById('qty-' + verifiedSponsor.categoryId)
            : null;
        if (own) tickets.unshift({ input: own, qty: 1, guest: false });

        tickets.forEach(({ input, qty, guest }) => {
            renderingGuest = guest;
            const catId = input.getAttribute('data-id');
            const catName = input.getAttribute('data-name');
            // Extra Person pays one flat price, local or foreign.
            const flatPrice = guest && verifiedSponsor ? verifiedSponsor.price : null;
            const localPrice = flatPrice !== null ? flatPrice : parseFloat(input.getAttribute('data-local-price'));
            const rawForeignPrice = flatPrice !== null ? String(flatPrice) : input.getAttribute('data-foreign-price');

            const isForeignAvailable = rawForeignPrice !== '' && rawForeignPrice !== null && rawForeignPrice !== 'N/A';

            for (let i = 0; i < qty; i++) {
                let savedPromo = null;
                const matchIndex = activeTicketsList.findIndex(t => t.catId === catId && t.promo !== null);

                if (matchIndex !== -1) {
                    savedPromo = activeTicketsList[matchIndex].promo;
                    activeTicketsList.splice(matchIndex, 1);
                }

                if (savedPromo) {
                    appliedPromos[formIndex] = savedPromo;
                }

                const card = document.createElement('div');
                card.className = 'attendee-card';

                let fieldsHTML = `
                    <div class="attendee-card__head">
                        <h3 class="attendee-card__title">${together ? (guest ? tr('Guest / Partner') + ' ' + formIndex : tr('You (original ticket)')) : tr('Participant') + ' ' + (formIndex + 1)}</h3>
                        <span class="attendee-card__cat">${esc(catName)}</span>
                    </div>

                    <div class="attendee-card__body">

                    <input type="hidden" name="attendees[${formIndex}][ticket_category_id]" value="${esc(catId)}">
                    ${guest && verifiedSponsor && !together ? `<input type="hidden" name="attendees[${formIndex}][sponsor_attendee_id]" value="${esc(verifiedSponsor.id)}">` : ''}

                    <div class="row g-2">
                        <!-- Contact -->
                        <div class="attendee-section">
                            <div class="attendee-section-title">
                                <i class="fas fa-address-book" aria-hidden="true"></i>
                                <span>${tr('Contact')}</span>
                            </div>

                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label">
                                        ${tr('Email address')} <span class="required-star">*</span>
                                    </label>
                                    <input
                                        type="email"
                                        name="attendees[${formIndex}][email]"
                                        class="form-control"
                                        placeholder="you@example.com"
                                        autocomplete="email"
                                        required
                                    >
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label">
                                        ${tr('Phone number')} <span class="required-star">*</span>
                                    </label>
                                    <input
                                        type="tel"
                                        inputmode="numeric"
                                        name="attendees[${formIndex}][phone]"
                                        class="form-control"
                                        placeholder="09xxxxxxxxx"
                                        oninput="this.value = this.value.replace(/[^0-9]/g, '')"
                                        required
                                    >
                                </div>

                                ${isFieldEnabled('viber') ? `
                                    <div class="col-md-6">
                                        <label class="form-label">${tr('Viber number')}</label>
                                        <input
                                            type="tel"
                                            inputmode="numeric"
                                            name="attendees[${formIndex}][viber]"
                                            class="form-control"
                                            placeholder="09xxxxxxxxx"
                                            oninput="this.value = this.value.replace(/[^0-9]/g, '')"
                                        >
                                    </div>
                                ` : ''}

                                <div class="col-md-6">
                                    <label class="form-label">
                                        ${tr('Emergency contact number')} <span class="required-star">*</span>
                                    </label>
                                    <input
                                        type="tel"
                                        inputmode="numeric"
                                        name="attendees[${formIndex}][emergency_contact]"
                                        class="form-control"
                                        placeholder="09xxxxxxxxx"
                                        oninput="this.value = this.value.replace(/[^0-9]/g, '')"
                                        required
                                    >
                                </div>
                            </div>
                        </div>

                        <!-- Personal details -->
                        <div class="attendee-section">
                            <div class="attendee-section-title">
                                <i class="fas fa-user" aria-hidden="true"></i>
                                <span>${tr('Personal details')}</span>
                            </div>

                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label">
                                        ${tr('Full name')} <span class="required-star">*</span>
                                    </label>
                                    <input
                                        type="text"
                                        name="attendees[${formIndex}][full_name]"
                                        class="form-control"
                                        autocomplete="name"
                                        required
                                    >
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label">
                                        ${tr('Nationality')} <span class="required-star">*</span>
                                    </label>
                                    <select
                                        name="attendees[${formIndex}][nationality]"
                                        class="form-select nationality-select"
                                        data-index="${formIndex}"
                                        data-local="${localPrice}"
                                        data-foreign="${isForeignAvailable ? esc(rawForeignPrice) : ''}"
                                        required
                                    >
                                        <option value="">${tr('Select nationality')}</option>
                                        <option value="Myanmar">${tr('Local (Myanmar)')}</option>
                                        <option value="Foreigner" ${!isForeignAvailable ? 'disabled' : ''}>
                                            ${isForeignAvailable ? tr('Foreigner') : tr('Foreigner (not available)')}
                                        </option>
                                    </select>
                                </div>

                                <!-- Promo Code -->
                                <div class="col-md-4" ${guest ? 'style="display: none;"' : ''}>
                                    <label class="form-label">${tr('Promo code (optional)')}</label>
                                    <div class="promo-input-wrap">
                                        <input
                                            type="text"
                                            id="promo_code_${formIndex}"
                                            class="form-control promo-input"
                                            placeholder="${tr('ENTER CODE')}"
                                            value="${savedPromo ? esc(savedPromo.code) : ''}"
                                        >
                                        <button
                                            class="btn btn-apply-promo btn-apply-attendee-promo"
                                            type="button"
                                            data-index="${formIndex}"
                                        >${tr('Apply')}</button>
                                    </div>
                                    <div id="promo_msg_${formIndex}" class="${savedPromo ? 'mt-1 text-success small fw-bold' : ''}">
                                        ${savedPromo ? `${tr('Apply')} ✓ (${savedPromo.discount_type === 'percentage' ? savedPromo.discount_value + '%' : new Intl.NumberFormat().format(savedPromo.discount_value) + ' ' + tr('MMK')})` : ''}
                                    </div>
                                </div>

                                <!-- NRC -->
                                <div class="col-md-8" id="nrc-box-${formIndex}">
                                    <label class="form-label">${tr('NRC number')}</label>
                                    <div class="row g-2">
                                        <div class="col-3">
                                            <select name="attendees[${formIndex}][nrc_state]" class="form-select nrc-state-select" data-index="${formIndex}" aria-label="${tr('NRC state')}">
                                                <option value="">${tr('State')}</option>
                                                <option value="1">၁/</option>
                                                <option value="2">၂/</option>
                                                <option value="3">၃/</option>
                                                <option value="4">၄/</option>
                                                <option value="5">၅/</option>
                                                <option value="6">၆/</option>
                                                <option value="7">၇/</option>
                                                <option value="8">၈/</option>
                                                <option value="9">၉/</option>
                                                <option value="10">၁၀/</option>
                                                <option value="11">၁၁/</option>
                                                <option value="12">၁၂/</option>
                                                <option value="13">၁၃/</option>
                                                <option value="14">၁၄/</option>
                                            </select>
                                        </div>

                                        <div class="col-3">
                                            <select name="attendees[${formIndex}][nrc_district]" id="nrc_district_${formIndex}" class="form-select" aria-label="${tr('NRC district')}">
                                                <option value="">${tr('District')}</option>
                                            </select>
                                        </div>

                                        <div class="col-3">
                                            <select name="attendees[${formIndex}][nrc_naing]" class="form-select" aria-label="${tr('NRC type')}">
                                                <option value="">${tr('Type')}</option>
                                                <option value="နိုင်">နိုင်</option>
                                                <option value="ဧည့်">ဧည့်</option>
                                                <option value="စ">စ</option>
                                                <option value="ပြု">ပြု</option>
                                                <option value="သ">သ</option>
                                                <option value="သီ">သီ</option>
                                            </select>
                                        </div>

                                        <div class="col-3">
                                            <input
                                                name="attendees[${formIndex}][nrc_number]"
                                                type="text"
                                                inputmode="numeric"
                                                placeholder="123456"
                                                maxlength="6"
                                                pattern="\\d{6}"
                                                oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 6)"
                                                class="form-control"
                                                aria-label="${tr('NRC number, 6 digits')}"
                                            >
                                        </div>
                                    </div>
                                </div>

                                <!-- Passport -->
                                <div class="col-md-8 row g-2" id="passport-box-${formIndex}" style="display: none;">
                                    <div class="col-md-6">
                                        <label class="form-label">${tr('Passport number')}</label>
                                        <input
                                            type="text"
                                            name="attendees[${formIndex}][passport_number]"
                                            class="form-control"
                                            placeholder="${tr('Passport no.')}"
                                        >
                                    </div>

                                    <div class="col-md-6">
                                        <label class="form-label">${tr('Country')}</label>
                                        <select name="attendees[${formIndex}][country]" class="form-select">
                                            <option value="">${tr('Select country')}</option>
                                            ${countriesList.map(c => `<option value="${esc(c)}">${esc(c)}</option>`).join('')}
                                        </select>
                                    </div>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label">${tr('Gender')} <span class="required-star">*</span></label>
                                    <select name="attendees[${formIndex}][gender]" class="form-select" required>
                                        <option value="">${tr('Select gender')}</option>
                                        <option value="male">${tr('Male')}</option>
                                        <option value="female">${tr('Female')}</option>
                                        <option value="other">${tr('Other')}</option>
                                    </select>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label">${tr('Date of birth')} <span class="required-star">*</span></label>
                                    <input type="date" name="attendees[${formIndex}][date_of_birth]" class="form-control" max="{{ now('Asia/Yangon')->subYearsNoOverflow(10)->toDateString() }}" required>
                                </div>

                                ${isFieldEnabled('father_name') ? `
                                    <div class="col-md-6">
                                        <label class="form-label">${tr('Father\'s name (optional)')}</label>
                                        <input type="text" name="attendees[${formIndex}][father_name]" class="form-control" placeholder="${tr('Father\'s full name')}">
                                    </div>
                                ` : ''}

                                ${isFieldEnabled('address') ? `
                                    <div class="col-md-6">
                                        <label class="form-label">${tr('Address')}</label>
                                        <input type="text" name="attendees[${formIndex}][address]" class="form-control" placeholder="${tr('Full address')}" autocomplete="street-address">
                                    </div>
                                ` : ''}
                            </div>
                        </div>

                        <!-- Participation details -->
                        <div class="col-12">
                            <div class="attendee-section">
                                <div class="attendee-section-title">
                                    <i class="fas fa-running" aria-hidden="true"></i>
                                    <span>${tr('Participation details')}</span>
                                </div>

                                <div class="row g-3">

                                    ${isFieldEnabled('blood_type') ? `
                                        <div class="col-md-4">
                                            <label class="form-label">${tr('Blood type')} <span class="required-star">*</span></label>
                                            <select name="attendees[${formIndex}][blood_type]" class="form-select" required>
                                                <option value="">${tr('Select blood type')}</option>
                                                <option value="A+">A+</option>
                                                <option value="A-">A-</option>
                                                <option value="B+">B+</option>
                                                <option value="B-">B-</option>
                                                <option value="O+">O+</option>
                                                <option value="O-">O-</option>
                                                <option value="AB+">AB+</option>
                                                <option value="AB-">AB-</option>
                                            </select>
                                        </div>
                                    ` : ''}

                                    ${isFieldEnabled('experience') ? `
                                        <div class="col-md-4">
                                            <label class="form-label">${tr('Running / event experience')} <span class="required-star">*</span></label>
                                            <select name="attendees[${formIndex}][experience]" class="form-select" required>
                                                <option value="">${tr('Select')}</option>
                                                <option value="none">${tr('None')}</option>
                                                <option value="10KM">10KM</option>
                                                <option value="21KM">21KM</option>
                                                <option value="42KM">42KM</option>
                                                <option value="ULTRA">ULTRA</option>
                                                <option value="TRIATHLON">TRIATHLON</option>
                                            </select>
                                        </div>
                                    ` : ''}

                                    ${isFieldEnabled('has_medical_condition') ? `
                                        <div class="col-md-4">
                                            <label class="form-label">${tr('Existing medical conditions?')} <span class="required-star">*</span></label>
                                            <select name="attendees[${formIndex}][has_medical_condition]" class="form-select medical-select" data-index="${formIndex}" required>
                                                <option value="no">${tr('No')}</option>
                                                <option value="yes">${tr('Yes')}</option>
                                            </select>
                                        </div>
                                    ` : ''}

                                    ${isFieldEnabled('itra') ? `
                                        <div class="col-md-4">
                                            <label class="form-label">${tr('Do you have an ITRA profile?')} <span class="required-star">*</span></label>
                                            <select name="attendees[${formIndex}][itra]" class="form-select itra-select" data-index="${formIndex}" required>
                                                <option value="no">${tr('No')}</option>
                                                <option value="yes">${tr('Yes')}</option>
                                            </select>
                                        </div>
                                    ` : ''}

                                    ${isFieldEnabled('has_medical_condition') ? `
                                        <div class="col-md-6" id="medical-details-box-${formIndex}" style="display: none;">
                                            <label class="form-label">${tr('Medical condition details')} <span class="required-star">*</span></label>
                                            <textarea name="attendees[${formIndex}][medical_details]" class="form-control" placeholder="${tr('List any medical conditions or allergies')}"></textarea>
                                        </div>
                                    ` : ''}

                                    ${isFieldEnabled('itra') ? `
                                        <div class="col-md-6" id="itra-details-box-${formIndex}" style="display: none;">
                                            <label class="form-label">${tr('ITRA details')} <span class="required-star">*</span></label>
                                            <input type="text" name="attendees[${formIndex}][itra_details]" class="form-control" placeholder="${tr('Enter your ITRA details')}">
                                        </div>
                                    ` : ''}

                                    ${(isFieldEnabled('tshirt_size') || (enableTshirt && !guest)) ? `
                                        <div class="col-12 ev-shirt-row">
                                            <div class="row g-3">
                                                <div class="${sizeChartRows().length ? 'col-lg-6' : 'col-12'} ev-size-field">
                                                    <label class="form-label">${tr('T-shirt size')} ${enableTshirt ? '<span class="required-star">*</span>' : ''}</label>
                                                    <select
                                                        name="attendees[${formIndex}][tshirt_size]"
                                                        class="form-select attendee-tshirt-size"
                                                        tabindex="-1"
                                                        aria-hidden="true"
                                                        data-category-id="${esc(catId)}"
                                                        ${enableTshirt ? 'required' : ''}
                                                    >
                                                        <option value="">${enableTshirt ? tr('Select T-shirt size') : tr('Select size (optional)')}</option>
                                                        ${eventTshirtSizes.map(size => {
                                                            const stock = eventTshirtStocks.find(row =>
                                                                String(row.size) === String(size) &&
                                                                (tshirtInventoryMode === 'shared'
                                                                    ? row.ticket_category_id === null
                                                                    : String(row.ticket_category_id) === String(catId))
                                                            );
                                                            const available = stock ? parseInt(stock.quantity, 10) : 0;
                                                            const unavailable = enableTshirt && available <= 0;
                                                            return `<option value="${esc(size)}" ${unavailable ? 'disabled' : ''}>${esc(size)}${unavailable ? ' — ' + tr('Sold out') : ''}</option>`;
                                                        }).join('')}
                                                    </select>
                                                    ${enableTshirt ? `<small class="text-muted tshirt-stock-message">${tr('Grey sizes are sold out and cannot be chosen.')}</small>` : ''}
                                                </div>
                                                ${sizeChartHtml()}
                                            </div>
                                        </div>
                                    ` : ''}
                                </div>
                            </div>
                        </div>
                    </div>

                    </div>
                `;

                card.innerHTML = fieldsHTML;
                container.appendChild(card);

                const nationalitySelectElem = card.querySelector('.nationality-select');
                const naingSelectElem = card.querySelector(`select[name="attendees[${formIndex}][nrc_naing]"]`);

                if (nationalitySelectElem) nationalitySelectElem.value = "";
                if (naingSelectElem) naingSelectElem.value = "";

                formIndex++;
            }
        });

        if (stepsEl) stepsEl.setAttribute('data-step', formIndex > 0 ? '2' : '1');

        if (checkoutSection) {
            if (formIndex > 0) {
                checkoutSection.style.display = 'block';
                calculateTotals();
            } else {
                checkoutSection.style.display = 'none';
            }
        }

        updateTshirtSizeAvailability();
    }

    function restorePreviousRegistration() {
        if (!Array.isArray(restoredAttendees) || restoredAttendees.length === 0) {
            return;
        }

        const attendees = Object.keys(restoredAttendees)
            .sort((a, b) => Number(a) - Number(b))
            .map(key => restoredAttendees[key]);

        // Restore ticket quantities from the original attendee selections.
        const quantities = {};

        attendees.slice(together ? 1 : 0).forEach(attendee => {
            const categoryId = String(attendee.ticket_category_id);
            quantities[categoryId] = (quantities[categoryId] || 0) + 1;
        });

        qtyInputs.forEach(input => {
            input.value = quantities[String(input.getAttribute('data-id'))] || 0;
        });

        // Restore Group Buy selection without resetting ticket quantities.
        const restoredDeal = groupBuyDeals.find(deal =>
            String(deal.id) === String(restoredGroupBuyId)
        );

        if (!isExtra()) registrationMode = restoredDeal ? 'group' : 'individual';
        activeDeal = restoredDeal || null;

        registrationModeButtons.forEach(button => {
            const selected = button.getAttribute('data-mode') === registrationMode;
            button.classList.toggle('is-active', selected);
            button.setAttribute('aria-pressed', selected ? 'true' : 'false');
        });

        if (groupBuyPanel) {
            groupBuyPanel.hidden = !restoredDeal;
        }

        if (groupBuyInput) {
            groupBuyInput.value = restoredDeal ? restoredDeal.id : '';
            groupBuyInput.disabled = !restoredDeal;
        }

        if (groupNameField && groupNameInput) {
            groupNameField.style.display = restoredDeal ? 'block' : 'none';
            groupNameInput.disabled = !restoredDeal;
            groupNameInput.required = !!restoredDeal;
            groupNameInput.value = restoredDeal ? (restoredGroupName || '') : '';
        }

        // Generate the participant forms using the restored quantities.
        renderForms();

        const cards = Array.from(container.querySelectorAll('.attendee-card'));

        attendees.forEach((attendee, index) => {
            const card = cards[index];
            if (!card) return;

            // Restore all attendee fields that were carried through the waiver.
            Object.entries(attendee).forEach(([field, value]) => {
                if (field === 'ticket_category_id' || field === 'sponsor_attendee_id') return;

                const fieldName = `attendees[${index}][${field}]`;

                let element = Array.from(card.querySelectorAll('[name]'))
                    .find(input => input.name === fieldName);

                // These values are hidden fields rather than visible form controls.
                if (!element && ['nrc_passport', 'promo_code_id'].includes(field)) {
                    element = document.createElement('input');
                    element.type = 'hidden';
                    element.name = fieldName;
                    card.appendChild(element);
                }

                if (element) {
                    element.value = value ?? '';
                }
            });

            if (attendee.promo_code_id) {
                restoredPromoIds[index] = true;
            }

            // Restore nationality-dependent controls.
            const nationality = card.querySelector('.nationality-select');

            if (nationality) {
                toggleNationality(index, nationality.value);

                if (nationality.value === 'Foreigner') {
                    const passportInput = card.querySelector(
                        `[name="attendees[${index}][passport_number]"]`
                    );

                    if (passportInput && attendee.nrc_passport) {
                        passportInput.value = attendee.nrc_passport;
                    }
                }
            }

            const medicalSelect = card.querySelector('.medical-select');
            if (medicalSelect) {
                toggleMedical(index, medicalSelect.value);
            }

            const itraSelect = card.querySelector('.itra-select');
            if (itraSelect) {
                toggleITRA(index, itraSelect.value);
            }

            // If this attendee's selected size is full, show only the
            // alternative sizes returned by the reservation service.
            const isUnavailable = unavailableTshirtIndices
                .map(String)
                .includes(String(index));

            const tshirtSelect = card.querySelector('.attendee-tshirt-size');

            if (isUnavailable && tshirtSelect) {
                const previousSize = attendee.tshirt_size || '';
                const availableSizes =
                    serverAvailableTshirtSizes[index] || [];

                tshirtSelect.innerHTML = '';

                const placeholder = document.createElement('option');
                placeholder.value = '';
                placeholder.textContent = tr('Choose another size');
                tshirtSelect.appendChild(placeholder);

                // List every size, so sold-out ones show in grey
                eventTshirtSizes.forEach(size => {
                    const option = document.createElement('option');
                    option.value = size;
                    option.textContent = size;
                    option.disabled = !availableSizes.map(String).includes(String(size));
                    tshirtSelect.appendChild(option);
                });

                tshirtSelect.value = '';
                tshirtSelect.dataset.serverAvailable = '1';
                tshirtSelect.classList.add('is-invalid');

                syncSizeChips(tshirtSelect);

                let message;

                if (!availableSizes.length) {
                    message = tr('Sorry, your size is sold out and no other size is available right now.');
                } else if (previousSize) {
                    message = tr('Size') + ' ' + previousSize + ' ' + tr('is now sold out. You must choose another size!');
                } else {
                    message = tr('You must choose another T-shirt size!');
                }

                showSizeAlert(tshirtSelect.closest('.ev-size-field'), message);
            }
        });

        // Refresh the totals and availability after restoring the fields.
        calculateTotals();
        updateTshirtSizeAvailability();
        updateButtonStates();

        if (checkoutSection) {
            checkoutSection.style.display = 'block';
            // Jump straight to the size that must be changed
            const needsChange = container.querySelector('.ev-size-field.needs-change');

            (needsChange || checkoutSection).scrollIntoView({
                behavior: 'smooth',
                block: needsChange ? 'center' : 'start'
            });
        }
    }

    // ---------- Original ticket holder: NRC dropdowns or passport ----------
    const xp = {};
    ['nationality', 'state', 'type', 'number', 'passport', 'nrc-box', 'passport-box'].forEach(function (key) {
        xp[key] = document.getElementById('xp-' + key);
    });
    const xpDistrict = document.getElementById('nrc_district_xp');

    function composeSponsorNrc() {
        const foreigner = xp.nationality.value === 'Foreigner';
        xp['nrc-box'].hidden = foreigner;
        xp['passport-box'].hidden = !foreigner;

        let value = xp.passport.value.trim();

        if (!foreigner) {
            const complete = xp.state.value && xpDistrict.value && xp.type.value && xp.number.value.length === 6;
            value = complete
                ? xp.state.value + '/' + xpDistrict.value + '(' + xp.type.value + ')' + xp.number.value
                : '';
        }

        if (value !== extraNrcInput.value) {
            extraNrcInput.value = value;
            extraNrcInput.dispatchEvent(new Event('input')); // cancels the earlier verification
        }
    }

    function fillSponsorFields(value) {
        const parts = value.match(/^(\d+)\/(.+)\((.+)\)(\d{6})$/);

        if (parts) {
            xp.state.value = parts[1];
            updateDistricts('xp', parts[1]);
            xpDistrict.value = parts[2];
            xp.type.value = parts[3];
            xp.number.value = parts[4];
        } else {
            xp.nationality.value = 'Foreigner';
            xp.passport.value = value;
        }

        composeSponsorNrc();
    }

    if (extraNrcInput) {
        xp.state.addEventListener('change', function () {
            updateDistricts('xp', xp.state.value);
            composeSponsorNrc();
        });
        [xp.nationality, xpDistrict, xp.type].forEach(function (field) {
            field.addEventListener('change', composeSponsorNrc);
        });
        [xp.number, xp.passport].forEach(function (field) {
            field.addEventListener('input', function () {
                if (field === xp.number) field.value = field.value.replace(/[^0-9]/g, '').slice(0, 6);
                composeSponsorNrc();
            });
            field.addEventListener('keydown', function (e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    verifySponsor();
                }
            });
        });
    }

    // ---------- Already have a ticket, or buy both together ----------
    const wayButtons = document.querySelectorAll('[data-way]');
    const ownSelect = document.getElementById('xp-own-category');

    function setWay(way) {
        together = way === 'together';
        setRegistrationMode('extra_person'); // clears tickets and verification

        document.getElementById('xp-have').hidden = together;
        document.getElementById('xp-together').hidden = !together;
        wayButtons.forEach(function (button) {
            const selected = button.getAttribute('data-way') === way;
            button.classList.toggle('is-active', selected);
            button.setAttribute('aria-pressed', selected ? 'true' : 'false');
        });

        if (extraTypeInput) extraTypeInput.value = together ? 'bundle' : 'extra_person';
        if (together) chooseOwnTicket();
    }

    // In "together" mode the chosen ticket plays the part of the verified original.
    function chooseOwnTicket() {
        qtyInputs.forEach(function (input) { input.value = 0; });

        verifiedSponsor = ownSelect.value ? {
            id: null,
            categoryId: ownSelect.value,
            categoryMode: extraPersonCategoryMode,
            remaining: extraPersonAllowance,
            price: extraPersonPrice,
            fields: extraPersonEnabledFields
        } : null;

        if (verifiedSponsor && extraPersonCategoryMode !== 'select') {
            const guestInput = document.getElementById('qty-' + ownSelect.value);
            if (guestInput) guestInput.value = 1;
        }

        renderForms();
        updateButtonStates();
    }

    wayButtons.forEach(function (button) {
        button.addEventListener('click', function () { setWay(button.getAttribute('data-way')); });
    });
    if (ownSelect) ownSelect.addEventListener('change', chooseOwnTicket);

    // This page is always in Extra Person mode.
    setRegistrationMode('extra_person');

    if (restoredType === 'bundle' && ownSelect) {
        const first = Object.values(restoredAttendees || {})[0];
        if (first) ownSelect.value = String(first.ticket_category_id);
        setWay('together');
        restorePreviousRegistration();
    } else if (restoredType === 'extra_person' && restoredSponsorNrc) {
        // Verify again before restoring the participant details.
        fillSponsorFields(restoredSponsorNrc);
        verifySponsor(restorePreviousRegistration);
    }
});
</script>

@endpush