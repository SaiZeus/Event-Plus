<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Order;
use App\Models\Attendee;
use App\Models\TicketCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminController extends Controller
{
    public function dashboard(Request $request)
    {
        // Reusable payment status filter
        $paidFilter = function ($query) {
            $query->whereRaw("LOWER(payment_status) IN ('paid', 'approved', 'completed')");
        };

        // Event selector: one event at a time, live events first
        $events = Event::orderByRaw("CASE LOWER(status) WHEN 'live' THEN 0 WHEN 'upcoming' THEN 1 ELSE 2 END")
            ->orderByDesc('event_date')
            ->get();

        $selectedEvent = $events->firstWhere('id', (int) $request->query('event')) ?? $events->first();
        $eventId = $selectedEvent->id ?? 0;

        $inEvent = function ($query) use ($eventId) {
            $query->where('event_id', $eventId);
        };

        // Orders of this event. Orders without event_id are matched by their attendees.
        $eventOrders = function ($query) use ($eventId, $inEvent) {
            $query->where('event_id', $eventId)
                ->orWhere(function ($q) use ($inEvent) {
                    $q->whereNull('event_id')
                        ->whereHas('attendees.ticketCategory', $inEvent);
                });
        };

        // 1. Revenue
        $totalRevenue = Order::where($paidFilter)
            ->where('order_number', '!=', 'ORD-XA9ZET4Q')
            ->where($eventOrders)
            ->sum('total_amount');

        // 2. Tickets Sold
        $totalTicketsSold = Attendee::whereHas('order', $paidFilter)
            ->whereHas('ticketCategory', $inEvent)
            ->count();

        // 4. Runner Leaderboard with Purchased Events Details & Pagination
        $loyaltyRunners = Attendee::select(
                'email',
                DB::raw('MAX(full_name) as full_name'),
                DB::raw('MAX(phone) as phone'),
                DB::raw('count(*) as ticket_count')
            )
            ->whereHas('order', $paidFilter)
            ->whereHas('ticketCategory', $inEvent)
            ->groupBy('email')
            ->orderBy('ticket_count', 'desc')
            ->paginate(15)
            ->withQueryString();

        // Attach purchased event list to each runner for modal display
        foreach ($loyaltyRunners as $runner) {
            $runner->purchased_events = Attendee::where('email', $runner->email)
                ->whereHas('order', $paidFilter)
                ->whereHas('ticketCategory', $inEvent)
                ->with(['ticketCategory.event', 'order'])
                ->get()
                ->groupBy(function ($att) {
                    return $att->ticketCategory->event->id ?? 0;
                })
                ->map(function ($attendeesGroup) {
                    $first = $attendeesGroup->first();
                    $event = $first->ticketCategory->event ?? null;
                    return [
                        'event_id' => $event->id ?? null,
                        'event_title' => $event->title ?? 'N/A',
                        'event_date' => $event->event_date ?? null,
                        'event_status' => $event->status ?? 'N/A',
                        'ticket_count' => $attendeesGroup->count(),
                        'categories' => $attendeesGroup->pluck('ticketCategory.name')->unique()->implode(', '),
                        'total_spent' => $attendeesGroup->sum(function ($att) {
                            return $att->ticketCategory->local_price ?? 0;
                        })
                    ];
                })
                ->values();
        }

        // 5. Recent Orders
        $recentOrders = Order::with(['attendees', 'event'])
            ->where($eventOrders)
            ->latest()
            ->take(5)
            ->get();

        // 6. Ticket Category Breakdown
        $categoryTicketBreakdown = TicketCategory::where('event_id', $eventId)
            ->get()
            ->map(function ($cat) use ($paidFilter) {
                $cat->paid_tickets_count = Attendee::where('ticket_category_id', $cat->id)
                    ->whereHas('order', $paidFilter)
                    ->count();
                return $cat;
            });

        return view('admin.dashboard', compact(
            'events',
            'selectedEvent',
            'totalRevenue',
            'totalTicketsSold',
            'loyaltyRunners',
            'recentOrders',
            'categoryTicketBreakdown'
        ));
    }
}