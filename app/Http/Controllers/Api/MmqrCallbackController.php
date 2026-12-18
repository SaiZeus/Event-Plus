<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\TicketCategory;
use App\Jobs\SendTicketEmailJob;
use App\Services\OrderTshirtFulfillmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Throwable;

class MmqrCallbackController extends Controller
{
    /**
     * CB Bank MMQR Callback Handler.
     */
    public function handleCallback(Request $request)
    {
        $referenceNo = $request->input('referenceNo');
        $transStatusCode = $request->input('transStatusCode');
        $qrReferenceNo = $request->input('qrReferenceNo');

        if (!$referenceNo) {
            return response()->json([
                'qrReferenceNo' => $qrReferenceNo,
                'returnCode' => '0014',
                'message' => 'Missing reference number.',
            ], 400);
        }

        try {
            return DB::transaction(function () use (
                $request,
                $referenceNo,
                $transStatusCode,
                $qrReferenceNo
            ) {
                $order = Order::where('order_number', $referenceNo)
                    ->lockForUpdate()
                    ->first();

                if (!$order) {
                    return response()->json([
                        'qrReferenceNo' => $qrReferenceNo,
                        'returnCode' => '0006',
                        'message' => 'Invalid reference number.',
                    ], 404);
                }

                $currentStatus = strtolower(
                    (string) $order->payment_status
                );

                // Idempotency: already-paid orders must never be processed again.
                if (in_array(
                    $currentStatus,
                    ['paid', 'approved', 'completed'],
                    true
                )) {
                    return response()->json([
                        'qrReferenceNo' => $qrReferenceNo,
                        'returnCode' => '0000',
                        'message' => 'The transaction is succeeded',
                    ]);
                }

                // Only process a successful bank transaction here.
                // Other callback statuses do not release stock.
                if ($transStatusCode !== 'SUCCESS') {
                    Log::warning('MMQR non-success callback received', [
                        'order_number' => $referenceNo,
                        'status' => $transStatusCode,
                        'qr_reference_no' => $qrReferenceNo,
                    ]);

                    return response()->json([
                        'qrReferenceNo' => $qrReferenceNo,
                        'returnCode' => '0007',
                        'message' => 'Transaction is not successful. Order remains under verification.',
                    ]);
                }

                // Verify the bank QR reference against the QR generated for this order.
                if (
                    empty($order->qr_reference_no) ||
                    empty($qrReferenceNo) ||
                    !hash_equals(
                        (string) $order->qr_reference_no,
                        (string) $qrReferenceNo
                    )
                ) {
                    Log::warning('MMQR QR reference mismatch', [
                        'order_number' => $referenceNo,
                        'received_qr_reference' => $qrReferenceNo,
                    ]);

                    return response()->json([
                        'qrReferenceNo' => $qrReferenceNo,
                        'returnCode' => '0007',
                        'message' => 'QR reference mismatch. Transaction requires verification.',
                    ]);
                }

                // Verify currency and amount before changing order status.
                $currency = (string) $request->input('transCurrency');
                $amount = $request->input('transAmount');

                if (
                    $currency !== '104' ||
                    !is_numeric($amount) ||
                    bccomp(
                        (string) $amount,
                        (string) $order->total_amount,
                        2
                    ) !== 0
                ) {
                    Log::warning('MMQR payment amount or currency mismatch', [
                        'order_number' => $referenceNo,
                        'received_currency' => $currency,
                        'received_amount' => $amount,
                        'expected_amount' => $order->total_amount,
                    ]);

                    return response()->json([
                        'qrReferenceNo' => $qrReferenceNo,
                        'returnCode' => '0007',
                        'message' => 'Payment amount or currency mismatch. Transaction requires verification.',
                    ]);
                }

                /*
                 * IMPORTANT:
                 * If the five-minute timeout already failed this order,
                 * a late successful bank payment must NOT issue tickets
                 * or confirm T-shirt reservations.
                 *
                 * Flag it for manual refund/reconciliation instead.
                 */
                if (in_array(
                    $currentStatus,
                    ['failed', 'expired', 'refund_required'],
                    true
                )) {
                    if ($currentStatus !== 'refund_required') {
                        $order->payment_status = 'refund_required';

                        if ($request->filled('transactionId')) {
                            $order->bank_transaction_id =
                                $request->input('transactionId');
                        }

                        $order->save();

                        Log::critical(
                            'MMQR successful payment received after order expiry. Manual refund required.',
                            [
                                'order_number' => $referenceNo,
                                'qr_reference_no' => $qrReferenceNo,
                                'transaction_id' => $order->bank_transaction_id,
                                'amount' => $amount,
                                'currency' => $currency,
                            ]
                        );
                    } else {
                        Log::warning(
                            'Repeated MMQR success callback for refund-required order.',
                            [
                                'order_number' => $referenceNo,
                                'qr_reference_no' => $qrReferenceNo,
                                'transaction_id' => $request->input('transactionId'),
                            ]
                        );
                    }

                    return response()->json([
                        'qrReferenceNo' => $qrReferenceNo,
                        'returnCode' => '0007',
                        'message' => 'Payment received after order expiry. Manual reconciliation is required.',
                    ]);
                }

                // Never process an unexpected non-pending status.
                if ($currentStatus !== 'pending') {
                    Log::critical(
                        'MMQR successful callback received for unexpected order status.',
                        [
                            'order_number' => $referenceNo,
                            'payment_status' => $currentStatus,
                            'qr_reference_no' => $qrReferenceNo,
                        ]
                    );

                    return response()->json([
                        'qrReferenceNo' => $qrReferenceNo,
                        'returnCode' => '0007',
                        'message' => 'Order status requires manual verification.',
                    ]);
                }

                // Load attendees after locking the order.
                $order->load('attendees');

                // Lock ticket categories in a consistent order and check
                // aggregate quantities, not one attendee at a time.
                $categoryQuantities = $order->attendees
                    ->whereNotNull('ticket_category_id')
                    ->groupBy('ticket_category_id')
                    ->map(fn ($attendees) => $attendees->count());

                $categories = TicketCategory::whereIn(
                    'id',
                    $categoryQuantities->keys()
                )
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                foreach ($categoryQuantities as $categoryId => $quantity) {
                    $category = $categories->get($categoryId);

                    if (!$category) {
                        Log::warning('MMQR ticket category missing', [
                            'order_number' => $referenceNo,
                            'category_id' => $categoryId,
                        ]);

                        return response()->json([
                            'qrReferenceNo' => $qrReferenceNo,
                            'returnCode' => '0007',
                            'message' => 'Ticket category requires manual verification.',
                        ]);
                    }

                    if (
                        $category->capacity !== null &&
                        ($category->tickets_sold + $quantity) > $category->capacity
                    ) {
                        Log::critical('MMQR ticket capacity exceeded', [
                            'order_number' => $referenceNo,
                            'category_id' => $categoryId,
                        ]);

                        return response()->json([
                            'qrReferenceNo' => $qrReferenceNo,
                            'returnCode' => '0007',
                            'message' => 'Ticket capacity exceeded. Transaction requires manual reconciliation.',
                        ]);
                    }
                }

                // Confirm the T-shirt reservations made during checkout.
                // This must succeed before the order can become paid.
                app(OrderTshirtFulfillmentService::class)
                    ->confirmReservations($order);

                // Mark paid only after reservation confirmation succeeds.
                $order->payment_status = 'paid';
                $order->payment_method = 'MMQR';
                $order->paid_at = now();

                if ($request->filled('transactionId')) {
                    $order->bank_transaction_id =
                        $request->input('transactionId');
                }

                $order->save();

                // Queue emails only after the database transaction commits.
                foreach ($order->attendees as $attendee) {
                    SendTicketEmailJob::dispatch($attendee)->afterCommit();
                }

                Log::info('MMQR payment successfully processed', [
                    'order_number' => $referenceNo,
                    'qr_reference_no' => $qrReferenceNo,
                    'transaction_id' => $order->bank_transaction_id,
                ]);

                return response()->json([
                    'qrReferenceNo' => $qrReferenceNo,
                    'returnCode' => '0000',
                    'message' => 'The transaction is succeeded',
                ]);
            });
        } catch (Throwable $e) {
            Log::error('MMQR callback processing failed', [
                'order_number' => $referenceNo,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'qrReferenceNo' => $qrReferenceNo,
                'returnCode' => '9999',
                'message' => 'Internal server error processing callback.',
            ], 500);
        }
    }
}
