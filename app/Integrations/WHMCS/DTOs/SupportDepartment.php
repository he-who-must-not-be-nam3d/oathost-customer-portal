<?php

namespace App\Integrations\WHMCS\DTOs;

final readonly class SupportDepartment
{
    public function __construct(
        public int $id,
        public string $name,
    ) {}
}
