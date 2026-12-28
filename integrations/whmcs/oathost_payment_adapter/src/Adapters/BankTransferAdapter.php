<?php

namespace Oathost\WhmcsPaymentAdapter\Adapters;

use Oathost\WhmcsPaymentAdapter\Contracts\GatewayAdapter;
use Oathost\WhmcsPaymentAdapter\DTO\CallbackRequest;
use Oathost\WhmcsPaymentAdapter\DTO\CallbackResponse;
use Oathost\WhmcsPaymentAdapter\DTO\CallbackValidation;
use Oathost\WhmcsPaymentAdapter\DTO\InitiationContext;
use Oathost\WhmcsPaymentAdapter\DTO\InitiationResult;
use Oathost\WhmcsPaymentAdapter\DTO\PaymentAction;
use Oathost\WhmcsPaymentAdapter\Enums\PaymentStatus;
use Oathost\WhmcsPaymentAdapter\Exception\PaymentException;

final class BankTransferAdapter implements GatewayAdapter
{
    private const GATEWAY = 'banktransfer';

    private const MAX_MESSAGE_BYTES = 500;

    private const POLL_AFTER_SECONDS = 60;

    public function initiate(InitiationContext $context, array $configuration): InitiationResult
    {
        if ($context->gateway !== self::GATEWAY) {
            throw PaymentException::unsupportedGateway();
        }

        $reference = self::GATEWAY.'-'.$context->invoiceId;

        return new InitiationResult(
            $reference,
            PaymentStatus::Pending,
            PaymentAction::awaitCustomer($this->message($context, $reference, $configuration), self::POLL_AFTER_SECONDS),
        );
    }

    public function validateCallback(CallbackRequest $request, array $configuration): CallbackValidation
    {
        throw PaymentException::callbackRejected();
    }

    public function recordPayment(CallbackValidation $payment, array $configuration): void
    {
        throw PaymentException::callbackRejected();
    }

    public function callbackResponse(CallbackValidation $payment): CallbackResponse
    {
        return CallbackResponse::text('Bank transfer callbacks are not supported.', 400);
    }

    /**
     * @param  array<string, mixed>  $configuration
     */
    private function message(InitiationContext $context, string $reference, array $configuration): string
    {
        $instructions = $this->instructions($configuration);

        if ($instructions === '') {
            return sprintf(
                'Pay by bank transfer for invoice #%d using payment reference %s. Your payment is confirmed after funds are received.',
                $context->invoiceId,
                $reference,
            );
        }

        $prefix = "Bank transfer instructions:\n";
        $suffix = "\n\nPayment reference: ".$reference.'. Your payment is confirmed after funds are received.';
        $available = self::MAX_MESSAGE_BYTES - strlen($prefix) - strlen($suffix);

        if ($available <= 0) {
            return sprintf(
                'Pay by bank transfer for invoice #%d using payment reference %s. Your payment is confirmed after funds are received.',
                $context->invoiceId,
                $reference,
            );
        }

        $instructions = function_exists('mb_strcut')
            ? mb_strcut($instructions, 0, $available, 'UTF-8')
            : substr($instructions, 0, $available);

        return $prefix.trim($instructions).$suffix;
    }

    /**
     * @param  array<string, mixed>  $configuration
     */
    private function instructions(array $configuration): string
    {
        $instructions = $configuration['instructions'] ?? null;

        if (! is_string($instructions)) {
            return '';
        }

        $instructions = str_replace(["\r\n", "\r"], "\n", $instructions);
        $instructions = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $instructions) ?? '';

        return trim($instructions);
    }
}
