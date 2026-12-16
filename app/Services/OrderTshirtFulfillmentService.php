<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Attendee;
use App\Models\EventTshirtStock;
use Illuminate\Support\Facades\DB;

class OrderTshirtFulfillmentService
{
    /**
     * Allocate T-shirt stock after a new payment succeeds.
     *
     * Must be called inside a database transaction.
     */
    public function fulfill(Order $order): void
    {
        $attendees = $order->attendees()
            ->with('ticketCategory.event')
            ->orderBy('id')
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

            $key = implode('|', [
                $event->id,
                $categoryId ?? 'shared',
                $size,
            ]);

            $stockGroups[$key] ??= [
                'event_id' => $event->id,
                'ticket_category_id' => $categoryId,
                'size' => $size,
                'attendees' => [],
            ];

            $stockGroups[$key]['attendees'][] = $attendee;
        }

        $this->allocateStockGroups($stockGroups);
    }

    /**
     * One-time backfill for attendees from previously paid orders.
     *
     * Only attendees with a NULL fulfillment status are processed.
     * This prevents stock from being deducted twice.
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

                $key = implode('|', [
                    $event->id,
                    $categoryId ?? 'shared',
                    $size,
                ]);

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
        });
    }

    /**
     * Allocate stock to attendees in groups.
     *
     * Must run inside a database transaction.
     */
    private function allocateStockGroups(array $stockGroups): void
    {
        // Lock stock rows in a consistent order to reduce deadlocks.
        ksort($stockGroups);

        foreach ($stockGroups as $group) {
            $query = EventTshirtStock::where('event_id', $group['event_id'])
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
