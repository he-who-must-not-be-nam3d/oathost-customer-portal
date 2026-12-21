<?php

namespace App\Integrations\WHMCS;

use App\Models\User;
use App\Support\WhmcsPhoneNumber;
use Illuminate\Support\Str;

class WhmcsCustomerProvisioner implements CustomerProvisioner
{
    public function __construct(public WhmcsApiContract $api)
    {
        //
    }

    public function provision(User $user): int
    {
        $existingId = $this->api->findClientIdByEmail($user->email);

        if ($existingId !== null) {
            return $existingId;
        }

        try {
            return $this->api->addClient([
                'firstname' => $user->firstname,
                'lastname' => $user->lastname,
                'email' => $user->email,
                'companyname' => $user->companyname,
                'address1' => $user->address1,
                'address2' => $user->address2,
                'city' => $user->city,
                'state' => $user->state,
                'postcode' => $user->postcode,
                'country' => $user->country,
                'phonenumber' => WhmcsPhoneNumber::forWhmcs($user->phonenumber, $user->country),
                'password2' => Str::password(32, symbols: false),
                'noemail' => true,
            ]);
        } catch (WhmcsApiException $exception) {
            // A retry can occur after WHMCS created the client but the response was lost.
            $existingId = $this->api->findClientIdByEmail($user->email);

            if ($existingId !== null) {
                return $existingId;
            }

            throw $exception;
        }
    }
}
