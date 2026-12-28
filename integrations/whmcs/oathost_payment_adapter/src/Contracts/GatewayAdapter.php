<?php

namespace Oathost\WhmcsPaymentAdapter\Contracts;

use Oathost\WhmcsPaymentAdapter\DTO\CallbackRequest;
use Oathost\WhmcsPaymentAdapter\DTO\CallbackResponse;
use Oathost\WhmcsPaymentAdapter\DTO\CallbackValidation;
use Oathost\WhmcsPaymentAdapter\DTO\InitiationContext;
use Oathost\WhmcsPaymentAdapter\DTO\InitiationResult;

interface GatewayAdapter
{
    /**
     * @param  array<string, mixed>  $configuration
     */
    public function initiate(InitiationContext $context, array $configuration): InitiationResult;

    /**
     * Validate the provider callback before anything is written to WHMCS.
     *
     * @param  array<string, mixed>  $configuration
     */
    public function validateCallback(CallbackRequest $request, array $configuration): CallbackValidation;

    /**
     * Record a validated payment in WHMCS. Must be idempotent by transaction ID.
     *
     * @param  array<string, mixed>  $configuration
     */
    public function recordPayment(CallbackValidation $payment, array $configuration): void;

    public function callbackResponse(CallbackValidation $payment): CallbackResponse;
}
