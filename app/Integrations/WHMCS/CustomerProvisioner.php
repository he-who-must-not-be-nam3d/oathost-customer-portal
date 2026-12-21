<?php

namespace App\Integrations\WHMCS;

use App\Models\User;

interface CustomerProvisioner
{
    public function provision(User $user): int;
}
