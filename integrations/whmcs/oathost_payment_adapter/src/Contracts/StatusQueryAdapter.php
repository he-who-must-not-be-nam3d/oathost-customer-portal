<?php

namespace Oathost\WhmcsPaymentAdapter\Contracts;

use Oathost\WhmcsPaymentAdapter\DTO\StatusQueryContext;
use Oathost\WhmcsPaymentAdapter\DTO\StatusResult;

interface StatusQueryAdapter
{
    /**
     * Optionally query the provider for a pending payment's current status.
     *
     * @param  array<string, mixed>  $configuration
     */
    public function queryStatus(StatusQueryContext $context, array $configuration): StatusResult;
}
