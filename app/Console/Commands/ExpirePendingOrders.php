<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Services\OrderTshirtFulfillmentService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class ExpirePendingOrders extends Command
{
    protected $signature = 'orders:expire-pending {--dry-run : Preview expired pending orders without changing anything}';

    protected $description = 'Expire pending orders after their five-minute payment deadline and release T-shirt reservations';

    public function handle(OrderTshirtFulfillmentService $fulfillment): int
    {
        $now = now();

        $query = Order::query()
            ->where('payment_status', 'pending')
            ->whereNotNull('order_timeout_at')
            ->where('order_timeout_at', '<=', $now)
            ->orderBy('id');

        $count = (clone $query)->count();

        if ($this->option('dry-run')) {
            $this->info("Dry run: {$count} pending order(s) are eligible for expiry.");

            (clone $query)
                ->select(['id', 'order_number', 'order_timeout_at'])
                ->chunkById(100, function ($orders) {
                    foreach ($orders as $order) {
                        $this->line("#{$order->id} {$order->order_number} deadline: {$order->order_timeout_at}");
                    }
                });

            return self::SUCCESS;
        }

        $expired = 0;
        $skipped = 0;
        $errors = 0;

        $query->select('id')->chunkById(100, function ($orders) use (
            $fulfillment,
            &$expired,
            &$skipped,
            &$errors
        ) {
            foreach ($orders as $candidate) {
                try {
                    $result = $fulfillment->expirePendingOrder($candidate);

                    if ($result['expired'] ?? false) {
                        $expired++;

                        $this->info(
                            "Expired order #{$candidate->id}; released {$result['released']} T-shirt reservation(s)."
                        );
                    } else {
                        $skipped++;
                    }
                } catch (Throwable $e) {
                    $errors++;

                    Log::error('Pending order expiry failed', [
                        'order_id' => $candidate->id,
                        'error' => $e->getMessage(),
                    ]);

                    $this->error("Failed to expire order #{$candidate->id}: {$e->getMessage()}");
                }
            }
        });

        $this->info("Finished. Expired: {$expired}; skipped: {$skipped}; errors: {$errors}.");

        return $errors > 0 ? self::FAILURE : self::SUCCESS;
    }
}
