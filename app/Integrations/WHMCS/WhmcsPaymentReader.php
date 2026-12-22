<?php

namespace App\Integrations\WHMCS;

use App\Integrations\WHMCS\DTOs\Payment;
use App\Integrations\WHMCS\DTOs\PaymentMethod;

class WhmcsPaymentReader
{
    public function __construct(
        private WhmcsApiContract $api,
        private WhmcsResponseMapper $mapper,
    ) {}

    /**
     * @return array<int, PaymentMethod>
     */
    public function methods(): array
    {
        return $this->mapper->paymentMethods($this->api->callOrFail('GetPaymentMethods'));
    }

    /**
     * @return array<int, Payment>
     */
    public function transactions(int $clientId, int $limit = 20): array
    {
        if ($clientId <= 0) {
            throw WhmcsApiException::invalidResponse('GetTransactions', 'customer ID');
        }

        $data = $this->api->callOrFail('GetTransactions', [
            'clientid' => $clientId,
        ]);
        $this->assertTransactionOwners($data, $clientId);

        $transactions = array_values(array_filter(
            $this->mapper->payments($data),
            static fn (Payment $payment): bool => (float) $payment->amount > 0 || (float) $payment->amountOut > 0,
        ));

        usort(
            $transactions,
            static fn (Payment $left, Payment $right): int => ($right->date?->getTimestamp() ?? 0) <=> ($left->date?->getTimestamp() ?? 0),
        );

        return array_slice($transactions, 0, max(1, min($limit, 100)));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertTransactionOwners(array $data, int $clientId): void
    {
        $transactions = $data['transactions'] ?? null;

        if (! is_array($transactions)) {
            return;
        }

        if (array_key_exists('transaction', $transactions)) {
            $transactions = $transactions['transaction'];
        } elseif (isset($transactions['id'])) {
            $transactions = [$transactions];
        }

        if (! is_array($transactions)) {
            return;
        }

        foreach ($transactions as $transaction) {
            if (is_array($transaction) && is_numeric($transaction['userid'] ?? null) && (int) $transaction['userid'] !== $clientId) {
                throw WhmcsApiException::invalidResponse('GetTransactions', 'customer ownership');
            }
        }
    }
}
