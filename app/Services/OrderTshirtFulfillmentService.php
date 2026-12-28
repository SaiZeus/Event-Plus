<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Attendee;
use App\Models\EventTshirtStock;
use App\Models\OrderTshirtReservation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use RuntimeException;

class OrderTshirtFulfillmentService
{
    /**
     * Reserve every required T-shirt size for an order.
     *
     * Locking order:
     * 1. Order
     * 2. Stock rows (sorted)
     * 3. Reservation rows
     *
     * All reservations are created together or none are created.
     */
    public function reserve(Order $order, Carbon $expiresAt): array
    {
        return DB::transaction(function () use ($order, $expiresAt) {

            $lockedOrder = Order::whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (in_array(
                strtolower((string) $lockedOrder->payment_status),
                ['paid', 'approved', 'completed'],
                true
            )) {
                throw new RuntimeException(
                    'Cannot reserve T-shirts for an already paid order.'
                );
            }

            $attendees = $lockedOrder->attendees()
                ->with('ticketCategory.event')
                ->orderBy('id')
                ->get();

            [$groups, $unavailable, $notRequired] =
                $this->buildExpectedGroups($attendees);

            if (! empty($unavailable)) {
                return [
                    'success' => false,
                    'already_reserved' => false,
                    'unavailable' => $unavailable,
                ];
            }

            ksort($groups);

            // Lock all relevant stock rows in deterministic order.
            $stockRows = $this->lockStockRows($groups);

            // Lock this order's existing reservations after stock rows.
            $existing = OrderTshirtReservation::where(
                'order_id',
                $lockedOrder->id
            )
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($existing->isNotEmpty()) {
                // Never treat partial, duplicate or stale reservations as complete.
                $existingGroups = [];

                foreach ($existing as $reservation) {
                    $key = $this->groupKey(
                        $reservation->event_id,
                        $reservation->ticket_category_id,
                        $reservation->size
                    );

                    // Duplicate reservation group: reject instead of overwriting.
                    if (isset($existingGroups[$key])) {
                        return [
                            'success' => false,
                            'already_reserved' => false,
                            'unavailable' => [],
                            'error' => 'duplicate_existing_reservations',
                        ];
                    }

                    $existingGroups[$key] = [
                        'quantity' => (int) $reservation->quantity,
                        'status' => $reservation->status,
                        'expires_at' => $reservation->expires_at,
                    ];
                }

                if (count($existingGroups) !== count($groups)) {
                    return [
                        'success' => false,
                        'already_reserved' => false,
                        'unavailable' => [],
                        'error' => 'existing_reservations_incomplete',
                    ];
                }

                foreach ($groups as $key => $group) {
                    $reservation = $existingGroups[$key] ?? null;

                    if (
                        ! $reservation
                        || $reservation['status'] !== 'reserved'
                        || $reservation['quantity'] !== count($group['attendees'])
                        || ! $reservation['expires_at']
                        || Carbon::parse($reservation['expires_at'])->lte(now())
                    ) {
                        return [
                            'success' => false,
                            'already_reserved' => false,
                            'unavailable' => [],
                            'error' => 'existing_reservations_invalid',
                        ];
                    }
                }

                // Also ensure no unexpected reservation keys exist.
                foreach ($existingGroups as $key => $reservation) {
                    if (! isset($groups[$key])) {
                        return [
                            'success' => false,
                            'already_reserved' => false,
                            'unavailable' => [],
                            'error' => 'unexpected_existing_reservation',
                        ];
                    }
                }

                foreach ($notRequired as $attendee) {
                    $attendee->update([
                        'tshirt_fulfillment_status' => 'not_required',
                    ]);
                }

                return [
                    'success' => true,
                    'already_reserved' => true,
                    'unavailable' => [],
                ];
            }

            // Check available stock, including reservations from other orders.
            foreach ($groups as $key => $group) {
                $stock = $stockRows[$key] ?? null;

                $reservedQuantity = $this->reservedQuantity($group);

                $available = max(
                    0,
                    (int) ($stock?->quantity ?? 0) - $reservedQuantity
                );

                $requested = count($group['attendees']);

                if ($available < $requested) {
                    foreach ($group['attendees'] as $attendee) {
                        $unavailable[] = [
                            'attendee_id' => $attendee->id,
                            'name' => $attendee->full_name,
                            'selected_size' => $group['size'],
                            'available_sizes' => $this->getAvailableSizes(
                                $attendee
                            ),
                            'reason' => 'stock_full',
                        ];
                    }
                }
            }

            // All-or-nothing: create nothing if any requested size is full.
            if (! empty($unavailable)) {
                return [
                    'success' => false,
                    'already_reserved' => false,
                    'unavailable' => $unavailable,
                ];
            }

            foreach ($groups as $group) {
                OrderTshirtReservation::create([
                    'order_id' => $lockedOrder->id,
                    'event_id' => $group['event_id'],
                    'ticket_category_id' => $group['ticket_category_id'],
                    'size' => $group['size'],
                    'quantity' => count($group['attendees']),
                    'status' => 'reserved',
                    'expires_at' => $expiresAt,
                ]);
            }

            foreach ($notRequired as $attendee) {
                $attendee->update([
                    'tshirt_fulfillment_status' => 'not_required',
                ]);
            }

            return [
                'success' => true,
                'already_reserved' => false,
                'unavailable' => [],
            ];
        }, 3);
    }

    /**
     * Return available size names only.
     * Never expose stock quantities to customers.
     */
    public function getAvailableSizes(Attendee $attendee): array
    {
        $attendee->loadMissing('ticketCategory.event');

        $event = $attendee->ticketCategory?->event;

        if (! $event || ! $event->enable_tshirt) {
            return [];
        }

        $categoryId = $event->tshirt_inventory_mode === 'separate'
            ? $attendee->ticket_category_id
            : null;

        $availableSizes = [];

        foreach ($event->tshirt_sizes ?? [] as $configuredSize) {
            $size = strtoupper(trim((string) $configuredSize));

            if ($size === '') {
                continue;
            }

            $query = EventTshirtStock::where('event_id', $event->id)
                ->where('size', $size);

            if ($categoryId === null) {
                $query->whereNull('ticket_category_id');
            } else {
                $query->where('ticket_category_id', $categoryId);
            }

            $stock = $query->first();

            $reserved = OrderTshirtReservation::query()
                ->where('event_id', $event->id)
                ->where('size', $size)
                ->where('status', 'reserved')
                ->when(
                    $categoryId === null,
                    fn ($q) => $q->whereNull('ticket_category_id'),
                    fn ($q) => $q->where(
                        'ticket_category_id',
                        $categoryId
                    )
                )
                ->sum('quantity');

            $remaining = (int) ($stock?->quantity ?? 0)
                - (int) $reserved;

            if ($remaining > 0) {
                $availableSizes[] = $size;
            }
        }

        return array_values(array_unique($availableSizes));
    }

    /**
     * Confirm reservations after a verified successful payment.
     *
     * Physical stock is deducted exactly once.
     * Orders without T-shirts are allowed to complete normally.
     */
    public function confirmReservations(Order $order): void
    {
        DB::transaction(function () use ($order) {

            $lockedOrder = Order::whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            $attendees = $lockedOrder->attendees()
                ->with('ticketCategory.event')
                ->orderBy('id')
                ->get();

            [$expectedGroups, $unavailable, $notRequired] =
                $this->buildExpectedGroups($attendees);

            if (! empty($unavailable)) {
                throw new RuntimeException(
                    'The order contains invalid T-shirt selections.'
                );
            }

            ksort($expectedGroups);

            // Read reservation snapshot.
            $reservationSnapshot = OrderTshirtReservation::where(
                'order_id',
                $lockedOrder->id
            )
                ->orderBy('id')
                ->get();

            // Orders without T-shirts can complete normally.
            if ($expectedGroups === []) {
                if ($reservationSnapshot->isNotEmpty()) {
                    throw new RuntimeException(
                        'Unexpected T-shirt reservations exist for this order.'
                    );
                }

                foreach ($notRequired as $attendee) {
                    $attendee->update([
                        'tshirt_fulfillment_status' => 'not_required',
                    ]);
                }

                return;
            }

            if ($reservationSnapshot->isEmpty()) {
                throw new RuntimeException(
                    'Required T-shirt reservations do not exist.'
                );
            }

            // Detect duplicate reservation groups before locking stock.
            $stockGroups = [];

            foreach ($reservationSnapshot as $reservation) {
                $key = $this->groupKey(
                    $reservation->event_id,
                    $reservation->ticket_category_id,
                    $reservation->size
                );

                if (isset($stockGroups[$key])) {
                    throw new RuntimeException(
                        'Duplicate reservation groups exist for this order.'
                    );
                }

                $stockGroups[$key] = [
                    'event_id' => $reservation->event_id,
                    'ticket_category_id' => $reservation->ticket_category_id,
                    'size' => $reservation->size,
                ];
            }

            ksort($stockGroups);

            // Maintain consistent lock order: stock before reservations.
            $stockRows = $this->lockStockRows($stockGroups);

            $reservations = OrderTshirtReservation::where(
                'order_id',
                $lockedOrder->id
            )
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            // Verify the locked reservation set matches the attendees.
            $actualGroups = [];

            foreach ($reservations as $reservation) {
                $key = $this->groupKey(
                    $reservation->event_id,
                    $reservation->ticket_category_id,
                    $reservation->size
                );

                if (isset($actualGroups[$key])) {
                    throw new RuntimeException(
                        'Duplicate reservation groups exist for this order.'
                    );
                }

                $actualGroups[$key] = (int) $reservation->quantity;
            }

            if (count($actualGroups) !== count($expectedGroups)) {
                throw new RuntimeException(
                    'The order reservations do not match its T-shirt selections.'
                );
            }

            foreach ($expectedGroups as $key => $group) {
                if (
                    ! isset($actualGroups[$key])
                    || $actualGroups[$key] !== count($group['attendees'])
                ) {
                    throw new RuntimeException(
                        'The reserved T-shirt quantities do not match the attendees.'
                    );
                }
            }

            // Check reservation states.
            $allConfirmed = $reservations->every(
                fn ($reservation) => $reservation->status === 'confirmed'
            );

            $allReserved = $reservations->every(
                fn ($reservation) => $reservation->status === 'reserved'
            );

            // A mixture of confirmed/released/reserved is invalid.
            if (! $allConfirmed && ! $allReserved) {
                throw new RuntimeException(
                    'Some T-shirt reservations cannot be confirmed.'
                );
            }

            // Idempotency: a repeated successful callback must not deduct stock again.
            if ($allConfirmed) {
                foreach ($expectedGroups as $group) {
                    foreach ($group['attendees'] as $attendee) {
                        $attendee->update([
                            'tshirt_fulfillment_status' => 'fulfilled',
                        ]);
                    }
                }

                foreach ($notRequired as $attendee) {
                    $attendee->update([
                        'tshirt_fulfillment_status' => 'not_required',
                    ]);
                }

                return;
            }

            // All reservations are still reserved. Verify stock first...
            foreach ($reservations as $reservation) {
                $key = $this->groupKey(
                    $reservation->event_id,
                    $reservation->ticket_category_id,
                    $reservation->size
                );

                $stock = $stockRows[$key] ?? null;

                if (
                    ! $stock
                    || (int) $stock->quantity < (int) $reservation->quantity
                ) {
                    throw new RuntimeException(
                        "Insufficient physical stock for reservation {$reservation->id}."
                    );
                }
            }

            // ...then deduct exactly once and confirm.
            foreach ($reservations as $reservation) {
                $key = $this->groupKey(
                    $reservation->event_id,
                    $reservation->ticket_category_id,
                    $reservation->size
                );

                $stock = $stockRows[$key];

                $stock->decrement(
                    'quantity',
                    (int) $reservation->quantity
                );

                $reservation->update([
                    'status' => 'confirmed',
                ]);
            }

            foreach ($expectedGroups as $group) {
                foreach ($group['attendees'] as $attendee) {
                    $attendee->update([
                        'tshirt_fulfillment_status' => 'fulfilled',
                    ]);
                }
            }

            foreach ($notRequired as $attendee) {
                $attendee->update([
                    'tshirt_fulfillment_status' => 'not_required',
                ]);
            }
        }, 3);
    }

    /**
     * Expire a pending order after its five-minute deadline
     * and release its T-shirt reservations atomically.
     *
     * This is the dedicated timeout path. It does not require
     * a CB Bank status check.
     */
    public function expirePendingOrder(Order $order): array
    {
        return DB::transaction(function () use ($order) {

            // Lock the order first to prevent races with payment callbacks.
            $lockedOrder = Order::whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                strtolower((string) $lockedOrder->payment_status) !== 'pending'
            ) {
                return [
                    'expired' => false,
                    'released' => 0,
                ];
            }

            // Existing orders without a timeout remain untouched.
            if (
                ! $lockedOrder->order_timeout_at
                || Carbon::parse($lockedOrder->order_timeout_at)->isFuture()
            ) {
                return [
                    'expired' => false,
                    'released' => 0,
                ];
            }

            // Read reservation keys before locking stock rows.
            $snapshot = OrderTshirtReservation::where(
                'order_id',
                $lockedOrder->id
            )
                ->where('status', 'reserved')
                ->orderBy('id')
                ->get();

            $groups = [];

            foreach ($snapshot as $reservation) {
                $key = $this->groupKey(
                    $reservation->event_id,
                    $reservation->ticket_category_id,
                    $reservation->size
                );

                $groups[$key] = [
                    'event_id' => $reservation->event_id,
                    'ticket_category_id' => $reservation->ticket_category_id,
                    'size' => $reservation->size,
                ];
            }

            ksort($groups);

            $releasedCount = 0;

            if (! empty($groups)) {
                // Preserve the existing stock-before-reservation lock order.
                $this->lockStockRows($groups);

                $reservations = OrderTshirtReservation::where(
                    'order_id',
                    $lockedOrder->id
                )
                    ->where('status', 'reserved')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                foreach ($reservations as $reservation) {
                    $reservation->update([
                        'status' => 'released',
                    ]);
                }

                $releasedCount = $reservations->count();
            }

            // Fail the order in the same transaction as the stock release.
            $lockedOrder->payment_status = 'failed';
            $lockedOrder->save();

            return [
                'expired' => true,
                'released' => $releasedCount,
            ];

        }, 3);
    }

    /**
     * Release reservations only after the bank has confirmed
     * that the payment was unsuccessful.
     *
     * QR expiry alone is NOT sufficient proof of non-payment.
     */
    public function releaseReservations(
        Order $order,
        bool $bankConfirmedUnsuccessful = false
    ): int {
        if (! $bankConfirmedUnsuccessful) {
            throw new RuntimeException(
                'Cannot release reservations without verified unsuccessful payment.'
            );
        }

        return DB::transaction(function () use ($order) {

            $lockedOrder = Order::whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (in_array(
                strtolower((string) $lockedOrder->payment_status),
                ['paid', 'approved', 'completed'],
                true
            )) {
                throw new RuntimeException(
                    'Cannot release reservations for a paid order.'
                );
            }

            // Read reservation keys before locking stock rows.
            $snapshot = OrderTshirtReservation::where(
                'order_id',
                $lockedOrder->id
            )
                ->where('status', 'reserved')
                ->orderBy('id')
                ->get();

            if ($snapshot->isEmpty()) {
                return 0;
            }

            $groups = [];

            foreach ($snapshot as $reservation) {
                $key = $this->groupKey(
                    $reservation->event_id,
                    $reservation->ticket_category_id,
                    $reservation->size
                );

                $groups[$key] = [
                    'event_id' => $reservation->event_id,
                    'ticket_category_id' => $reservation->ticket_category_id,
                    'size' => $reservation->size,
                ];
            }

            ksort($groups);

            // Maintain the same stock-before-reservation lock order.
            $this->lockStockRows($groups);

            $reservations = OrderTshirtReservation::where(
                'order_id',
                $lockedOrder->id
            )
                ->where('status', 'reserved')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($reservations as $reservation) {
                $reservation->update([
                    'status' => 'released',
                ]);
            }

            return $reservations->count();
        }, 3);
    }

    /**
     * Delete one attendee, returning their T-shirt to stock.
     * The order is deleted too when no attendee is left.
     */
    public function deleteAttendee(Attendee $attendee): void
    {
        DB::transaction(function () use ($attendee) {
            // Same lock order as elsewhere: order, stock, reservations.
            $order = Order::whereKey($attendee->order_id)->lockForUpdate()->first();

            $attendee = Attendee::with('ticketCategory.event')
                ->lockForUpdate()
                ->findOrFail($attendee->id);

            $event = $attendee->ticketCategory?->event;
            $size = strtoupper(trim((string) $attendee->tshirt_size));

            if ($order && $event && $event->enable_tshirt && $size !== ''
                && ! $this->extraPersonWithoutTshirt($attendee, $event)) {
                $categoryId = $event->tshirt_inventory_mode === 'separate'
                    ? $attendee->ticket_category_id
                    : null;

                $key = $this->groupKey($event->id, $categoryId, $size);

                $stock = $this->lockStockRows([$key => [
                    'event_id' => $event->id,
                    'ticket_category_id' => $categoryId,
                    'size' => $size,
                ]])[$key];

                $reservation = OrderTshirtReservation::where('order_id', $order->id)
                    ->where('event_id', $event->id)
                    ->where('size', $size)
                    ->where('ticket_category_id', $categoryId) // null becomes IS NULL
                    ->whereIn('status', ['reserved', 'confirmed'])
                    ->lockForUpdate()
                    ->first();

                // Stock was deducted only for confirmed or backfilled T-shirts.
                $deducted = $reservation
                    ? $reservation->status === 'confirmed'
                    : $attendee->tshirt_fulfillment_status === 'fulfilled';

                if ($deducted) {
                    $stock?->increment('quantity');
                }

                if ($reservation) {
                    if ($reservation->quantity > 1) {
                        $reservation->decrement('quantity');
                    } else {
                        $reservation->delete();
                    }
                }
            }

            $attendee->delete();

            if ($order && ! $order->attendees()->exists()) {
                OrderTshirtReservation::where('order_id', $order->id)->delete();
                $order->delete();
            }
        }, 3);
    }

    /**
     * Historical backfill for previously paid orders.
     * Never use this for new MMQR callback payments.
     */
    public function backfillExistingPaidAttendees(): int
    {
        return DB::transaction(function () {

            $attendees = Attendee::query()
                ->whereNull('tshirt_fulfillment_status')
                ->whereHas('order', function ($query) {
                    $query->whereIn('payment_status', [
                        'paid',
                        'approved',
                        'completed',
                    ]);
                })
                ->with('ticketCategory.event')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $stockGroups = [];

            foreach ($attendees as $attendee) {
                $event = $attendee->ticketCategory?->event;

                if (! $event || ! $event->enable_tshirt) {
                    $attendee->update([
                        'tshirt_fulfillment_status' => 'not_required',
                    ]);

                    continue;
                }

                // Extra Person without a T-shirt field needs no stock.
                if ($this->extraPersonWithoutTshirt($attendee, $event)) {
                    $attendee->update([
                        'tshirt_fulfillment_status' => 'not_required',
                    ]);

                    continue;
                }

                $size = strtoupper(trim((string) $attendee->tshirt_size));

                $availableSizes = collect($event->tshirt_sizes ?? [])
                    ->map(fn ($value) => strtoupper(trim((string) $value)));

                if ($size === '' || ! $availableSizes->contains($size)) {
                    $attendee->update([
                        'tshirt_fulfillment_status' => 'needs_selection',
                    ]);

                    continue;
                }

                $categoryId = $event->tshirt_inventory_mode === 'separate'
                    ? $attendee->ticket_category_id
                    : null;

                $key = $this->groupKey(
                    $event->id,
                    $categoryId,
                    $size
                );

                $stockGroups[$key] ??= [
                    'event_id' => $event->id,
                    'ticket_category_id' => $categoryId,
                    'size' => $size,
                    'attendees' => [],
                ];

                $stockGroups[$key]['attendees'][] = $attendee;
            }

            $this->allocateStockGroups($stockGroups);

            return $attendees->count();
        }, 3);
    }

    /**
     * Extra Person attendees need a T-shirt only when the event's
     * Extra Person form enables tshirt_size.
     */
    private function extraPersonWithoutTshirt(Attendee $attendee, $event): bool
    {
        return $attendee->registration_type === 'extra_person'
            && ! in_array(
                'tshirt_size',
                $event->extra_person_enabled_fields ?? [],
                true
            );
    }

    /**
     * Build expected stock groups from attendees.
     */
    private function buildExpectedGroups($attendees): array
    {
        $groups = [];
        $unavailable = [];
        $notRequired = [];

        foreach ($attendees as $attendee) {
            $event = $attendee->ticketCategory?->event;

            if (! $event || ! $event->enable_tshirt) {
                $notRequired[] = $attendee;
                continue;
            }

            if ($this->extraPersonWithoutTshirt($attendee, $event)) {
                $notRequired[] = $attendee;
                continue;
            }

            $size = strtoupper(trim((string) $attendee->tshirt_size));

            $configuredSizes = collect($event->tshirt_sizes ?? [])
                ->map(fn ($value) => strtoupper(trim((string) $value)));

            if ($size === '' || ! $configuredSizes->contains($size)) {
                $unavailable[] = [
                    'attendee_id' => $attendee->id,
                    'name' => $attendee->full_name,
                    'selected_size' => $size,
                    'available_sizes' => $this->getAvailableSizes($attendee),
                    'reason' => 'invalid_size',
                ];

                continue;
            }

            $categoryId = $event->tshirt_inventory_mode === 'separate'
                ? $attendee->ticket_category_id
                : null;

            $key = $this->groupKey(
                $event->id,
                $categoryId,
                $size
            );

            $groups[$key] ??= [
                'event_id' => $event->id,
                'ticket_category_id' => $categoryId,
                'size' => $size,
                'attendees' => [],
            ];

            $groups[$key]['attendees'][] = $attendee;
        }

        return [$groups, $unavailable, $notRequired];
    }

    /**
     * Lock stock rows in deterministic order.
     *
     * Missing stock rows are treated as zero stock.
     */
    private function lockStockRows(array $groups): array
    {
        ksort($groups);

        $stockRows = [];

        foreach ($groups as $key => $group) {
            $query = EventTshirtStock::where(
                'event_id',
                $group['event_id']
            )
                ->where('size', $group['size']);

            if ($group['ticket_category_id'] === null) {
                $query->whereNull('ticket_category_id');
            } else {
                $query->where(
                    'ticket_category_id',
                    $group['ticket_category_id']
                );
            }

            $stockRows[$key] = $query->lockForUpdate()->first();
        }

        return $stockRows;
    }

    /**
     * Count every still-reserved quantity.
     * Expired reservations remain counted until safely released.
     * Confirmed rows are excluded: their stock was already deducted.
     *
     * Uses a locking read so it sees the latest committed data even under
     * MySQL REPEATABLE READ. Call only inside a transaction, after the
     * stock row for this group has been locked.
     */
    private function reservedQuantity(array $group): int
    {
        return (int) OrderTshirtReservation::query()
            ->where('event_id', $group['event_id'])
            ->where('size', $group['size'])
            ->where('status', 'reserved')
            ->when(
                $group['ticket_category_id'] === null,
                fn ($q) => $q->whereNull('ticket_category_id'),
                fn ($q) => $q->where(
                    'ticket_category_id',
                    $group['ticket_category_id']
                )
            )
            ->lockForUpdate()
            ->sum('quantity');
    }

    /**
     * Generate a consistent stock group key.
     */
    private function groupKey(
        int $eventId,
        ?int $categoryId,
        string $size
    ): string {
        return implode('|', [
            $eventId,
            $categoryId ?? 'shared',
            strtoupper(trim($size)),
        ]);
    }

    /**
     * Legacy allocation used only for historical backfill.
     */
    private function allocateStockGroups(array $stockGroups): void
    {
        ksort($stockGroups);

        foreach ($stockGroups as $group) {
            $query = EventTshirtStock::where(
                'event_id',
                $group['event_id']
            )
                ->where('size', $group['size']);

            if ($group['ticket_category_id'] === null) {
                $query->whereNull('ticket_category_id');
            } else {
                $query->where(
                    'ticket_category_id',
                    $group['ticket_category_id']
                );
            }

            $stock = $query->lockForUpdate()->first();

            $remaining = (int) ($stock?->quantity ?? 0);

            foreach ($group['attendees'] as $attendee) {
                if ($stock && $remaining > 0) {
                    $stock->decrement('quantity');
                    $remaining--;

                    $attendee->update([
                        'tshirt_fulfillment_status' => 'fulfilled',
                    ]);
                } else {
                    $attendee->update([
                        'tshirt_fulfillment_status' => 'needs_selection',
                    ]);
                }
            }
        }
    }
}