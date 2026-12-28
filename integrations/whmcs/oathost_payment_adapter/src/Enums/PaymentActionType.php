<?php

namespace Oathost\WhmcsPaymentAdapter\Enums;

enum PaymentActionType: string
{
    case Redirect = 'redirect';
    case AwaitCustomer = 'await_customer';
    case None = 'none';
}
