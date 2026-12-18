<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class CbBankMmqrService
{
    /**
     * Check the status of an existing Dynamic QR transaction.
     *
     * This method does not create a new QR or change an order.
     */
    public function checkTransactionStatus(string $qrReferenceNo): array
    {
        $env = config('mmqr.environment', 'uat');
        $config = config("mmqr.{$env}");

        if (
            !is_array($config)
            || empty($config['base_url'])
            || empty($config['user_id'])
            || empty($config['password'])
            || empty($config['source_id'])
        ) {
            return [
                'success' => false,
                'error' => 'CB Bank configuration is incomplete.',
            ];
        }

        if (trim($qrReferenceNo) === '') {
            return [
                'success' => false,
                'error' => 'QR reference number is missing.',
            ];
        }

        try {
            // Obtain a fresh authentication token.
            $tokenResponse = Http::acceptJson()
                ->timeout(20)
                ->post(
                    rtrim($config['base_url'], '/') . '/auth/token',
                    [
                        'userId' => $config['user_id'],
                        'password' => $config['password'],
                    ]
                );

            $token = $tokenResponse->json('token');

            if (!$tokenResponse->successful() || empty($token)) {
                Log::warning('CB Bank status check authentication failed', [
                    'http_status' => $tokenResponse->status(),
                ]);

                return [
                    'success' => false,
                    'error' => 'Could not authenticate with CB Bank.',
                ];
            }

            // Query the existing QR transaction.
            $url = rtrim($config['base_url'], '/')
                . '/dynamicqr/'
                . rawurlencode($qrReferenceNo)
                . '/status';

            $statusResponse = Http::acceptJson()
                ->timeout(20)
                ->patch($url, [
                    'token' => $token,
                    'sourceId' => $config['source_id'],
                ]);

            $data = $statusResponse->json();

            if (!$statusResponse->successful() || !is_array($data)) {
                Log::warning('CB Bank transaction status request failed', [
                    'http_status' => $statusResponse->status(),
                    'qr_reference_no' => $qrReferenceNo,
                ]);

                return [
                    'success' => false,
                    'error' => 'CB Bank status service returned an invalid response.',
                ];
            }

            return [
                'success' => true,
                'http_status' => $statusResponse->status(),
                'return_code' => $data['returnCode'] ?? null,
                'message' => $data['message'] ?? null,
                'data' => $data,
            ];

        } catch (\Throwable $e) {
            Log::error('CB Bank transaction status check exception', [
                'qr_reference_no' => $qrReferenceNo,
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'error' => 'Could not verify the transaction with CB Bank.',
            ];
        }
    }
}
