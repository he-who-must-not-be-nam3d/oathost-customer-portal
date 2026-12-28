<?php

namespace App\Integrations\WHMCS\Payments;

use App\Integrations\WHMCS\Payments\DTOs\PaymentInitiationRequest;
use App\Integrations\WHMCS\Payments\DTOs\PaymentInitiationResult;
use App\Integrations\WHMCS\Payments\DTOs\PaymentStatusRequest;
use App\Integrations\WHMCS\Payments\DTOs\PaymentStatusResult;

interface PaymentAdapterContract
{
    public function initiate(PaymentInitiationRequest $request): PaymentInitiationResult;

    public function status(PaymentStatusRequest $request): PaymentStatusResult;
}
