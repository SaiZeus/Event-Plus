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
            'event_id'                         => 'required|exists:events,id',
            'group_buy_id'                     => 'nullable|integer',
            'group_name'                       => 'nullable|string|max:255',
            'attendees'                        => 'required|array|min:1',
            'attendees.*.ticket_category_id'   => 'required|exists:ticket_categories,id',
            'attendees.*.promo_code_id'        => 'nullable|exists:promo_codes,id',
            'attendees.*.full_name'            => 'required|string|max:255',
            'attendees.*.email'                => 'required|email|max:255',
            'attendees.*.phone'                => 'required|string|max:50',
            'attendees.*.viber'                => 'nullable|string|max:50',
            'attendees.*.nrc_passport'          => 'required|string|max:100',
            'attendees.*.nationality'           => 'required|string|max:100',
            'attendees.*.tshirt_size'           => 'nullable|string|max:10',
            'attendees.*.father_name'           => 'nullable|string|max:255',
            'attendees.*.emergency_contact'     => 'nullable|string|max:50',
            'attendees.*.country'               => 'nullable|string|max:100',
            'attendees.*.gender'                => 'nullable|string',
            'attendees.*.date_of_birth'         => 'nullable|sometimes|date',
            'attendees.*.bib_name'              => 'nullable|string|max:10',
            'attendees.*.blood_type'            => 'nullable|string',
            'attendees.*.has_medical_condition' => 'nullable|string',
            'attendees.*.medical_details'       => 'nullable|string',
            'attendees.*.itra'                  => 'nullable|string',
            'attendees.*.itra_details'          => 'nullable|string',
            'attendees.*.address'               => 'nullable|string',
            'attendees.*.experience'            => 'nullable|string',
        ]);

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

    $itemPrice = (
        strtolower($attendeeData['nationality']) === 'foreigner'
        && $category->foreign_price
    )
        ? (float) $category->foreign_price
        : (float) $category->local_price;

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
         * Create order with Group Buy snapshots.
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

            'payment_method' => 'MMQR',
            'payment_status' => 'pending',
        ]);

        /*
         * Create attendee records.
         */
        foreach ($request->attendees as $attendeeData) {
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

            Attendee::create([
                'order_id'              => $order->id,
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
                'tshirt_size'           => $attendeeData['tshirt_size'] ?? null,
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

        return redirect()->route('checkout.payment', $order);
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
            $tokenResponse = Http::post("{$config['base_url']}/auth/token", [
                'userId'   => $config['user_id'],
                'password' => $config['password'],
            ]);

            if (! $tokenResponse->successful() || empty($tokenResponse['token'])) {
                Log::error('MMQR Auth Token Failed', [
                    'response' => $tokenResponse->json(),
                ]);

                try {
                    Mail::raw(
                        "MMQR Auth Token Failed for Order: {$orderNumber}. Response: "
                        . json_encode($tokenResponse->json()),
                        function ($message) use ($orderNumber) {
                            $message->to('eventplusticketing@gmail.com')
                                ->subject('❌ Payment Token Error - Order ' . $orderNumber);
                        }
                    );
                } catch (\Exception $mailEx) {
                    Log::error(
                        'Failed to send admin error email: '
                        . $mailEx->getMessage()
                    );
                }

                return null;
            }

            $token = $tokenResponse['token'];

            $qrResponse = Http::post("{$config['base_url']}/dynamicqr", [
                'token'                => $token,
                'sourceId'             => $config['source_id'],
                'transCurrency'        => '104',
                'transAmount'          => (float) $amount,
                'purposeOfTransaction' => 'Marathon Ticket',
                'referenceNo'          => $orderNumber,
                'merchantId'           => $config['mid'],
                'terminalId'           => $config['tid'],
            ]);

            if (
                $qrResponse->successful()
                && ($qrResponse['returnCode'] ?? null) === '0000'
            ) {
                return [
                    'qr_code_info'    => $qrResponse['qrCodeInfo'],
                    'qr_reference_no' => $qrResponse['qrReferenceNo'],
                    'expired_at'      => $qrResponse['qrExpiredDateTime'] ?? null,
                ];
            }

            Log::error('MMQR Dynamic QR Generation Failed', [
                'response' => $qrResponse->json(),
            ]);

            try {
                Mail::raw(
                    "MMQR QR Generation Failed for Order: {$orderNumber}. Response: "
                    . json_encode($qrResponse->json()),
                    function ($message) use ($orderNumber) {
                        $message->to('eventplusticketing@gmail.com')
                            ->subject('❌ QR Generation Error - Order ' . $orderNumber);
                    }
                );
            } catch (\Exception $mailEx) {
                Log::error(
                    'Failed to send admin error email: '
                    . $mailEx->getMessage()
                );
            }

            return null;
        } catch (Exception $e) {
            Log::error('MMQR Exception Encountered', [
                'error' => $e->getMessage(),
            ]);

            try {
                Mail::raw(
                    "MMQR Exception Encountered for Order: {$orderNumber}. Error: "
                    . $e->getMessage(),
                    function ($message) use ($orderNumber) {
                        $message->to('eventplusticketing@gmail.com')
                            ->subject('❌ Payment Gateway Exception - Order ' . $orderNumber);
                    }
                );
            } catch (\Exception $mailEx) {
                Log::error(
                    'Failed to send admin error email: '
                    . $mailEx->getMessage()
                );
            }

            return null;
        }
    }

    public function showPayment(Order $order)
    {
        if ($order->payment_status === 'paid') {
            return redirect()->route('checkout.success', $order);
        }

        if (
            $order->payment_status === 'pending'
            && $order->created_at->lt(now()->subMinutes(3))
        ) {
            try {
                $orderInfoText = "Order Number: {$order->order_number}\n"
                    . "Total Amount: {$order->total_amount}\n"
                    . "Status: Expired (Pending > 3 mins)";

                Mail::raw(
                    "Payment session expired for order:\n\n{$orderInfoText}",
                    function ($message) use ($order) {
                        $message->to('eventplusticketing@gmail.com')
                            ->subject(
                                '⚠️ Payment Session Expired - Order '
                                . $order->order_number
                            );
                    }
                );
            } catch (\Exception $mailEx) {
                Log::error(
                    'Failed to send session expiration email to admin: '
                    . $mailEx->getMessage()
                );
            }

            $order->attendees()->delete();
            $order->delete();

            return redirect()->route('home')->with(
                'error',
                'Your payment session has expired after 3 minutes. Please register again.'
            );
        }

        $order->load('attendees.ticketCategory');

        $mmqrData = $this->generateMmqrCode(
            $order->order_number,
            $order->total_amount
        );

        return view('checkout.payment', compact('order', 'mmqrData'));
    }

    public function completePayment(Request $request, Order $order)
{
    try {
        // Lock the order and process payment only once.
        DB::transaction(function () use ($order) {
            $lockedOrder = Order::where('id', $order->id)
                ->lockForUpdate()
                ->firstOrFail();

            $currentStatus = strtolower(
                (string) $lockedOrder->payment_status
            );

            if (in_array($currentStatus, ['paid', 'approved', 'completed'], true)) {
                return;
            }

            // Allocate T-shirt stock before confirming payment.
            app(OrderTshirtFulfillmentService::class)
                ->fulfill($lockedOrder);

            // The Order observer generates tickets, BIB numbers,
            // increments tickets_sold, and updates promo usage.
            $lockedOrder->update([
                'payment_status' => 'paid',
            ]);
        });

        $order->refresh();
        $order->load('attendees');

        // Send ticket emails after the payment transaction completes.
        $attendeeSummary = [];

        foreach ($order->attendees as $attendee) {
            SendTicketEmailJob::dispatch($attendee);

            $attendeeSummary[] = "Name: {$attendee->full_name} | "
                . "Email: {$attendee->email} | "
                . "Ticket Code: {$attendee->ticket_code}";
        }

        try {
            $successBody = "SUCCESSFUL PAYMENT CONFIRMATION\n\n"
                . "Order Number: {$order->order_number}\n"
                . "Total Amount: {$order->total_amount}\n\n"
                . "Attendees:\n"
                . implode("\n", $attendeeSummary);

            Mail::raw($successBody, function ($message) use ($order) {
                $message->to('eventplusticketing@gmail.com')
                    ->subject(
                        'SUCCESS: Payment Completed - Order '
                        . $order->order_number
                    );
            });
        } catch (\Exception $e) {
            Log::error(
                'Failed to send admin success summary email: '
                . $e->getMessage()
            );
        }

        return redirect()->route('checkout.success', $order);

    } catch (\Exception $e) {
        Log::error('Manual Payment Confirmation Failed', [
            'order_id' => $order->id,
            'error' => $e->getMessage(),
        ]);

        return redirect()
            ->back()
            ->with('error', 'Unable to confirm payment. Please try again.');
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
        $order->load('attendees');

        return view('checkout.success', compact('order'));
    }
}
