<?php

namespace App\Integrations\WHMCS\Payments\Enums;

enum PaymentActionType: string
{
    case Redirect = 'redirect';
    case AwaitCustomer = 'await_customer';
    case None = 'none';
}
