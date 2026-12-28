@extends('layouts.master')

@section('title', __('MMQR Payment - Order #') . $order->order_number)

@push('styles')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css" crossorigin="anonymous" referrerpolicy="no-referrer">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@0,12..96,600;0,12..96,800&display=swap" rel="stylesheet">
@endpush

@section('content')

@php
    $amount = number_format($order->total_amount, 2);

    $paymentError = $paymentError ?? null;

    $qrPayload = ($mmqrData['qr_code_info'] ?? null) ?: $order->qr_code_info;

    $expiresAtMs = $order->payment_expires_at
        ? $order->payment_expires_at->getTimestamp() * 1000
        : null;

    $isPaid = in_array(
        strtolower((string) $order->payment_status),
        ['paid', 'approved', 'completed'],
        true
    );

    $isExpired = (bool) ($isExpired ?? false)
        || (
            $order->payment_expires_at
            && $order->payment_expires_at->isPast()
        );

    /*
    |--------------------------------------------------------------------------
    | EXTRA PERSON REGISTRATION
    |--------------------------------------------------------------------------
    */

    $orderAttendees = $order->attendees ?? collect();

    $hasExtraPerson = $orderAttendees->contains(function ($attendee) {
        return $attendee->registration_type === 'extra_person';
    });

    $hasOriginal = $orderAttendees->contains(function ($attendee) {
        return ($attendee->registration_type ?? 'original') === 'original';
    });

    $extraPersonCount = $orderAttendees->filter(function ($attendee) {
        return $attendee->registration_type === 'extra_person';
    })->count();

    /*
    |--------------------------------------------------------------------------
    | PROMO DETAILS
    |--------------------------------------------------------------------------
    */

    $promoAttendees = $orderAttendees->filter(function ($attendee) {
        return !empty($attendee->promo_code_id)
            && $attendee->registration_type !== 'extra_person';
    });

    $promoGroups = $promoAttendees->groupBy('promo_code_id');
@endphp

<div class="pay">

    {{-- HERO --}}

    <header class="pay-hero">
        <div class="container">

            <ol class="pay-steps" aria-label="{{ __('Registration progress') }}">

                <li class="is-done">
                    <span class="pay-steps__n" aria-hidden="true">
                        <i class="fas fa-check"></i>
                    </span>
                    {{ __('Tickets') }}
                </li>

                <li class="is-done">
                    <span class="pay-steps__n" aria-hidden="true">
                        <i class="fas fa-check"></i>
                    </span>
                    {{ __('Participant details') }}
                </li>

                <li class="is-done">
                    <span class="pay-steps__n" aria-hidden="true">
                        <i class="fas fa-check"></i>
                    </span>
                    {{ __('Waiver') }}
                </li>

                <li class="is-current" aria-current="step">
                    <span class="pay-steps__n" aria-hidden="true">
                        <i class="fas fa-credit-card"></i>
                    </span>
                    {{ __('Payment') }}
                </li>

            </ol>

            <h1 class="pay-title">{{ __('Scan to pay') }}</h1>

            <p class="pay-lead">
                {{ __('Scan the MMQR code with your banking app and keep this page open. We\'ll confirm your payment automatically.') }}
            </p>

        </div>
    </header>


    {{-- MAIN --}}

    <main class="pay-main">

        <div class="container">

            <div class="pay-grid">

                {{-- QR TICKET --}}

                <section class="pay-ticket-wrap" aria-label="{{ __('MMQR payment') }}">

                    <article class="pay-ticket" id="pay-ticket">

                        <div class="pay-ticket__top">

                            <p class="pay-label">{{ __('Total to pay') }}</p>

                            <p class="pay-amount">
                                {{ $amount }} <small>{{ __('MMK') }}</small>
                            </p>

                            <div class="pay-qr">

                                @if($qrPayload && !$isExpired && !$paymentError)

                                    <img
                                        id="imgQR"
                                        src="https://api.qrserver.com/v1/create-qr-code/?size=300x300&data={{ urlencode($qrPayload) }}"
                                        alt="{{ __('MMQR code for order :number', ['number' => $order->order_number]) }}"
                                    >

                                @elseif($isExpired)

                                    <p style="padding: 2rem; color: #be185d;">
                                        {{ __('This payment QR has expired.') }}
                                    </p>

                                @else

                                    <p style="padding: 2rem; color: #be185d;">
                                        {{ $paymentError ?: __('Payment QR could not be generated. Please try again shortly.') }}
                                    </p>

                                @endif

                                <div
                                    class="pay-qr__expired"
                                    id="pay-qr-expired"
                                    @if(!$isExpired) hidden @endif
                                >
                                    <i class="fas fa-hourglass-end" aria-hidden="true"></i>
                                    <strong>{{ __('QR expired') }}</strong>
                                </div>

                            </div>

                            <div class="pay-brand">

                                <span class="pay-brand__mmqr">MMQR</span>

                                <img
                                    src="{{ asset('assets/img/cb/logo.png') }}"
                                    alt="CB Bank"
                                >

                            </div>

                            <p class="pay-powered">
                                {{ __('Secure payment powered by CB Bank') }}
                            </p>

                            <p class="pay-phone-tip">
                                {{ __('Paying on this phone? Take a screenshot of the code and upload it on your banking app\'s scan screen, if it has that option.') }}
                            </p>

                        </div>

                        <div class="pay-ticket__perf" aria-hidden="true"></div>

                        <div class="pay-ticket__stub">

                            @if($paymentError && !$isExpired)

                                <div style="padding: 1rem; margin-bottom: 1rem; border-radius: 12px; background: #fff4e0; color: #92400e;">

                                    <strong>{{ __('Payment service unavailable') }}</strong>

                                    <p style="margin: .5rem 0 0;">
                                        {{ $paymentError }}
                                    </p>

                                    <p style="margin: .5rem 0 0;">
                                        {{ __('Please wait a moment and refresh this page. Your order has not been deleted.') }}
                                    </p>

                                </div>

                            @endif

                            <div
                                class="pay-timer"
                                id="pay-timer-block"
                                @if($isExpired || !$qrPayload || $paymentError) hidden @endif
                            >

                                <p class="pay-label">{{ __('QR expires in') }}</p>

                                <p class="pay-timer__time" id="timer_display" role="timer">
                                    03:00
                                </p>

                                <div class="pay-bar" aria-hidden="true">
                                    <span id="pay-bar-fill"></span>
                                </div>

                            </div>

                            <p class="pay-status" id="pay-status" role="status">

                                <span class="pay-spin" aria-hidden="true"></span>

                                <span id="pay-status-text">

                                    @if($isExpired)
                                        QR expired. Checking whether your payment was received…
                                    @elseif($paymentError)
                                        {{ __('Waiting for payment service…') }}
                                    @else
                                        {{ __('Waiting for payment confirmation…') }}
                                    @endif

                                </span>

                            </p>

                            {{-- SHOWN AFTER QR EXPIRY --}}

                            <div
                                class="pay-expired-actions"
                                id="pay-expired-actions"
                                @if(!$isExpired) hidden @endif
                            >

                                <p>
                                    {{ __('Your QR code has expired. We are still checking for payment confirmation. Please do not create another order or make another payment until this order is resolved.') }}
                                </p>

                                <p>
                                    {{ __('If you already paid, please wait for confirmation or contact Event PLUS support with your order reference.') }}
                                </p>

                            </div>

                        </div>

                    </article>

                </section>


                {{-- ORDER DETAILS + HOW TO PAY --}}

                <aside class="pay-side">

                    <section class="pay-card" aria-labelledby="pay-order-title">

                        <h2 class="pay-h" id="pay-order-title">
                            {{ __('Order details') }}
                        </h2>

                        <dl class="pay-facts">

                            {{-- MERCHANT --}}

                            <div class="pay-fact">

                                <span class="pay-fact__icon" aria-hidden="true">
                                    <i class="fas fa-store"></i>
                                </span>

                                <div>
                                    <dt>{{ __('Merchant') }}</dt>
                                    <dd>Event PLUS Team</dd>
                                </div>

                            </div>


                            {{-- ORDER REFERENCE --}}

                            <div class="pay-fact">

                                <span class="pay-fact__icon" aria-hidden="true">
                                    <i class="fas fa-hashtag"></i>
                                </span>

                                <div>
                                    <dt>{{ __('Order reference') }}</dt>
                                    <dd>{{ $order->order_number }}</dd>
                                </div>

                            </div>


                            {{-- REGISTRATION TYPE --}}

                            <div class="pay-fact">

                                <span class="pay-fact__icon" aria-hidden="true">

                                    <i class="fas {{
                                        $hasExtraPerson
                                            ? 'fa-user-plus'
                                            : ($order->isGroupBuy() ? 'fa-users' : 'fa-user')
                                    }}"></i>

                                </span>

                                <div>

                                    <dt>{{ __('Registration type') }}</dt>

                                    <dd>

                                        @if($hasExtraPerson && $hasOriginal)

                                            {{ __('Original + Guest / Partner') }}

                                        @elseif($hasExtraPerson)

                                            {{ __('Guest / Partner') }}

                                        @elseif($order->isGroupBuy())

                                            {{ __('Group Buy') }}

                                        @else

                                            {{ __('Individual') }}

                                        @endif

                                    </dd>

                                </div>

                            </div>


                            {{-- EXTRA PERSON DETAILS --}}

                            @if($hasExtraPerson)

                                <div class="pay-fact">

                                    <span class="pay-fact__icon" aria-hidden="true">
                                        <i class="fas fa-user-plus"></i>
                                    </span>

                                    <div>

                                        <dt>{{ __('Guest / Partner tickets') }}</dt>

                                        <dd>
                                            {{ __(':count tickets', ['count' => $extraPersonCount]) }}
                                        </dd>

                                    </div>

                                </div>

                            @endif


                            {{-- GROUP BUY DETAILS --}}
                            {{-- Extra Person orders cannot use Group Buy. --}}

                            @if($order->isGroupBuy() && !$hasExtraPerson)

                                <div class="pay-fact">

                                    <span class="pay-fact__icon" aria-hidden="true">
                                        <i class="fas fa-tag"></i>
                                    </span>

                                    <div>
                                        <dt>{{ __('Group deal') }}</dt>
                                        <dd>{{ $order->group_buy_name ?: __('Group Buy') }}</dd>
                                    </div>

                                </div>

                                @if(filled($order->group_name))

                                    <div class="pay-fact">

                                        <span class="pay-fact__icon" aria-hidden="true">
                                            <i class="fas fa-users-cog"></i>
                                        </span>

                                        <div>
                                            <dt>{{ __('Custom group name') }}</dt>
                                            <dd>{{ $order->group_name }}</dd>
                                        </div>

                                    </div>

                                @endif

                                <div class="pay-fact">

                                    <span class="pay-fact__icon" aria-hidden="true">
                                        <i class="fas fa-ticket-alt"></i>
                                    </span>

                                    <div>
                                        <dt>{{ __('Group tickets') }}</dt>
                                        <dd>{{ __(':count tickets', ['count' => $order->group_buy_quantity]) }}</dd>
                                    </div>

                                </div>

                                @if((float) $order->group_buy_discount > 0)

                                    <div class="pay-fact">

                                        <span class="pay-fact__icon" aria-hidden="true">
                                            <i class="fas fa-percent"></i>
                                        </span>

                                        <div>
                                            <dt>{{ __('Group Buy discount') }}</dt>
                                            <dd>
                                                - {{ number_format((float) $order->group_buy_discount, 2) }} {{ __('MMK') }}
                                            </dd>
                                        </div>

                                    </div>

                                @endif

                            @endif


                            {{-- PROMO CODE DETAILS --}}

                            @foreach($promoGroups as $promoCodeId => $promoGroupAttendees)

                                @php
                                    $promoAttendee = $promoGroupAttendees->first();

                                    $promoCode = $promoAttendee->promoCode ?? null;

                                    $promoDiscountTotal = $promoGroupAttendees->sum(function ($attendee) {
                                        return (float) ($attendee->discount_amount ?? 0);
                                    });
                                @endphp

                                <div class="pay-fact">

                                    <span class="pay-fact__icon" aria-hidden="true">
                                        <i class="fas fa-ticket-alt"></i>
                                    </span>

                                    <div>
                                        <dt>{{ __('Promo code') }}</dt>
                                        <dd>{{ $promoCode->code ?? __('Applied promo code') }}</dd>
                                    </div>

                                </div>

                                @if($promoDiscountTotal > 0)

                                    <div class="pay-fact">

                                        <span class="pay-fact__icon" aria-hidden="true">
                                            <i class="fas fa-percent"></i>
                                        </span>

                                        <div>
                                            <dt>{{ __('Promo discount') }}</dt>
                                            <dd>
                                                - {{ number_format($promoDiscountTotal, 2) }} {{ __('MMK') }}
                                            </dd>
                                        </div>

                                    </div>

                                @endif

                            @endforeach


                            {{-- AMOUNT DUE --}}

                            <div class="pay-fact">

                                <span class="pay-fact__icon" aria-hidden="true">
                                    <i class="fas fa-receipt"></i>
                                </span>

                                <div>
                                    <dt>{{ __('Amount due') }}</dt>
                                    <dd>{{ $amount }} {{ __('MMK') }}</dd>
                                </div>

                            </div>

                        </dl>

                    </section>


                    {{-- HOW TO PAY --}}

                    <section class="pay-card" aria-labelledby="pay-how-title">

                        <h2 class="pay-h" id="pay-how-title">
                            {{ __('How to pay') }}
                        </h2>

                        <ol class="pay-how">

                            <li>
                                <span class="pay-how__n" aria-hidden="true">1</span>
                                <span>
                                    {{ __('Open your banking app and choose scan or MMQR.') }}
                                </span>
                            </li>

                            <li>
                                <span class="pay-how__n" aria-hidden="true">2</span>
                                <span>
                                    {!! __('Scan the code and check the amount shows :amount before you confirm.', ['amount' => '<strong>' . e($amount) . ' ' . __('MMK') . '</strong>']) !!}
                                </span>
                            </li>

                            <li>
                                <span class="pay-how__n" aria-hidden="true">3</span>
                                <span>
                                    {{ __('Stay on this page. You\'ll move on automatically once the payment is confirmed.') }}
                                </span>
                            </li>

                        </ol>

                    </section>


                    {{-- NOTICE --}}

                    <p class="pay-notice">

                        <i class="fas fa-lock" aria-hidden="true"></i>

                        <span>
                            {{ __('Please don\'t close or refresh this page while your payment is being processed.') }}
                        </span>

                    </p>

                </aside>

            </div>

        </div>

    </main>

</div>

@endsection


@push('styles')

<style>

/* =========================================================
   TOKENS
========================================================= */

.pay {
    --pay-ink: #17122b;
    --pay-muted: #6b6580;
    --pay-pink: #db2777;
    --pay-pink-dark: #be185d;
    --pay-violet: #7c3aed;
    --pay-live: #e11d48;
    --pay-line: #e6e1f3;
    --pay-bg: #faf8ff;
    --pay-display: 'Bricolage Grotesque', system-ui, -apple-system, 'Segoe UI', sans-serif;

    color: var(--pay-ink);
}


/* =========================================================
   HERO
========================================================= */

.pay-hero {
    padding: clamp(1.5rem, 3.5vw, 2.5rem) 0 clamp(4rem, 8vw, 6rem);
    background:
        radial-gradient(55% 90% at 90% 30%, rgba(124, 58, 237, 0.4), transparent 70%),
        var(--pay-ink);
    color: #fff;
}

.pay-steps {
    display: flex;
    flex-wrap: wrap;
    gap: 0.6rem;
    margin: 0 0 1.75rem;
    padding: 0;
    list-style: none;
}

.pay-steps li {
    display: inline-flex;
    align-items: center;
    gap: 0.6rem;
    padding: 0.4rem 1rem 0.4rem 0.4rem;
    border: 1px solid rgba(255, 255, 255, 0.2);
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.06);
    color: rgba(255, 255, 255, 0.78);
    font-size: 0.9rem;
    font-weight: 600;
}

.pay-steps__n {
    display: grid;
    place-items: center;
    width: 1.8rem;
    height: 1.8rem;
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.16);
    font-size: 0.75rem;
    font-weight: 700;
}

.pay-steps .is-done .pay-steps__n {
    background: rgba(255, 255, 255, 0.9);
    color: var(--pay-ink);
    font-size: 0.7rem;
}

.pay-steps .is-current {
    border-color: transparent;
    background: #fff;
    color: var(--pay-ink);
}

.pay-steps .is-current .pay-steps__n {
    background: var(--pay-pink);
    color: #fff;
}

.pay-title {
    margin: 0 0 1rem;
    color: #fff;
    font-family: var(--pay-display);
    font-size: clamp(2rem, 4.8vw, 3.4rem);
    font-weight: 800;
    line-height: 1.05;
    letter-spacing: -0.025em;
}

.pay-lead {
    max-width: 52ch;
    margin: 0;
    color: rgba(255, 255, 255, 0.82);
    font-size: 1.0625rem;
    line-height: 1.65;
}


/* =========================================================
   MAIN
========================================================= */

.pay-main {
    position: relative;
    z-index: 3;
    margin-top: -2rem;
    padding: clamp(2rem, 5vw, 3rem) 0 clamp(3.5rem, 8vw, 6rem);
    border-radius: 32px 32px 0 0;
    background: var(--pay-bg);
}

.pay-grid {
    display: grid;
    grid-template-columns: minmax(0, 440px) minmax(0, 1fr);
    gap: 1.75rem;
    align-items: start;
    max-width: 960px;
    margin-inline: auto;
}

.pay-label {
    margin: 0;
    color: var(--pay-muted);
    font-size: 0.9rem;
    font-weight: 600;
}


/* =========================================================
   QR TICKET
========================================================= */

.pay-ticket {
    position: relative;
    overflow: hidden;
    border: 1px solid var(--pay-line);
    border-radius: 24px;
    background: #fff;
    box-shadow: 0 1px 2px rgba(23, 18, 43, 0.04), 0 18px 40px rgba(23, 18, 43, 0.08);
}

.pay-ticket__top {
    padding: 1.75rem 1.75rem 1.5rem;
    text-align: center;
}

.pay-amount {
    margin: 0.2rem 0 1.25rem;
    font-family: var(--pay-display);
    font-size: clamp(2rem, 6vw, 2.6rem);
    font-weight: 800;
    line-height: 1.1;
    letter-spacing: -0.025em;
    font-variant-numeric: tabular-nums;
    overflow-wrap: anywhere;
}

.pay-amount small {
    color: var(--pay-muted);
    font-size: 1rem;
    font-weight: 700;
    letter-spacing: 0;
}

.pay-qr {
    position: relative;
    width: min(290px, 100%);
    margin: 0 auto;
    padding: 0.9rem;
    border: 1.5px solid var(--pay-line);
    border-radius: 20px;
    background: #fff;
}

.pay-qr img {
    display: block;
    width: 100%;
    height: auto;
    aspect-ratio: 1 / 1;
    object-fit: contain;
    transition: filter 0.3s ease;
}

.pay-ticket.is-expired .pay-qr img {
    filter: blur(7px) grayscale(1);
    opacity: 0.5;
}

.pay-qr__expired {
    position: absolute;
    inset: 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    border-radius: 20px;
    color: var(--pay-ink);
    font-size: 1.15rem;
}

.pay-qr__expired[hidden] {
    display: none;
}

.pay-qr__expired i {
    color: var(--pay-live);
    font-size: 1.8rem;
}

.pay-brand {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.85rem;
    margin-top: 1.1rem;
}

.pay-brand__mmqr {
    padding: 0.25rem 0.7rem;
    border-radius: 8px;
    background: var(--pay-ink);
    color: #fff;
    font-size: 0.85rem;
    font-weight: 800;
    letter-spacing: 0.12em;
}

.pay-brand img {
    width: auto;
    height: 1.9rem;
}

.pay-powered {
    margin: 0.5rem 0 0;
    color: var(--pay-muted);
    font-size: 0.85rem;
}

.pay-phone-tip {
    margin: 1rem 0 0;
    padding: 0.8rem 1rem;
    border-radius: 14px;
    background: var(--pay-bg);
    color: #4b4563;
    font-size: 0.875rem;
    line-height: 1.55;
    text-align: left;
}


/* ---------- Perforation ---------- */

.pay-ticket__perf {
    position: relative;
    height: 0;
    margin: 0 26px;
    border-top: 2px dashed rgba(23, 18, 43, 0.2);
}

.pay-ticket__perf::before,
.pay-ticket__perf::after {
    content: "";
    position: absolute;
    top: -14px;
    width: 26px;
    height: 26px;
    border: 1px solid var(--pay-line);
    border-radius: 50%;
    background: var(--pay-bg);
}

.pay-ticket__perf::before {
    left: -39px;
    clip-path: inset(0 0 0 50%);
}

.pay-ticket__perf::after {
    right: -39px;
    clip-path: inset(0 50% 0 0);
}


/* ---------- Stub ---------- */

.pay-ticket__stub {
    padding: 1.5rem 1.75rem 1.75rem;
    text-align: center;
}

.pay-timer__time {
    margin: 0.1rem 0 0.7rem;
    font-family: var(--pay-display);
    font-size: 2.6rem;
    font-weight: 800;
    line-height: 1.05;
    letter-spacing: 0.02em;
    font-variant-numeric: tabular-nums;
}

.pay-bar {
    height: 6px;
    overflow: hidden;
    border-radius: 999px;
    background: #efeaf8;
}

.pay-bar span {
    display: block;
    height: 100%;
    border-radius: inherit;
    background: var(--pay-pink);
    transform-origin: left center;
    transition: transform 1s linear, background-color 0.3s ease;
}

.pay-ticket.is-urgent .pay-timer__time {
    color: var(--pay-live);
}

.pay-ticket.is-urgent .pay-bar span {
    background: var(--pay-live);
}

.pay-status {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.65rem;
    margin: 1.25rem 0 0;
    color: #4b4563;
    font-size: 0.95rem;
    font-weight: 600;
}

.pay-spin {
    flex: none;
    width: 1.05rem;
    height: 1.05rem;
    border: 2.5px solid #f3c6dc;
    border-top-color: var(--pay-pink);
    border-radius: 50%;
    animation: pay-spin 0.9s linear infinite;
}

@keyframes pay-spin {
    to {
        transform: rotate(360deg);
    }
}

.pay-ticket.is-expired .pay-spin,
.pay-ticket.is-paid .pay-spin {
    display: none;
}

.pay-done {
    margin-top: 1.25rem;
}

.pay-done__note {
    margin: 0.7rem 0 0;
    color: var(--pay-muted);
    font-size: 0.85rem;
    line-height: 1.5;
}

.pay-ticket.is-expired .pay-timer,
.pay-ticket.is-expired .pay-done {
    display: none;
}

.pay-expired-actions {
    margin-top: 1.25rem;
}

.pay-expired-actions[hidden] {
    display: none;
}

.pay-expired-actions p {
    margin: 0 0 1rem;
    color: var(--pay-muted);
    line-height: 1.6;
}


/* ---------- Buttons ---------- */

.pay-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.6rem;
    width: 100%;
    min-height: 3.25rem;
    padding: 0.8rem 1.6rem;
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
        box-shadow 0.2s ease,
        color 0.2s ease;
}

.pay-btn:focus-visible {
    outline: 3px solid var(--pay-violet);
    outline-offset: 3px;
}

.pay-btn--primary {
    background: var(--pay-pink);
    color: #fff !important;
    box-shadow: 0 10px 24px rgba(219, 39, 119, 0.3);
}

.pay-btn--primary:hover:not(:disabled) {
    background: var(--pay-pink-dark);
    transform: translateY(-2px);
    box-shadow: 0 14px 30px rgba(219, 39, 119, 0.4);
}

.pay-btn--primary:disabled {
    background: #e4dff0;
    color: #8a849c !important;
    box-shadow: none;
    cursor: wait;
}

.pay-btn--outline {
    border-color: var(--pay-ink);
    color: var(--pay-ink) !important;
}

.pay-btn--outline:hover {
    background: var(--pay-ink);
    color: #fff !important;
}


/* =========================================================
   SIDE
========================================================= */

.pay-side {
    display: grid;
    gap: 1.25rem;
}

.pay-card {
    padding: clamp(1.25rem, 3vw, 1.75rem);
    border: 1px solid var(--pay-line);
    border-radius: 22px;
    background: #fff;
    box-shadow: 0 1px 2px rgba(23, 18, 43, 0.04), 0 12px 28px rgba(23, 18, 43, 0.05);
}

.pay-h {
    margin: 0 0 1.1rem;
    font-family: var(--pay-display);
    font-size: 1.3rem;
    font-weight: 800;
    line-height: 1.2;
    letter-spacing: -0.015em;
}

.pay-facts {
    display: grid;
    gap: 1rem;
    margin: 0;
}

.pay-fact {
    display: flex;
    align-items: flex-start;
    gap: 0.85rem;
}

.pay-fact__icon {
    display: grid;
    flex: none;
    place-items: center;
    width: 2.5rem;
    height: 2.5rem;
    border-radius: 12px;
    background: #f3edfc;
    color: var(--pay-pink);
}

.pay-fact dt {
    margin: 0;
    color: var(--pay-muted);
    font-size: 0.85rem;
    font-weight: 600;
}

.pay-fact dd {
    margin: 0.1rem 0 0;
    font-weight: 700;
    overflow-wrap: anywhere;
}

.pay-how {
    display: grid;
    gap: 1rem;
    margin: 0;
    padding: 0;
    list-style: none;
}

.pay-how li {
    display: flex;
    align-items: flex-start;
    gap: 0.85rem;
    color: #4b4563;
    line-height: 1.6;
}

.pay-how li strong {
    color: var(--pay-ink);
}

.pay-how__n {
    display: grid;
    flex: none;
    place-items: center;
    width: 1.8rem;
    height: 1.8rem;
    border-radius: 50%;
    background: var(--pay-ink);
    color: #fff;
    font-size: 0.8rem;
    font-weight: 700;
}

.pay-notice {
    display: flex;
    align-items: flex-start;
    gap: 0.7rem;
    margin: 0;
    padding: 0.9rem 1.1rem;
    border-radius: 16px;
    background: #fff4e0;
    color: #6b3d06;
    font-size: 0.9375rem;
    line-height: 1.55;
}

.pay-notice i {
    margin-top: 0.25rem;
}


/* =========================================================
   SMALL SCREENS
========================================================= */

@media (max-width: 860px) {

    .pay-grid {
        grid-template-columns: minmax(0, 1fr);
        max-width: 480px;
    }

}

@media (max-width: 420px) {

    .pay-ticket__top,
    .pay-ticket__stub {
        padding-inline: 1.15rem;
    }

    .pay-timer__time {
        font-size: 2.25rem;
    }

}


/* =========================================================
   REDUCED MOTION
========================================================= */

@media (prefers-reduced-motion: reduce) {

    .pay *,
    .pay *::before,
    .pay *::after {
        animation: none !important;
        transition: none !important;
    }

    .pay-spin {
        border-top-color: #f3c6dc;
    }

}

</style>

@endpush


{{-- =========================================================
    3-MINUTE TIMER & REAL-TIME STATUS POLLING
========================================================= --}}

@push('scripts')

<script>
document.addEventListener('DOMContentLoaded', function () {

    const orderId = @json($order->reference);
    const successUrl = @json(route('checkout.success', $order));
    const statusUrl = '/api/check-order-status/' + encodeURIComponent(orderId);

    const expiresAt = @json($expiresAtMs);
    const initiallyExpired = @json($isExpired);
    const hasQr = @json((bool) $qrPayload);
    const hasPaymentError = @json((bool) $paymentError);

    const DURATION = 180000;
    const URGENT_AT = 30000;

    const ticket = document.getElementById('pay-ticket');
    const timerBlock = document.getElementById('pay-timer-block');
    const timerDisplay = document.getElementById('timer_display');
    const barFill = document.getElementById('pay-bar-fill');
    const statusText = document.getElementById('pay-status-text');
    const qrExpired = document.getElementById('pay-qr-expired');
    const expiredActions = document.getElementById('pay-expired-actions');

    let paidRedirecting = false;
    let expired = initiallyExpired || !expiresAt || !hasQr;
    let inFlight = false;
    let countdownId = null;
    let pollId = null;

    function pad(number) {
        return number < 10 ? '0' + number : String(number);
    }

    function stopCountdown() {
        clearInterval(countdownId);
        countdownId = null;
    }

    function paid() {

        if (paidRedirecting) return;

        paidRedirecting = true;

        stopCountdown();
        clearInterval(pollId);

        if (ticket) {
            ticket.classList.add('is-paid');
        }

        if (statusText) {
            statusText.textContent = @json(__('Payment received. Redirecting…'));
        }

        window.location.href = successUrl;
    }

    function expire() {

        if (expired || paidRedirecting) return;

        expired = true;

        stopCountdown();

        if (ticket) {
            ticket.classList.remove('is-urgent');
            ticket.classList.add('is-expired');
        }

        if (timerDisplay) {
            timerDisplay.textContent = '00:00';
        }

        if (barFill) {
            barFill.style.transform = 'scaleX(0)';
        }

        if (qrExpired) {
            qrExpired.hidden = false;
        }

        if (expiredActions) {
            expiredActions.hidden = false;
        }

        if (timerBlock) {
            timerBlock.hidden = true;
        }

        if (statusText) {
            statusText.textContent =
                @json(__('QR expired. Checking whether your payment was received…'));
        }

        // Continue payment polling after expiry.
    }

    function render() {

        if (paidRedirecting || expired) return;

        const left = Math.max(0, expiresAt - Date.now());
        const total = Math.ceil(left / 1000);

        if (timerDisplay) {

            timerDisplay.textContent =
                pad(Math.floor(total / 60)) + ':' + pad(total % 60);

        }

        if (barFill) {

            barFill.style.transform =
                'scaleX(' + Math.min(1, left / DURATION) + ')';

        }

        if (ticket) {

            ticket.classList.toggle(
                'is-urgent',
                left > 0 && left <= URGENT_AT
            );

        }

        if (left <= 0) {
            expire();
        }
    }

    function check() {

        if (paidRedirecting || inFlight) {
            return Promise.resolve();
        }

        inFlight = true;

        return fetch(statusUrl, {
            method: 'GET',
            cache: 'no-store',
            headers: {
                'Accept': 'application/json'
            }
        })

        .then(function (response) {

            if (!response.ok) {
                throw new Error('HTTP ' + response.status);
            }

            return response.json();

        })

        .then(function (data) {

            const status = String(data.status || '').toLowerCase();

            if (['paid', 'approved', 'completed'].includes(status)) {

                paid();

            } else if (expired && statusText) {

                statusText.textContent =
                    @json(__('QR expired. Payment has not yet been confirmed. Checking for bank updates…'));

            }

        })

        .catch(function (error) {

            console.error('Payment status check failed:', error);

        })

        .finally(function () {

            inFlight = false;

        });
    }

    // Hide the QR timer for missing QR or payment initialization errors.

    if (expired) {

        if (ticket) {
            ticket.classList.add('is-expired');
        }

        if (qrExpired && initiallyExpired) {
            qrExpired.hidden = false;
        }

        if (expiredActions && initiallyExpired) {
            expiredActions.hidden = false;
        }

    }

    // Check payment immediately.

    check();

    if (!expired) {

        render();

        countdownId = setInterval(render, 1000);

    }

    // Keep checking even after QR expiry.

    pollId = setInterval(check, 3000);

    document.addEventListener('visibilitychange', function () {

        if (document.visibilityState === 'visible') {

            render();
            check();

        }

    });

});
</script>

@endpush