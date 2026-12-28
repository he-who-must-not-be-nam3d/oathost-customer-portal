<?php

namespace Tests\Support;

use Closure;
use Oathost\WhmcsPaymentAdapter\Contracts\GatewayAdapter;
use Oathost\WhmcsPaymentAdapter\Contracts\StatusQueryAdapter;
use Oathost\WhmcsPaymentAdapter\DTO\CallbackRequest;
use Oathost\WhmcsPaymentAdapter\DTO\CallbackResponse;
use Oathost\WhmcsPaymentAdapter\DTO\CallbackValidation;
use Oathost\WhmcsPaymentAdapter\DTO\InitiationContext;
use Oathost\WhmcsPaymentAdapter\DTO\InitiationResult;
use Oathost\WhmcsPaymentAdapter\DTO\StatusQueryContext;
use Oathost\WhmcsPaymentAdapter\DTO\StatusResult;
use RuntimeException;

final class FakeGatewayAdapter implements GatewayAdapter, StatusQueryAdapter
{
    public static ?Closure $initiate = null;

    public static ?Closure $validateCallback = null;

    public static ?Closure $recordPayment = null;

    public static ?Closure $callbackResponse = null;

    public static ?Closure $queryStatus = null;

    public static function reset(): void
    {
        self::$initiate = null;
        self::$validateCallback = null;
        self::$recordPayment = null;
        self::$callbackResponse = null;
        self::$queryStatus = null;
    }

    public function initiate(InitiationContext $context, array $configuration): InitiationResult
    {
        return $this->resolve(self::$initiate, 'initiate')($context, $configuration);
    }

    public function validateCallback(CallbackRequest $request, array $configuration): CallbackValidation
    {
        return $this->resolve(self::$validateCallback, 'validateCallback')($request, $configuration);
    }

    public function recordPayment(CallbackValidation $payment, array $configuration): void
    {
        $this->resolve(self::$recordPayment, 'recordPayment')($payment, $configuration);
    }

    public function callbackResponse(CallbackValidation $payment): CallbackResponse
    {
        return $this->resolve(self::$callbackResponse, 'callbackResponse')($payment);
    }

    public function queryStatus(StatusQueryContext $context, array $configuration): StatusResult
    {
        return $this->resolve(self::$queryStatus, 'queryStatus')($context, $configuration);
    }

    private function resolve(?Closure $closure, string $method): Closure
    {
        if ($closure === null) {
            throw new RuntimeException('Fake gateway adapter method was not configured: '.$method);
        }

        return $closure;
    }
}
