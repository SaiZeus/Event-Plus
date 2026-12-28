<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Attendee;
use App\Models\User;
use App\Models\PromoCode;
use App\Models\TicketCategory;
use App\Models\Event;
use App\Models\EventGroupBuy;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use App\Jobs\SendTicketEmailJob;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Exception;
use App\Services\OrderTshirtFulfillmentService;
use Illuminate\Support\Facades\DB;
use App\Models\EventTshirtStock;

class CheckoutController extends Controller
{
    public function process(Request $request)
    {
        $request->validate([
            'event_id'                          => 'required|exists:events,id',
            'group_buy_id'                      => 'nullable|integer',
            'group_name'                        => 'nullable|string|max:255',
            'registration_type'                 => 'nullable|in:original,extra_person,bundle',
            'sponsor_attendee_id'               => 'nullable|required_if:registration_type,extra_person|integer',
            'sponsor_nrc_passport'              => 'nullable|required_if:registration_type,extra_person|string|max:100',
            'attendees'                         => 'required|array|min:1',
            'attendees.*.ticket_category_id'    => 'required|exists:ticket_categories,id',
            'attendees.*.promo_code_id'         => 'nullable|exists:promo_codes,id',
            'attendees.*.full_name'             => 'required|string|max:255',
            'attendees.*.email'                 => 'required|email|max:255',
            'attendees.*.phone'                 => 'required|string|max:50',
            'attendees.*.viber'                 => 'nullable|string|max:50',
            'attendees.*.nrc_passport'          => 'required|string|max:100',
            'attendees.*.nationality'           => 'required|string|max:100',
            'attendees.*.tshirt_size'           => 'nullable|string|max:10',
            'attendees.*.father_name'           => 'nullable|string|max:255',
            'attendees.*.emergency_contact'     => 'nullable|string|max:50',
            'attendees.*.country'               => 'nullable|string|max:100',
            'attendees.*.gender'                => 'nullable|string',
            'attendees.*.date_of_birth'         => 'nullable|sometimes|date|before_or_equal:' . now('Asia/Yangon')->subYearsNoOverflow(10)->toDateString(),
            'attendees.*.bib_name'              => 'nullable|string|max:10',
            'attendees.*.blood_type'            => 'nullable|string',
            'attendees.*.has_medical_condition' => 'nullable|string',
            'attendees.*.medical_details'       => 'nullable|string',
            'attendees.*.itra'                  => 'nullable|string',
            'attendees.*.itra_details'          => 'nullable|string',
            'attendees.*.address'               => 'nullable|string',
            'attendees.*.experience'            => 'nullable|string',
        ], [
            'attendees.*.date_of_birth.before_or_equal' => 'Each participant must be at least 10 years old.',
        ]);

        $isExtraPerson = $request->input('registration_type') === 'extra_person';

        // Bundle: the first attendee buys the original ticket, the rest are guests in the same order.
        $isBundle = $request->input('registration_type') === 'bundle';
        $ownIndex = array_key_first($request->input('attendees'));
        $isGuest = fn ($index) => $isExtraPerson || ($isBundle && $index !== $ownIndex);
        $guests = collect($request->attendees)->filter(fn ($attendee, $index) => $isGuest($index));

        if ($isBundle && $guests->isEmpty()) {
            throw ValidationException::withMessages([
                'attendees' => 'Please add at least one Guest / Partner ticket.',
            ]);
        }

        if (($isExtraPerson || $isBundle) && $request->filled('group_buy_id')) {
            throw ValidationException::withMessages([
                'group_buy_id' => 'Group Buy cannot be used with Guest / Partner registration.',
            ]);
        }

        if ($guests->pluck('promo_code_id')->filter()->isNotEmpty()) {
            throw ValidationException::withMessages([
                'attendees' => 'Promo codes cannot be used on Guest / Partner tickets.',
            ]);
        }

        $extraPersonPrice = ($isExtraPerson || $isBundle)
            ? (float) Event::findOrFail($request->event_id)->extra_person_price
            : null;

        /*
         * Validate the selected Group Buy deal.
         */
        $groupBuy = null;

        if ($request->filled('group_buy_id')) {
            $groupBuy = EventGroupBuy::where('id', $request->group_buy_id)
                ->where('event_id', $request->event_id)
                ->where('is_active', true)
                ->first();

            $groupBuyError = $groupBuy
                ? $this->validateGroupBuy($groupBuy, $request)
                : 'This group buy deal is no longer available. Please choose your tickets again.';

            if ($groupBuyError) {
                $event = Event::findOrFail($request->event_id);

                return redirect()
                    ->route('events.show', $event)
                    ->withErrors(['group_buy' => $groupBuyError]);
            }

            if (! $request->filled('group_name')) {
                return redirect()
                    ->back()
                    ->withInput()
                    ->withErrors([
                        'group_name' => 'Please enter a group name.',
                    ]);
            }
        }

        /*
         * Calculate ticket subtotal and validate promo codes.
         *
         * Promo discount is calculated individually for each attendee.
         * Group Buy discount is then applied individually to the remaining
         * price of each ticket.
         */
        $ticketSubtotal = 0;
        $promoDiscountTotal = 0;
        $groupBuyDiscount = null;

        $promoCache = [];
        $promoUsageInOrder = [];
        $ticketCalculations = [];

        foreach ($request->attendees as $index => $attendeeData) {
            $category = TicketCategory::findOrFail(
                $attendeeData['ticket_category_id']
            );

            if ((int) $category->event_id !== (int) $request->event_id) {
                throw ValidationException::withMessages([
                    "attendees.{$index}.ticket_category_id" =>
                        'One of the selected ticket categories does not belong to this event.',
                ]);
            }

            if ($isGuest($index)) {
                // One flat price for local and foreign participants.
                $itemPrice = $extraPersonPrice;
            } else {
                $itemPrice = (
                    strtolower($attendeeData['nationality']) === 'foreigner'
                    && $category->foreign_price
                )
                    ? (float) $category->foreign_price
                    : (float) $category->local_price;
            }

            $ticketSubtotal += $itemPrice;

            $itemPromoDiscount = 0;
            $promoId = $attendeeData['promo_code_id'] ?? null;

            if (!empty($promoId)) {
                // Load each promo code only once per checkout.
                if (!array_key_exists($promoId, $promoCache)) {
                    $promoCache[$promoId] = PromoCode::find($promoId);
                }

                $promo = $promoCache[$promoId];

                if (!$promo) {
                    throw ValidationException::withMessages([
                        "attendees.{$index}.promo_code_id" =>
                            'The selected promo code is no longer available.',
                    ]);
                }

                if ((int) $promo->event_id !== (int) $request->event_id) {
                    throw ValidationException::withMessages([
                        "attendees.{$index}.promo_code_id" =>
                            'This promo code is not valid for this event.',
                    ]);
                }

                if (!$promo->isValidForCategory((int) $category->id)) {
                    throw ValidationException::withMessages([
                        "attendees.{$index}.promo_code_id" =>
                            'This promo code is inactive, fully used, or not valid for this ticket category.',
                    ]);
                }

                // Count promo usage across all attendees in this order.
                $promoUsageInOrder[$promoId] =
                    ($promoUsageInOrder[$promoId] ?? 0) + 1;

                if (
                    $promo->max_uses > 0
                    && (
                        (int) $promo->uses_count
                        + $promoUsageInOrder[$promoId]
                    ) > (int) $promo->max_uses
                ) {
                    throw ValidationException::withMessages([
                        "attendees.{$index}.promo_code_id" =>
                            'This promo code does not have enough remaining uses for all selected attendees.',
                    ]);
                }

                // Calculate promo discount for this individual ticket.
                if ($promo->discount_type === 'percentage') {
                    $itemPromoDiscount = $itemPrice * (
                        (float) $promo->discount_value / 100
                    );
                } else {
                    $itemPromoDiscount = (float) $promo->discount_value;
                }

                // Never allow a ticket price to become negative.
                $itemPromoDiscount = min(
                    $itemPrice,
                    max(0, $itemPromoDiscount)
                );
            }

            $itemPromoDiscount = round($itemPromoDiscount, 2);

            $promoDiscountTotal += $itemPromoDiscount;

            $ticketCalculations[] = [
                'price' => $itemPrice,
                'promo_discount' => $itemPromoDiscount,
            ];
        }

        $ticketSubtotal = round($ticketSubtotal, 2);
        $promoDiscountTotal = round($promoDiscountTotal, 2);

        /*
         * Apply Group Buy discount per ticket.
         *
         * Promo discount is applied first.
         *
         * Fixed:
         * Deduct the fixed MMK amount from each qualifying ticket.
         *
         * Percentage:
         * Apply the percentage to each ticket's remaining price
         * after its promo discount.
         */
        $totalAfterDiscounts = 0;

        foreach ($ticketCalculations as $ticket) {
            $remainingPrice = max(
                0,
                $ticket['price'] - $ticket['promo_discount']
            );

            $itemGroupBuyDiscount = 0;

            if ($groupBuy) {
                $discountType = $groupBuy->discount_type ?? 'fixed';
                $discountValue = max(
                    0,
                    (float) $groupBuy->discount_amount
                );

                if ($discountType === 'percentage') {
                    $discountValue = min(100, $discountValue);

                    $itemGroupBuyDiscount = $remainingPrice * (
                        $discountValue / 100
                    );
                } else {
                    $itemGroupBuyDiscount = $discountValue;
                }

                // Cap the discount at this ticket's remaining price.
                $itemGroupBuyDiscount = min(
                    $remainingPrice,
                    max(0, $itemGroupBuyDiscount)
                );
            }

            $itemGroupBuyDiscount = round($itemGroupBuyDiscount, 2);

            $groupBuyDiscount = ($groupBuyDiscount ?? 0)
                + $itemGroupBuyDiscount;

            $totalAfterDiscounts += max(
                0,
                $remainingPrice - $itemGroupBuyDiscount
            );
        }

        if ($groupBuy) {
            $groupBuyDiscount = round($groupBuyDiscount ?? 0, 2);
        }

        $totalAmount = round(max(0, $totalAfterDiscounts), 2);

        /*
         * Check capacity, create order and attendees,
         * and reserve T-shirt stock atomically.
         */
        DB::beginTransaction();

        try {
            /*
            |--------------------------------------------------------------------------
            | CAPACITY PROTECTION
            |--------------------------------------------------------------------------
            | Lock the event first so simultaneous checkouts for this event
            | cannot both reserve the same remaining capacity.
            |
            | Pending orders count as reservations until their checkout timeout.
            | Paid, approved and completed orders count as confirmed registrations.
            |--------------------------------------------------------------------------
            */

            $now = now();

            /*
             * Lock the event row.
             * This serializes checkout capacity checks for this event.
             */
            $lockedEvent = Event::whereKey($request->event_id)
                ->lockForUpdate()
                ->firstOrFail();

            /*
             * Lock all selected ticket categories in ascending ID order.
             */
            $requestedCategoryIds = collect($request->attendees)
                ->pluck('ticket_category_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->sort()
                ->values();

            $lockedCategories = TicketCategory::where('event_id', $lockedEvent->id)
                ->whereIn('id', $requestedCategoryIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($lockedCategories->count() !== $requestedCategoryIds->count()) {
                throw ValidationException::withMessages([
                    'attendees' => 'One or more selected ticket categories are no longer available.',
                ]);
            }

            /*
             * Shared order-status conditions:
             *
             * 1. Paid / approved / completed registrations always count.
             * 2. Pending registrations count only while their checkout
             *    reservation has not expired.
             */
            $countableOrderStatuses = function ($query) use ($now) {
                $query->where(function ($statusQuery) use ($now) {
                    $statusQuery
                        ->whereIn('orders.payment_status', [
                            'paid',
                            'approved',
                            'completed',
                        ])
                        ->orWhere(function ($pendingQuery) use ($now) {
                            $pendingQuery
                                ->where('orders.payment_status', 'pending')
                                ->where(function ($expiryQuery) use ($now) {
                                    $expiryQuery
                                        ->whereNull('orders.order_timeout_at')
                                        ->orWhere('orders.order_timeout_at', '>', $now);
                                });
                        });
                });
            };

            /*
             * Extra Person: verify the sponsor again while the event is locked.
             */
            $sponsor = $isExtraPerson
                ? $this->lockAndValidateSponsor($request, $lockedEvent, $countableOrderStatuses)
                : null;

            if ($isBundle) {
                $this->validateBundle($request, $lockedEvent);
            }

            // One NRC/passport per event, for every registration type.
            $this->validateUniqueAttendeeDocuments(
                $request,
                $lockedEvent,
                $countableOrderStatuses
            );

            /*
             * Count existing registrations for the overall event capacity.
             */
            $overallRegistrationsQuery = DB::table('attendees')
                ->join('orders', 'orders.id', '=', 'attendees.order_id')
                ->where('orders.event_id', $lockedEvent->id);

            $countableOrderStatuses($overallRegistrationsQuery);

            /*
             * If Extra Person registrations should NOT affect overall capacity,
             * exclude them from the existing registration count.
             *
             * Legacy attendees with NULL registration_type count as original.
             */
            if (! $lockedEvent->extra_person_counts_overall_capacity) {
                $overallRegistrationsQuery->where(function ($typeQuery) {
                    $typeQuery
                        ->whereNull('attendees.registration_type')
                        ->orWhere('attendees.registration_type', 'original');
                });
            }

            $existingOverallRegistrations = $overallRegistrationsQuery->count();

            /*
             * Count the tickets being requested in this checkout.
             * Extra Person tickets count only when the event says so.
             */
            $originalCount = count($request->attendees) - $guests->count();

            $requestedOverallRegistrations = $originalCount
                + ($lockedEvent->extra_person_counts_overall_capacity ? $guests->count() : 0);

            /*
             * Check overall event capacity.
             * NULL means unlimited capacity.
             */
            if ($lockedEvent->overall_capacity !== null && $requestedOverallRegistrations > 0) {
                $overallCapacity = (int) $lockedEvent->overall_capacity;

                if (
                    $existingOverallRegistrations
                    + $requestedOverallRegistrations
                    > $overallCapacity
                ) {
                    $remaining = max(
                        0,
                        $overallCapacity - $existingOverallRegistrations
                    );

                    throw ValidationException::withMessages([
                        'attendees' => $remaining > 0
                            ? "Only {$remaining} ticket(s) remain for this event. Please reduce the number of attendees."
                            : 'Sorry, this event has reached its maximum capacity.',
                    ]);
                }
            }

            /*
            |--------------------------------------------------------------------------
            | CATEGORY CAPACITY
            |--------------------------------------------------------------------------
            | Check each selected category independently.
            |
            | NULL category capacity means unlimited.
            |--------------------------------------------------------------------------
            */

            $requestedPerCategory = collect($request->attendees)
                ->filter(fn ($attendee, $index) =>
                    ! $isGuest($index) || $lockedEvent->extra_person_counts_category_capacity)
                ->countBy(fn ($attendee) => (int) $attendee['ticket_category_id']);

            foreach ($requestedPerCategory as $categoryId => $requestedCount) {
                $category = $lockedCategories->get((int) $categoryId);

                if (! $category || $category->capacity === null) {
                    continue;
                }

                $categoryRegistrationsQuery = DB::table('attendees')
                    ->join('orders', 'orders.id', '=', 'attendees.order_id')
                    ->where('orders.event_id', $lockedEvent->id)
                    ->where('attendees.ticket_category_id', $category->id);

                $countableOrderStatuses($categoryRegistrationsQuery);

                /*
                 * Respect the independent category-capacity setting.
                 */
                if (! $lockedEvent->extra_person_counts_category_capacity) {
                    $categoryRegistrationsQuery->where(function ($typeQuery) {
                        $typeQuery
                            ->whereNull('attendees.registration_type')
                            ->orWhere('attendees.registration_type', 'original');
                    });
                }

                $existingCategoryRegistrations = $categoryRegistrationsQuery->count();

                $categoryCapacity = (int) $category->capacity;

                if (
                    $existingCategoryRegistrations + $requestedCount
                    > $categoryCapacity
                ) {
                    $remaining = max(
                        0,
                        $categoryCapacity - $existingCategoryRegistrations
                    );

                    throw ValidationException::withMessages([
                        'attendees' => $remaining > 0
                            ? "Only {$remaining} ticket(s) remain in the {$category->name} category."
                            : "Sorry, the {$category->name} category is sold out.",
                    ]);
                }
            }

            /*
            |--------------------------------------------------------------------------
            | END CAPACITY PROTECTION
            |--------------------------------------------------------------------------
            | If all checks pass, continue creating the order and attendees.
            |--------------------------------------------------------------------------
            */

            $order = Order::create([
                'event_id'       => $request->event_id,
                'order_number'   => 'ORD-' . strtoupper(Str::random(8)),
                'total_amount'   => $totalAmount,

                'group_buy_id'       => $groupBuy?->id,
                'group_buy_name'     => $groupBuy?->name,
                'group_name'         => $groupBuy
                    ? trim($request->group_name)
                    : null,
                'group_buy_quantity' => $groupBuy
                    ? count($request->attendees)
                    : null,
                'group_buy_discount' => $groupBuyDiscount,

                'payment_method' => $totalAmount <= 0 ? 'FREE' : 'MMQR',
                'payment_status' => 'pending',
                'order_timeout_at' => now()->addMinutes(5),
            ]);

            /*
             * Create attendee records.
             */
            $createdAttendees = [];

            foreach ($request->attendees as $index => $attendeeData) {
                $user = User::firstOrCreate(
                    ['email' => $attendeeData['email']],
                    [
                        'name'     => $attendeeData['full_name'],
                        'password' => bcrypt(Str::random(16)),
                    ]
                );

                $userCode = 'EP-' . str_pad(
                    $user->id,
                    4,
                    '0',
                    STR_PAD_LEFT
                );

                $createdAttendees[$index] = Attendee::create([
                    'order_id'              => $order->id,
                    'registration_type'     => $isGuest($index) ? 'extra_person' : 'original',
                    // In a bundle the original was created first, so guests can point to it.
                    'sponsor_attendee_id'   => $isGuest($index)
                        ? ($sponsor?->id ?? $createdAttendees[$ownIndex]->id)
                        : null,
                    'ticket_category_id'    => $attendeeData['ticket_category_id'],
                    'promo_code_id'         => $attendeeData['promo_code_id'] ?? null,
                    'full_name'             => $attendeeData['full_name'],
                    'father_name'           => $attendeeData['father_name'] ?? null,
                    'email'                 => $attendeeData['email'],
                    'phone'                 => $attendeeData['phone'],
                    'viber'                 => $attendeeData['viber'] ?? null,
                    'emergency_contact'     => $attendeeData['emergency_contact'] ?? null,
                    'nrc_passport'          => $attendeeData['nrc_passport'],
                    'nationality'           => $attendeeData['nationality'],
                    'country'               => $attendeeData['country'] ?? null,
                    'gender'                => $attendeeData['gender'] ?? null,
                    'date_of_birth'         => ! empty($attendeeData['date_of_birth'])
                        ? $attendeeData['date_of_birth']
                        : null,
                    'bib_name'              => null,
                    'tshirt_size'           => $attendeeData['tshirt_size'] ?? '', // column is NOT NULL,
                    'blood_type'            => $attendeeData['blood_type'] ?? null,
                    'has_medical_condition' => ! empty($attendeeData['has_medical_condition'])
                        ? $attendeeData['has_medical_condition']
                        : 'no',
                    'medical_details'       => $attendeeData['medical_details'] ?? null,
                    'itra'                  => ! empty($attendeeData['itra'])
                        ? $attendeeData['itra']
                        : 'no',
                    'itra_details'          => $attendeeData['itra_details'] ?? null,
                    'address'               => $attendeeData['address'] ?? null,
                    'experience'            => $attendeeData['experience'] ?? null,
                    'ticket_uuid'           => (string) Str::uuid(),
                    'ticket_code'           => null,
                    'user_code'             => $userCode,
                ]);
            }

            /*
             * Reserve all selected T-shirt sizes for 4 minutes.
             * The extra minute is a backend grace period.
             */
            $reservationResult = app(OrderTshirtFulfillmentService::class)
                ->reserve($order, now()->addMinutes(4));

            /*
             * If any size is unavailable, roll back the entire checkout.
             */
            if (! $reservationResult['success']) {
                $availableSizesByIndex = [];
                $errors = [];

                foreach ($reservationResult['unavailable'] ?? [] as $unavailable) {
                    $attendeeId = $unavailable['attendee_id'];

                    foreach ($createdAttendees as $index => $createdAttendee) {
                        if ((int) $createdAttendee->id === (int) $attendeeId) {
                            $availableSizesByIndex[$index] =
                                $unavailable['available_sizes'] ?? [];

                            $errors["attendees.{$index}.tshirt_size"] =
                                ($unavailable['reason'] ?? '') === 'invalid_size'
                                    ? 'Please select a valid T-shirt size.'
                                    : 'Your selected T-shirt size is full. Please choose another size.';

                            break;
                        }
                    }
                }

                if (empty($errors)) {
                    $errors['tshirt'] = 'We could not secure your T-shirt reservations. Please review your details and try again.';
                }

                $unavailableIndices = array_keys($availableSizesByIndex);

                DB::rollBack();

                $event = Event::findOrFail($request->input('event_id'));

                return redirect()
                    ->route('events.show', ['event' => $event])
                    ->withInput($request->all())
                    ->withErrors($errors)
                    ->with('tshirt_available_sizes', $availableSizesByIndex)
                    ->with('tshirt_unavailable_indices', $unavailableIndices);
            }

            /*
             * Free orders are completed immediately, without MMQR.
             * The Order observer generates ticket codes, BIB numbers and sales counts.
             */
            if ($totalAmount <= 0) {
                app(OrderTshirtFulfillmentService::class)
                    ->confirmReservations($order);

                $order->update([
                    'payment_status' => 'paid',
                    'paid_at' => now(),
                ]);

                DB::commit();

                // The order is already saved, so an email problem must not fail checkout.
                try {
                    foreach ($order->load('attendees')->attendees as $attendee) {
                        SendTicketEmailJob::dispatch($attendee);
                    }
                } catch (\Throwable $e) {
                    Log::error('Free order ticket email failed', [
                        'order_id' => $order->id,
                        'error' => $e->getMessage(),
                    ]);
                }

                return redirect()->route('checkout.success', $order);
            }

            DB::commit();

            return redirect()->route('checkout.payment', $order);

        } catch (ValidationException $e) {
            // Expected outcome (e.g. sold out): roll back without logging an error.
            DB::rollBack();

            throw $e;

        } catch (\Throwable $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            Log::error('Checkout creation or T-shirt reservation failed', [
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * Lock and check the sponsor, the allowance and the ticket categories.
     * Must be called inside the checkout transaction.
     */
    protected function lockAndValidateSponsor(
        Request $request,
        Event $event,
        \Closure $countableOrderStatuses
    ): Attendee {
        $fail = fn (string $message, string $field = 'sponsor_attendee_id') =>
            throw ValidationException::withMessages([$field => $message]);

        $normalize = fn ($value) => mb_strtolower(preg_replace('/\s+/u', '', (string) $value));

        if (! $event->extra_person_enabled) {
            $fail('Guest / Partner registration is not available for this event.');
        }

        $sponsor = Attendee::whereKey($request->sponsor_attendee_id)
            ->lockForUpdate()
            ->first();

        // The NRC must match too, so changing the hidden ID does not work.
        if (
            ! $sponsor
            || ! in_array($sponsor->registration_type, ['original', null], true)
            || (int) $sponsor->order?->event_id !== (int) $event->id
            || ! in_array(
                strtolower((string) $sponsor->order?->payment_status),
                ['paid', 'approved', 'completed'],
                true
            )
            || $normalize($sponsor->nrc_passport) !== $normalize($request->sponsor_nrc_passport)
        ) {
            $fail('The original ticket could not be verified. Please verify it again.');
        }

        // Allowance: paid registrations plus unexpired pending reservations.
        $usedQuery = DB::table('attendees')
            ->join('orders', 'orders.id', '=', 'attendees.order_id')
            ->where('attendees.sponsor_attendee_id', $sponsor->id)
            ->where('attendees.registration_type', 'extra_person');

        $countableOrderStatuses($usedQuery);

        $remaining = max(0, (int) $event->extra_person_allowance - $usedQuery->count());

        if (count($request->attendees) > $remaining) {
            $fail($remaining > 0
                ? "This original ticket has only {$remaining} Guest / Partner allowance(s) remaining."
                : 'This original ticket has no Guest / Partner allowance left.');
        }

        $sameCategoryOnly = ($event->extra_person_category_mode ?? 'same') === 'same';
        foreach ($request->attendees as $index => $attendeeData) {
            if (
                $sameCategoryOnly
                && (int) $attendeeData['ticket_category_id'] !== (int) $sponsor->ticket_category_id
            ) {
                $fail(
                    'Guest / Partner tickets must use the same category as the original ticket holder.',
                    "attendees.{$index}.ticket_category_id"
                );
            }
        }

        return $sponsor;
    }

    /**
     * Original and guest tickets bought together: same rules as a verified sponsor.
     */
    protected function validateBundle(Request $request, Event $event): void
    {
        $fail = fn (string $message) =>
            throw ValidationException::withMessages(['attendees' => $message]);

        if (! $event->extra_person_enabled) {
            $fail('Guest / Partner registration is not available for this event.');
        }

        $attendees = array_values($request->input('attendees'));
        $own = array_shift($attendees);
        $allowance = (int) $event->extra_person_allowance;

        if (count($attendees) > $allowance) {
            $fail("Each original ticket can have only {$allowance} Guest / Partner ticket(s).");
        }

        if (($event->extra_person_category_mode ?? 'same') === 'same') {
            foreach ($attendees as $guest) {
                if ((int) $guest['ticket_category_id'] !== (int) $own['ticket_category_id']) {
                    $fail('Guest / Partner tickets must use the same category as the original ticket.');
                }
            }
        }
    }

    /**
     * Enforce NRC/passport uniqueness across all registration types.
     * Must run inside the event-locked checkout transaction.
     */
    protected function validateUniqueAttendeeDocuments(
        Request $request,
        Event $event,
        \Closure $countableOrderStatuses
    ): void {
        $normalize = fn ($value) => mb_strtolower(preg_replace('/\s+/u', '', (string) $value));
        $fail = fn (int|string $index, string $message) =>
            throw ValidationException::withMessages([
                "attendees.{$index}.nrc_passport" => $message,
            ]);

        // Duplicates inside this checkout.
        $submitted = [];

        foreach ($request->attendees as $index => $attendeeData) {
            $document = $normalize($attendeeData['nrc_passport']);

            if ($document === '') {
                $fail($index, 'Please provide a valid NRC/passport number.');
            }

            if (isset($submitted[$document])) {
                $fail($index, 'The same NRC/passport cannot be registered more than once.');
            }

            $submitted[$document] = $index;
        }

        // Existing registrations that still count (paid or unexpired pending).
        $existingQuery = DB::table('attendees')
            ->join('orders', 'orders.id', '=', 'attendees.order_id')
            ->where('orders.event_id', $event->id);

        $countableOrderStatuses($existingQuery);

        foreach ($existingQuery->pluck('attendees.nrc_passport') as $existing) {
            $document = $normalize($existing);

            if (isset($submitted[$document])) {
                $fail($submitted[$document], 'This NRC/passport is already registered for this event.');
            }
        }
    }

    /**
     * Validate the selected Group Buy deal.
     *
     * The deal quantity is the minimum qualifying quantity.
     * Customers can purchase more tickets without changing their deal.
     */
    protected function validateGroupBuy(
        EventGroupBuy $groupBuy,
        Request $request
    ): ?string {
        $attendees = collect($request->input('attendees', []));

        if ($attendees->count() < (int) $groupBuy->quantity) {
            return "This group buy needs at least {$groupBuy->quantity} tickets.";
        }

        $categoryIds = $attendees
            ->pluck('ticket_category_id')
            ->map(fn ($id) => (int) $id);

        $uniqueIds = $categoryIds->unique()->values();

        // Every ticket must belong to the event owning the deal.
        $validCount = TicketCategory::where('event_id', $groupBuy->event_id)
            ->whereIn('id', $uniqueIds)
            ->count();

        if ($validCount !== $uniqueIds->count()) {
            return 'One of the selected tickets does not belong to this event.';
        }

        if ($groupBuy->ticket_scope === 'same_category') {
            if ($uniqueIds->count() !== 1) {
                return 'This group buy needs every ticket to be the same type.';
            }
        } else {
            $allowedIds = collect(
                $groupBuy->allowed_ticket_category_ids ?? []
            )->map(fn ($id) => (int) $id);

            if ($categoryIds->contains(
                fn ($id) => ! $allowedIds->contains($id)
            )) {
                return 'One of the selected tickets is not allowed in this group buy.';
            }
        }

        return null;
    }

    protected function generateMmqrCode($orderNumber, $amount)
    {
        $env = config('mmqr.environment', 'uat');
        $config = config("mmqr.{$env}");

        try {
            if (
                !is_array($config)
                || empty($config['base_url'])
                || empty($config['user_id'])
                || empty($config['password'])
                || empty($config['source_id'])
                || empty($config['mid'])
                || empty($config['tid'])
            ) {
                Log::error('MMQR configuration is incomplete.');

                return null;
            }

            // Get CB Bank authentication token.
            $tokenResponse = Http::timeout(20)->post(
                "{$config['base_url']}/auth/token",
                [
                    'userId' => $config['user_id'],
                    'password' => $config['password'],
                ]
            );

            if (
                !$tokenResponse->successful()
                || empty($tokenResponse['token'])
            ) {
                Log::error('MMQR Auth Token Failed', [
                    'response' => $tokenResponse->json(),
                    'order_number' => $orderNumber,
                ]);

                return null;
            }

            $token = $tokenResponse['token'];

            // Generate the dynamic QR only once for this order.
            $qrResponse = Http::timeout(20)->post(
                "{$config['base_url']}/dynamicqr",
                [
                    'token'                => $token,
                    'sourceId'             => $config['source_id'],
                    'transCurrency'        => '104',
                    'transAmount'          => (float) $amount,
                    'purposeOfTransaction' => 'Marathon Ticket',
                    'referenceNo'          => $orderNumber,
                    'merchantId'           => $config['mid'],
                    'terminalId'           => $config['tid'],
                ]
            );

            if (
                $qrResponse->successful()
                && ($qrResponse['returnCode'] ?? null) === '0000'
                && !empty($qrResponse['qrCodeInfo'])
                && !empty($qrResponse['qrReferenceNo'])
            ) {
                return [
                    'qr_code_info' => $qrResponse['qrCodeInfo'],
                    'qr_reference_no' => $qrResponse['qrReferenceNo'],
                    'expired_at' => $qrResponse['qrExpiredDateTime'] ?? null,
                ];
            }

            Log::error('MMQR Dynamic QR Generation Failed', [
                'response' => $qrResponse->json(),
                'order_number' => $orderNumber,
            ]);

            return null;

        } catch (\Throwable $e) {
            Log::error('MMQR Exception Encountered', [
                'order_number' => $orderNumber,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    public function showPayment(Order $order)
    {
        $paymentError = null;
        $isExpired = false;

        try {
            /*
             * Prevent simultaneous requests from generating duplicate QR codes.
             * The lock is held outside the database transaction.
             */
            $paymentData = \Illuminate\Support\Facades\Cache::lock(
                'mmqr-order-' . $order->id,
                90
            )->block(5, function () use ($order) {

                /*
                 * First inspect the order inside a short transaction.
                 */
                $state = DB::transaction(function () use ($order) {

                    $lockedOrder = Order::whereKey($order->id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    $status = strtolower(
                        (string) $lockedOrder->payment_status
                    );

                    if (in_array($status, ['paid', 'approved', 'completed'], true)) {
                        return ['paid' => true];
                    }

                    if ($status !== 'pending') {
                        return [
                            'error' => 'This order is no longer awaiting payment.',
                        ];
                    }

                    /*
                     * Reuse an existing QR. Never generate another
                     * QR just because the customer refreshed the page.
                     */
                    if (!empty($lockedOrder->qr_code_info)) {

                        if (!$lockedOrder->payment_expires_at) {
                            $lockedOrder->payment_expires_at =
                                $lockedOrder->created_at->copy()->addMinutes(3);

                            $lockedOrder->save();
                        }

                        if ($lockedOrder->payment_expires_at->isPast()) {
                            return [
                                'expired' => true,
                                'error' => 'Your payment QR has expired. Please contact support if you already made a payment.',
                            ];
                        }

                        return [
                            'mmqrData' => [
                                'qr_code_info' => $lockedOrder->qr_code_info,
                                'qr_reference_no' => $lockedOrder->qr_reference_no,
                                'expired_at' => $lockedOrder->payment_expires_at
                                    ->toIso8601String(),
                            ],
                        ];
                    }

                    /*
                     * Check existing T-shirt reservations before requesting
                     * a QR. Do not generate a QR for an expired reservation.
                     */
                    $reservations = $lockedOrder->tshirtReservations()->get();

                    if ($reservations->isNotEmpty()) {
                        foreach ($reservations as $reservation) {
                            if (
                                $reservation->status !== 'reserved'
                                || !$reservation->expires_at
                                || $reservation->expires_at->isPast()
                            ) {
                                return [
                                    'expired' => true,
                                    'error' => 'Your T-shirt reservation has expired. Please contact support before trying again.',
                                ];
                            }
                        }
                    }

                    return [
                        'generate' => true,
                        'order_number' => $lockedOrder->order_number,
                        'amount' => $lockedOrder->total_amount,
                    ];
                });

                if (!empty($state['paid'])) {
                    return ['paid' => true];
                }

                if (empty($state['generate'])) {
                    return $state;
                }

                /*
                 * Contact CB Bank OUTSIDE the database transaction.
                 */
                $generatedQr = $this->generateMmqrCode(
                    $state['order_number'],
                    $state['amount']
                );

                if (!$generatedQr) {
                    return [
                        'error' => 'We could not connect to the payment service or generate your QR code. Please try again shortly.',
                    ];
                }

                /*
                 * Read the bank's actual expiry.
                 */
                try {
                    $expiresAt = !empty($generatedQr['expired_at'])
                        ? \Illuminate\Support\Carbon::parse($generatedQr['expired_at'])
                        : now()->addMinutes(3);
                } catch (\Throwable $e) {
                    Log::error('Invalid MMQR expiry timestamp', [
                        'order_number' => $state['order_number'],
                    ]);

                    return [
                        'error' => 'The payment service returned an invalid QR expiry time. Please contact support.',
                    ];
                }

                if ($expiresAt->isPast()) {
                    return [
                        'expired' => true,
                        'error' => 'The payment service returned an expired QR code. Please try again or contact support.',
                    ];
                }

                /*
                 * Save the QR against the order.
                 * Lock the order again before saving.
                 */
                return DB::transaction(function () use (
                    $order,
                    $generatedQr,
                    $expiresAt
                ) {
                    $lockedOrder = Order::whereKey($order->id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    $status = strtolower(
                        (string) $lockedOrder->payment_status
                    );

                    if (in_array($status, ['paid', 'approved', 'completed'], true)) {
                        return ['paid' => true];
                    }

                    if ($status !== 'pending') {
                        return [
                            'error' => 'The order status changed while generating your QR. Please contact support.',
                        ];
                    }

                    /*
                     * If another process already saved a QR, reuse it.
                     */
                    if (!empty($lockedOrder->qr_code_info)) {
                        return [
                            'mmqrData' => [
                                'qr_code_info' => $lockedOrder->qr_code_info,
                                'qr_reference_no' => $lockedOrder->qr_reference_no,
                                'expired_at' => $lockedOrder->payment_expires_at
                                    ? $lockedOrder->payment_expires_at->toIso8601String()
                                    : null,
                            ],
                        ];
                    }

                    $lockedOrder->update([
                        'qr_code_info' => $generatedQr['qr_code_info'],
                        'qr_reference_no' => $generatedQr['qr_reference_no'],
                        'payment_expires_at' => $expiresAt,
                    ]);

                    /*
                     * Keep T-shirt reservations for one minute
                     * beyond the actual QR expiry.
                     */
                    $reservationExpiresAt = $expiresAt->copy()->addMinute();

                    $lockedOrder->tshirtReservations()
                        ->where('status', 'reserved')
                        ->update([
                            'expires_at' => $reservationExpiresAt,
                        ]);

                    return [
                        'mmqrData' => [
                            'qr_code_info' => $generatedQr['qr_code_info'],
                            'qr_reference_no' => $generatedQr['qr_reference_no'],
                            'expired_at' => $expiresAt->toIso8601String(),
                        ],
                    ];
                });
            });

        } catch (\Illuminate\Contracts\Cache\LockTimeoutException $e) {

            $paymentData = [
                'error' => 'Your payment request is already being processed. Please wait a moment and refresh the page.',
            ];

        } catch (\Throwable $e) {

            Log::error('Payment page processing failed', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);

            $paymentData = [
                'error' => 'We could not prepare your payment page. Please try again shortly.',
            ];
        }

        if (!empty($paymentData['paid'])) {
            return redirect()->route('checkout.success', $order);
        }

        $order->refresh();

        $order->load('attendees.ticketCategory');

        $mmqrData = $paymentData['mmqrData'] ?? null;

        $paymentError = $paymentData['error'] ?? null;

        $isExpired = $paymentData['expired'] ?? false;

        return view('checkout.payment', compact(
            'order',
            'mmqrData',
            'paymentError',
            'isExpired'
        ));
    }

    public function completePayment(Request $request, Order $order)
    {
        // This is a temporary testing shortcut.
        // Never allow manual payment confirmation in production.
        if (! app()->environment('local')) {
            abort(403, 'Manual payment confirmation is disabled.');
        }

        try {
            $wasAlreadyPaid = false;

            DB::transaction(function () use ($order, &$wasAlreadyPaid) {
                $lockedOrder = Order::whereKey($order->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $currentStatus = strtolower(
                    (string) $lockedOrder->payment_status
                );

                // Prevent duplicate payment processing.
                if (in_array(
                    $currentStatus,
                    ['paid', 'approved', 'completed'],
                    true
                )) {
                    $wasAlreadyPaid = true;
                    return;
                }

                if ($currentStatus !== 'pending') {
                    throw new \RuntimeException(
                        'This order is not awaiting payment.'
                    );
                }

                // Do not allow the testing shortcut to confirm an expired QR.
                if (
                    $lockedOrder->payment_expires_at
                    && $lockedOrder->payment_expires_at->isPast()
                ) {
                    throw new \RuntimeException(
                        'The payment QR has expired.'
                    );
                }

                // Confirm previously reserved T-shirt stock.
                app(OrderTshirtFulfillmentService::class)
                    ->confirmReservations($lockedOrder);

                // The Order observer handles ticket codes, BIB numbers,
                // ticket sales counts, and promo usage.
                $lockedOrder->update([
                    'payment_status' => 'paid',
                    'paid_at' => now(),
                ]);
            });

            $order->refresh();
            $order->load('attendees');

            // Send emails only after a new successful transition to paid.
            if (! $wasAlreadyPaid) {
                foreach ($order->attendees as $attendee) {
                    SendTicketEmailJob::dispatch($attendee);
                }

                try {
                    $attendeeSummary = [];

                    foreach ($order->attendees as $attendee) {
                        $attendeeSummary[] =
                            "Name: {$attendee->full_name} | "
                            . "Email: {$attendee->email} | "
                            . "Ticket Code: {$attendee->ticket_code}";
                    }

                    $successBody =
                        "LOCAL TEST PAYMENT CONFIRMATION\n\n"
                        . "Order Number: {$order->order_number}\n"
                        . "Total Amount: {$order->total_amount}\n\n"
                        . "Attendees:\n"
                        . implode("\n", $attendeeSummary);

                    Mail::raw($successBody, function ($message) use ($order) {
                        $message->to('eventplusticketing@gmail.com')
                            ->subject(
                                'LOCAL TEST: Payment Completed - Order '
                                . $order->order_number
                            );
                    });
                } catch (\Throwable $e) {
                    Log::error('Test payment summary email failed', [
                        'order_id' => $order->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            return redirect()->route('checkout.success', $order);

        } catch (\Throwable $e) {
            Log::error('Manual Payment Confirmation Failed', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);

            return redirect()
                ->back()
                ->with('error', $e->getMessage());
        }
    }

    public function replaceTshirtSize(
        Request $request,
        Order $order,
        Attendee $attendee
    ) {
        $request->validate([
            'tshirt_size' => 'required|string|max:20',
        ]);

        try {
            DB::transaction(function () use ($request, $order, $attendee) {
                $lockedOrder = Order::whereKey($order->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! in_array(
                    strtolower((string) $lockedOrder->payment_status),
                    ['paid', 'approved', 'completed'],
                    true
                )) {
                    abort(403, 'This order has not been paid.');
                }

                $lockedAttendee = Attendee::where('order_id', $lockedOrder->id)
                    ->whereKey($attendee->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($lockedAttendee->tshirt_fulfillment_status !== 'needs_selection') {
                    abort(403, 'This attendee does not need a replacement size.');
                }

                $lockedAttendee->load('ticketCategory.event');

                $event = $lockedAttendee->ticketCategory?->event;

                if (! $event || ! $event->enable_tshirt) {
                    abort(422, 'T-shirt selection is unavailable for this event.');
                }

                $selectedSize = strtoupper(trim($request->tshirt_size));

                $availableSizes = collect($event->tshirt_sizes ?? [])
                    ->map(fn ($size) => strtoupper(trim((string) $size)));

                if (! $availableSizes->contains($selectedSize)) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'tshirt_size' => 'Please select a valid T-shirt size.',
                    ]);
                }

                $categoryId = $event->tshirt_inventory_mode === 'separate'
                    ? $lockedAttendee->ticket_category_id
                    : null;

                $stockQuery = EventTshirtStock::where('event_id', $event->id)
                    ->where('size', $selectedSize);

                if ($categoryId === null) {
                    $stockQuery->whereNull('ticket_category_id');
                } else {
                    $stockQuery->where('ticket_category_id', $categoryId);
                }

                $stock = $stockQuery->lockForUpdate()->first();

                if (! $stock || $stock->quantity < 1) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'tshirt_size' => 'Sorry, this size is now full. Please choose another size.',
                    ]);
                }

                $stock->decrement('quantity');

                $lockedAttendee->update([
                    'tshirt_size' => $selectedSize,
                    'tshirt_fulfillment_status' => 'fulfilled',
                ]);
            });

            return redirect()
                ->back()
                ->with('success', 'Your T-shirt size has been confirmed.');

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error(
                'T-shirt replacement failed',
                [
                    'order_id' => $order->id,
                    'attendee_id' => $attendee->id,
                    'error' => $e->getMessage(),
                ]
            );

            return redirect()
                ->back()
                ->with('error', 'Unable to update your T-shirt size. Please try again.');
        }
    }

    public function success(Order $order)
    {
        // Only paid orders can access the success/receipt page.
        if ($order->payment_status !== 'paid') {
            return redirect()
                ->route('checkout.payment', $order)
                ->with('error', 'Your payment has not been confirmed yet.');
        }

        $order->load([
            'attendees.ticketCategory.event',
            'tshirtReservations',
        ]);

        return view('checkout.success', compact('order'));
    }
}