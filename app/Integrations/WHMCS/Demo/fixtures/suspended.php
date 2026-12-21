<?php

$data = require __DIR__.'/active.php';

$data['products'] = array_map(
    static fn (array $product): array => $product['id'] === 2003
        ? [...$product, 'status' => 'Suspended', 'suspensionreason' => 'Overdue invoice']
        : $product,
    $data['products'],
);

return $data;
