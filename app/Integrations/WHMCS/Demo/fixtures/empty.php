<?php

$data = require __DIR__.'/active.php';

$data['products'] = [];
$data['domains'] = [];
$data['invoices'] = [];
$data['invoice_details'] = [];
$data['transactions'] = [];
$data['tickets'] = [];
$data['ticket_details'] = [];
$data['announcements'] = [];

return $data;
