<?php

namespace Oathost\WhmcsPaymentAdapter\Adapters;

use RuntimeException;
use Throwable;
use WHMCS\Database\Capsule;

final class MpesaAttemptStore
{
    public const TABLE = 'mod_oathost_mpesa_attempts';

    /** @var array<int, string> */
    public const ACTIVE_STATUSES = ['initiating', 'pending', 'uncertain', 'processing'];

    /** @var array<int, string> */
    private const CLAIMABLE_STATUSES = ['initiating', 'pending', 'uncertain'];

    private bool $ensured = false;

    public function ensureTable(): void
    {
        if (! class_exists(Capsule::class)) {
            throw new RuntimeException('WHMCS database access is unavailable.');
        }

        if ($this->ensured) {
            return;
        }

        if (! Capsule::schema()->hasTable(self::TABLE)) {
            try {
                Capsule::schema()->create(self::TABLE, static function ($table): void {
                    $table->increments('id');
                    $table->string('attempt_reference', 64)->nullable()->unique();
                    $table->unsignedInteger('invoice_id');
                    $table->unsignedInteger('active_invoice_id')->nullable()->unique();
                    $table->unsignedInteger('client_id');
                    $table->string('checkout_request_id', 100)->nullable()->unique();
                    $table->string('merchant_request_id', 100)->nullable();
                    $table->string('account_type', 12);
                    $table->string('phone', 20);
                    $table->decimal('amount', 12, 2);
                    $table->string('status', 20)->default('pending');
                    $table->string('mpesa_receipt', 40)->nullable()->unique();
                    $table->text('result_description')->nullable();
                    $table->timestamps();

                    $table->index(['invoice_id', 'status']);
                });
            } catch (Throwable $exception) {
                if (! Capsule::schema()->hasTable(self::TABLE)) {
                    throw $exception;
                }
            }
        }

        $this->ensured = true;
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $this->ensureTable();

        return $this->row(Capsule::table(self::TABLE)->where('id', $id)->first());
    }

    /**
     * @return array{created: bool, attempt: array<string, mixed>|null}
     */
    public function createIfNoActive(int $invoiceId, int $clientId, string $reference, string $accountType, string $phone, string $amount): array
    {
        $this->ensureTable();

        return Capsule::transaction(function () use ($invoiceId, $clientId, $reference, $accountType, $phone, $amount): array {
            $active = Capsule::table(self::TABLE)
                ->where('invoice_id', $invoiceId)
                ->whereIn('status', self::ACTIVE_STATUSES)
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if ($active !== null) {
                return ['created' => false, 'attempt' => $this->row($active)];
            }

            $now = date('Y-m-d H:i:s');
            $id = Capsule::table(self::TABLE)->insertGetId([
                'attempt_reference' => $reference,
                'invoice_id' => $invoiceId,
                'active_invoice_id' => $invoiceId,
                'client_id' => $clientId,
                'checkout_request_id' => null,
                'merchant_request_id' => null,
                'account_type' => $accountType,
                'phone' => $phone,
                'amount' => $amount,
                'status' => 'initiating',
                'mpesa_receipt' => null,
                'result_description' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return [
                'created' => true,
                'attempt' => $this->row(Capsule::table(self::TABLE)->where('id', $id)->first()),
            ];
        });
    }

    /** @return array<string, mixed>|null */
    public function findActive(int $invoiceId): ?array
    {
        $this->ensureTable();

        return $this->row(
            Capsule::table(self::TABLE)
                ->where('invoice_id', $invoiceId)
                ->whereIn('status', self::ACTIVE_STATUSES)
                ->orderByDesc('id')
                ->first(),
        );
    }

    public function updateIdentifiers(int $id, string $checkoutRequestId, ?string $merchantRequestId, string $status = 'pending'): void
    {
        $this->ensureTable();

        if (! in_array($status, self::ACTIVE_STATUSES, true)) {
            throw new RuntimeException('The attempt status is invalid.');
        }

        Capsule::table(self::TABLE)->where('id', $id)->update([
            'checkout_request_id' => $checkoutRequestId,
            'merchant_request_id' => $merchantRequestId,
            'status' => $status,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * @param  array<int, string>  $from
     */
    public function mark(int $id, string $status, ?string $description, ?string $receipt, array $from): bool
    {
        $this->ensureTable();

        $values = [
            'status' => $status,
            'result_description' => $description === null ? null : substr($description, 0, 600),
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        if (! in_array($status, self::ACTIVE_STATUSES, true)) {
            $values['active_invoice_id'] = null;
        }

        if ($receipt !== null) {
            $values['mpesa_receipt'] = $receipt;
        }

        $query = Capsule::table(self::TABLE)->where('id', $id);

        if ($from !== []) {
            $query->whereIn('status', $from);
        }

        return $query->update($values) > 0;
    }

    public function markFailed(int $id, string $description): bool
    {
        return $this->mark($id, 'failed', $description, null, self::CLAIMABLE_STATUSES);
    }

    public function markUncertain(int $id, string $description): bool
    {
        return $this->mark($id, 'uncertain', $description, null, self::CLAIMABLE_STATUSES);
    }

    public function markReview(int $id, string $description): bool
    {
        return $this->mark($id, 'review', $description, null, [...self::CLAIMABLE_STATUSES, 'processing']);
    }

    public function claimForProcessing(int $id): bool
    {
        return $this->mark($id, 'processing', null, null, self::CLAIMABLE_STATUSES);
    }

    public function markPaid(int $id, string $receipt, ?string $description = null): bool
    {
        return $this->mark($id, 'paid', $description, $receipt, [...self::CLAIMABLE_STATUSES, 'processing']);
    }

    /** @return array<string, mixed>|null */
    public function findByReference(string $reference): ?array
    {
        $this->ensureTable();

        return $this->row(Capsule::table(self::TABLE)->where('attempt_reference', $reference)->first());
    }

    /** @return array<string, mixed>|null */
    public function findByCheckoutRequestId(string $checkoutRequestId): ?array
    {
        $this->ensureTable();

        return $this->row(Capsule::table(self::TABLE)->where('checkout_request_id', $checkoutRequestId)->first());
    }

    /** @return array<string, mixed>|null */
    public function findByCheckoutRequestIdWithRetry(string $checkoutRequestId, int $attempts = 7, int $sleepMicroseconds = 300000): ?array
    {
        $this->ensureTable();

        for ($i = 0; $i < $attempts; $i++) {
            $attempt = $this->findByCheckoutRequestId($checkoutRequestId);

            if ($attempt !== null) {
                return $attempt;
            }

            if ($i < $attempts - 1) {
                usleep(max(0, $sleepMicroseconds));
            }
        }

        return null;
    }

    /** @return array<string, mixed>|null */
    public function findByReceipt(string $receipt): ?array
    {
        $this->ensureTable();

        return $this->row(Capsule::table(self::TABLE)->where('mpesa_receipt', $receipt)->first());
    }

    /** @return array<string, mixed>|null */
    private function row(mixed $row): ?array
    {
        if (is_object($row)) {
            return (array) $row;
        }

        return is_array($row) ? $row : null;
    }
}
