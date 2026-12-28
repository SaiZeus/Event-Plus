<?php

namespace App\Http\Controllers;

use App\Models\Event;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Models\Attendee;

class EventController extends Controller
{
    public function index()
    {
        $events = Event::with(['ticketCategories', 'items'])
            ->select('*')
            ->selectRaw("
                CASE 
                    WHEN status = 'live' THEN 1 
                    WHEN status = 'upcoming' THEN 2 
                    WHEN status = 'past' THEN 3 
                    ELSE 4 
                END as status_priority
            ")
            ->orderBy('status_priority', 'asc')
            ->orderBy('event_date', 'asc')
            ->get();

        $liveEvents     = $events->where('status', 'live');
        $upcomingEvents = $events->where('status', 'upcoming');
        $pastEvents     = $events->where('status', 'past');

        return view('index', compact('events', 'liveEvents', 'upcomingEvents', 'pastEvents'));
    }

    public function show(Event $event)
    {
        // A failed Extra Person checkout comes back here: send it to its own page.
        if (in_array(old('registration_type'), ['extra_person', 'bundle'], true) && $event->extra_person_enabled) {
            session()->reflash();

            return redirect()->route('deals.show', $event);
        }

        return $this->registrationView($event, 'events.show');
    }

    /**
     * Deals: events that have Extra Person switched on.
     */
    public function deals()
    {
        $events = Event::where('extra_person_enabled', true)
            ->whereIn('status', ['live', 'upcoming'])
            ->orderBy('status') // "live" sorts before "upcoming"
            ->orderBy('event_date')
            ->get();

        return view('events.deals', compact('events'));
    }

    public function extraPerson(Event $event)
    {
        abort_unless($event->extra_person_enabled, 404);

        return $this->registrationView($event, 'events.extra_person');
    }

    private function registrationView(Event $event, string $view)
    {
        // Load T-shirt stock together with the event so the registration page
        // can display the correct stock for shared or category-specific inventory.
        $event->load([
            'ticketCategories',
            'promoCodes',
            'items',
            'tshirtStocks',
            'groupBuys' => fn ($query) => $query->where('is_active', true)->orderBy('quantity'),
        ]);

        /*
         * Calculate overall capacity independently from category tickets_sold.
         * Extra Person registrations can count toward overall capacity even when
         * they are excluded from category capacity.
         *
         * Only paid-equivalent registrations count as sold capacity here.
         */
        $totalTicketsSold = Attendee::query()
            ->whereHas('order', function ($query) use ($event) {
                $query->where('event_id', $event->id)
                    ->whereIn('payment_status', ['paid', 'approved', 'completed']);
            })
            ->where(function ($query) use ($event) {
                $query->where(function ($originalQuery) {
                    $originalQuery->where('registration_type', 'original')
                        ->orWhereNull('registration_type');
                });

                if ((bool) $event->extra_person_counts_overall_capacity) {
                    $query->orWhere('registration_type', 'extra_person');
                }
            })
            ->count();

        $overallCapacity = $event->overall_capacity;
        $overallTicketsRemaining = $overallCapacity !== null
            ? max(0, $overallCapacity - $totalTicketsSold)
            : null;
        $isEventSoldOut = $overallCapacity !== null
            && $totalTicketsSold >= $overallCapacity;

        // GROUP BUY: build the deals the page can safely show.
        // A "selected categories" deal is dropped if none of its ticket types still exist.
        $categoryIds = $event->ticketCategories->pluck('id')->all();

        $groupBuys = $event->groupBuys->map(function ($deal) use ($categoryIds) {
            $allowedIds = null;

            if ($deal->ticket_scope === 'selected_categories') {
                $allowedIds = array_values(array_map(
                    'intval',
                    array_intersect($deal->allowed_ticket_category_ids ?? [], $categoryIds)
                ));

                if (empty($allowedIds)) {
                    return null;
                }
            }

            return [
                'id' => $deal->id,
                'name' => $deal->name,
                'quantity' => (int) $deal->quantity,
                'discount_amount' => (float) $deal->discount_amount,
                'discount_type' => $deal->discount_type ?? 'fixed',
                'ticket_scope' => $deal->ticket_scope,
                'allowed_ticket_category_ids' => $allowedIds,
            ];
        })->filter()->values();

        return view($view, compact(
            'event',
            'totalTicketsSold',
            'overallTicketsRemaining',
            'isEventSoldOut',
            'groupBuys' // GROUP BUY: added
        ));
    }

    /**
     * Show Intermediate Waiver Blade before Race Guide / Payment
     */
    public function showWaiver(Request $request, Event $event)
    {
        Log::info('=== STEP 2: WAIVER PAGE RECEIVED DATA ===');
        Log::info('Event ID:', ['event_id' => $event->id]);
        Log::info('Attendees Posted to Waiver:', $request->input('attendees', []));

        $attendeesInput = $request->input('attendees', session('_old_input.attendees', []));
        $promoCode      = $request->input('promo_code', session('_old_input.promo_code'));

        // GROUP BUY: carry the chosen deal through to the waiver step.
        $groupBuyId     = $request->input('group_buy_id', session('_old_input.group_buy_id'));
        $groupName  = $request->input('group_name', session('_old_input.group_name'));

        if (empty($attendeesInput)) {
            return redirect()->route('events.show', $event)
                ->with('error', 'Please complete registration details first.');
        }

        $attendees = [];
        foreach ($attendeesInput as $index => $data) {
            $nrcPassport = $data['nrc_passport'] ?? null;

            if (empty($nrcPassport)) {
                if (isset($data['nationality']) && $data['nationality'] === 'Foreigner') {
                    $nrcPassport = $data['passport_number'] ?? null;
                } else {
                    $state    = $data['nrc_state'] ?? '';
                    $district = $data['nrc_district'] ?? '';
                    $naing    = $data['nrc_naing'] ?? '';
                    $number   = $data['nrc_number'] ?? '';

                    if ($state && $district && $naing && $number) {
                        $nrcPassport = "{$state}/{$district}({$naing}){$number}";
                    }
                }
            }

            $data['nrc_passport'] = $nrcPassport;
            $attendees[$index] = $data;
        }

        // EXTRA PERSON: remember the sponsor details until checkout.
        $this->rememberExtraPerson($request, $event, $attendees);

        return view('events.waiver', compact('event', 'attendees', 'promoCode', 'groupBuyId', 'groupName'));
    }

    /**
     * Handle Waiver Submission -> Route to Race Guide or Checkout Process
     */
    public function acceptWaiver(Request $request, Event $event)
    {
        $this->restoreExtraPerson($request, $event);

        $attendees = $request->input('attendees', []);
        $promoCode = $request->input('promo_code');

        // GROUP BUY: keep the chosen deal when moving on to the race guide.
        $groupBuyId = $request->input('group_buy_id');
        $groupName  = $request->input('group_name');

        // === DEBUG LOG: WAIVER ACCEPT STEP ===
        Log::info('=== ACCEPT WAIVER METHOD EXECUTED ===', [
            'event_id'   => $event->id,
            'promo_code' => $promoCode,
            'attendees'  => $attendees,
        ]);

        foreach ($attendees as $idx => $att) {
            Log::info("Waiver Accept Attendee #{$idx} Check:", [
                'has_promo_id_key' => array_key_exists('promo_code_id', $att),
                'promo_code_id'    => $att['promo_code_id'] ?? 'MISSING/NULL',
            ]);
        }

        if (empty($attendees)) {
            Log::warning('Waiver Accept Failed: Attendees array empty');
            return redirect()->route('events.show', $event)
                ->with('error', 'Registration session expired. Please select your tickets again.');
        }

        // Strict non-empty check for race guide file paths
        $hasRaceGuide = !empty(trim($event->english_race_guide ?? '')) || !empty(trim($event->burmese_race_guide ?? ''));

        if ($hasRaceGuide) {
            Log::info('Routing to race_guide view. Checking if promo_code_id will be passed.');
            return view('events.race_guide', compact('event', 'attendees', 'promoCode', 'groupBuyId', 'groupName'));
        }

        Log::info('No race guide found. Forwarding request directly to CheckoutController@process');

        // If no Race Guide exists, forward directly to CheckoutController@process
        return app(CheckoutController::class)->process($request);
    }

    /**
     * Handle Race Guide Submission -> Route to Checkout Process
     */
    public function acceptRaceGuide(Request $request, Event $event)
    {
        $this->restoreExtraPerson($request, $event);

        $attendees = $request->input('attendees', []);

        if (empty($attendees)) {
            return redirect()->route('events.show', $event)
                ->with('error', 'Registration session expired. Please select your tickets again.');
        }

        return app(CheckoutController::class)->process($request);
    }

 

    /**
     * Session key tied to this event and these participants, so another tab
     * with a different registration cannot overwrite it.
     */
    private function extraPersonKey(Event $event, array $attendees): string
    {
        $documents = collect($attendees)
            ->map(fn ($attendee) => mb_strtolower(
                preg_replace('/\s+/u', '', (string) ($attendee['nrc_passport'] ?? ''))
            ))
            ->sort()
            ->implode('|');

        return "extra_person.{$event->id}." . sha1($documents);
    }

    private function rememberExtraPerson(Request $request, Event $event, array $attendees): void
    {
        $key = $this->extraPersonKey($event, $attendees);
        $input = fn (string $name) => $request->input($name, session("_old_input.{$name}"));

        $type = $input('registration_type');

        if (! in_array($type, ['extra_person', 'bundle'], true)) {
            session()->forget($key);

            return;
        }

        session()->put($key, [
            'registration_type'    => $type,
            'sponsor_attendee_id'  => $input('sponsor_attendee_id'),
            'sponsor_nrc_passport' => $input('sponsor_nrc_passport'),
        ]);
    }

    // CheckoutController verifies the sponsor again, so these are only carried over.
    private function restoreExtraPerson(Request $request, Event $event): void
    {
        $key = $this->extraPersonKey($event, $request->input('attendees', []));

        if ($details = session($key)) {
            $request->merge($details);
        }
    }

/**
 * Verify whether an original ticket holder can sponsor Extra Person registrations.
 */
public function verifyExtraPersonSponsor(Request $request, Event $event)
{
    if (!$event->extra_person_enabled) {
        return response()->json([
            'valid' => false,
            'message' => 'Guest / Partner registration is not available for this event.',
        ], 403);
    }

    $request->validate([
        'nrc_passport' => ['required', 'string', 'max:100'],
    ]);

    // Use exactly the same normalization as CheckoutController.
    $normalize = fn ($value) => mb_strtolower(
        preg_replace('/\s+/u', '', trim((string) $value))
    );

    $nrc = $normalize($request->input('nrc_passport'));

    // Find paid original attendees belonging to this event.
    // Normalize in PHP so spaces, tabs and other whitespace are handled consistently.
    $sponsor = Attendee::query()
        ->with(['ticketCategory', 'order'])
        ->where(function ($query) {
            $query->where('registration_type', 'original')
                ->orWhereNull('registration_type');
        })
        ->whereHas('order', function ($query) use ($event) {
            $query->where('event_id', $event->id)
                ->whereIn('payment_status', [
                    'paid',
                    'approved',
                    'completed',
                ]);
        })
        ->orderBy('id')
        ->get()
        ->first(function ($attendee) use ($normalize, $nrc) {
            return $normalize($attendee->nrc_passport) === $nrc;
        });

    if (!$sponsor) {
        return response()->json([
            'valid' => false,
            'message' => 'No paid original ticket was found for this NRC/passport in this event.',
        ]);
    }

    $allowance = (int) $event->extra_person_allowance;

    // Count paid Extra Person registrations and unexpired pending reservations.
    $used = Attendee::query()
        ->where('sponsor_attendee_id', $sponsor->id)
        ->where('registration_type', 'extra_person')
        ->whereHas('order', function ($query) {
            $query->where(function ($statusQuery) {
                $statusQuery
                    ->whereIn('payment_status', [
                        'paid',
                        'approved',
                        'completed',
                    ])
                    ->orWhere(function ($pendingQuery) {
                        $pendingQuery
                            ->where('payment_status', 'pending')
                            ->where(function ($expiryQuery) {
                                $expiryQuery
                                    ->whereNull('order_timeout_at')
                                    ->orWhere('order_timeout_at', '>', now());
                            });
                    });
            });
        })
        ->count();

    $remaining = max(0, $allowance - $used);

    if ($remaining < 1) {
        return response()->json([
            'valid' => false,
            'message' => 'This original ticket has used all its Guest / Partner allowances.',
            'allowance' => $allowance,
            'used' => $used,
            'remaining' => 0,
        ]);
    }

    return response()->json([
        'valid' => true,
        'message' => 'Original ticket verified successfully.',
        'sponsor_attendee_id' => $sponsor->id,
        'sponsor_ticket_category_id' => $sponsor->ticket_category_id,
        'allowance' => $allowance,
        'used' => $used,
        'remaining' => $remaining,
        'extra_person_price' => (float) $event->extra_person_price,
        'category_mode' => $event->extra_person_category_mode,
        'enabled_fields' => $event->extra_person_enabled_fields ?? [],
    ]);
}


}