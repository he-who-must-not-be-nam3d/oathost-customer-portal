<?php

namespace Tests\Unit;

use App\Support\WhmcsPhoneNumber;
use Tests\TestCase;

class WhmcsPhoneNumberTest extends TestCase
{
    public function test_international_number_is_normalized_to_whmcs_dot_format(): void
    {
        $this->assertSame('+254.793578710', WhmcsPhoneNumber::forWhmcs('+254793578710', 'KE'));
        $this->assertSame('+1.5550100', WhmcsPhoneNumber::forWhmcs('+1 555 0100', 'US'));
        $this->assertSame('+44.7911123456', WhmcsPhoneNumber::forWhmcs('+44 7911 123456', 'GB'));
    }

    public function test_already_formatted_number_is_preserved(): void
    {
        $this->assertSame('+254.793578710', WhmcsPhoneNumber::forWhmcs('+254.793578710', 'KE'));
    }

    public function test_local_number_uses_the_selected_country_calling_code(): void
    {
        $this->assertSame('+254.793578710', WhmcsPhoneNumber::forWhmcs('0793578710', 'KE'));
        $this->assertSame('+254.793578710', WhmcsPhoneNumber::forWhmcs('00 254 793578710', 'KE'));
    }

    public function test_unrecognised_number_is_returned_unchanged(): void
    {
        $this->assertSame('not-a-phone', WhmcsPhoneNumber::forWhmcs('not-a-phone', 'KE'));
        $this->assertSame('', WhmcsPhoneNumber::forWhmcs('', 'KE'));
    }
}
