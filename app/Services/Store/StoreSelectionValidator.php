<?php

namespace App\Services\Store;

use App\Integrations\WHMCS\DTOs\StoreProduct;
use App\Integrations\WHMCS\DTOs\TldPricing;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StoreSelectionValidator
{
    /**
     * @param  array<string, mixed>  $input
     * @param  array<int, TldPricing>  $tlds
     * @return array<string, mixed>
     */
    public function validate(array $input, StoreProduct $product, string $currencyCode, array $tlds): array
    {
        $prices = $product->purchasePricesFor($currencyCode);
        $cycles = array_keys($prices);

        if ($product->isSharedHosting()) {
            $input['billing_cycle'] = 'annually';
        }

        $domainName = null;
        $domainType = null;
        $tld = null;
        $regperiod = null;
        $configOptions = [];
        $customFields = [];

        $validator = Validator::make($input, [
            'billing_cycle' => ['required', 'string', Rule::in($cycles)],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:10'],
            'domain_option' => ['required', 'string', Rule::in(['register', 'transfer', 'owndomain'])],
            'domain_name' => ['nullable', 'string', 'max:253'],
            'epp_code' => ['nullable', 'string', 'max:255'],
            'config_options' => ['nullable', 'array'],
            'custom_fields' => ['nullable', 'array'],
        ]);

        $validator->after(function ($validator) use (
            $input,
            $product,
            $tlds,
            &$domainName,
            &$domainType,
            &$tld,
            &$regperiod,
            &$configOptions,
            &$customFields,
        ): void {
            $domainOption = (string) ($input['domain_option'] ?? 'none');

            if (in_array($domainOption, ['register', 'transfer', 'owndomain'], true)) {
                $candidate = strtolower(trim((string) ($input['domain_name'] ?? '')));

                if ($candidate === '') {
                    $validator->errors()->add('domain_name', 'Enter a domain name.');
                } elseif (! preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/', $candidate)) {
                    $validator->errors()->add('domain_name', 'Enter a valid domain name such as example.com.');
                } else {
                    $domainName = $candidate;

                    if ($domainOption === 'owndomain') {
                        $domainType = 'owndomain';
                    } else {
                        $matchingTld = $this->matchingTld($candidate, $tlds);

                        if ($matchingTld === null) {
                            $validator->errors()->add('domain_name', 'Choose a domain extension that is available.');
                        } elseif ($domainOption === 'register' && ! $matchingTld->canRegister()) {
                            $validator->errors()->add('domain_name', 'This extension is not available for registration.');
                        } elseif ($domainOption === 'transfer' && ! $matchingTld->canTransfer()) {
                            $validator->errors()->add('domain_name', 'This extension is not available for transfer.');
                        } else {
                            $prices = $domainOption === 'register' ? $matchingTld->registration : $matchingTld->transfer;

                            if (! array_key_exists(1, $prices)) {
                                $validator->errors()->add('domain_name', 'This extension does not have a one-year registration or transfer price.');
                            } else {
                                $tld = $matchingTld->tld;
                                $domainType = $domainOption;
                                $regperiod = 1;
                            }
                        }
                    }
                }
            }

            if ($domainOption === 'transfer') {
                $eppCode = trim((string) ($input['epp_code'] ?? ''));

                if ($eppCode === '') {
                    $validator->errors()->add('epp_code', 'Enter the transfer authorization code.');
                }
            }

            $rawOptions = $input['config_options'] ?? [];
            $rawOptions = is_array($rawOptions) ? $rawOptions : [];

            foreach ($product->configOptions as $option) {
                $optionId = (int) $option['id'];
                $rawValue = $rawOptions[$optionId] ?? null;
                $value = is_scalar($rawValue) ? trim((string) $rawValue) : '';

                if ($value === '') {
                    if ($option['required']) {
                        $validator->errors()->add('config_options.'.$optionId, 'This option is required.');
                    }

                    continue;
                }

                if ($option['choices'] !== []) {
                    $allowed = array_map(static fn (array $choice): string => (string) $choice['id'], $option['choices']);

                    if (! in_array($value, $allowed, true)) {
                        $validator->errors()->add('config_options.'.$optionId, 'Choose a valid option.');

                        continue;
                    }
                } elseif (strlen($value) > 500) {
                    $validator->errors()->add('config_options.'.$optionId, 'The value may not be greater than 500 characters.');

                    continue;
                }

                $configOptions[$optionId] = $value;
            }

            $rawCustom = $input['custom_fields'] ?? [];
            $rawCustom = is_array($rawCustom) ? $rawCustom : [];

            foreach ($product->customFields as $field) {
                $fieldId = (int) $field['id'];
                $rawValue = $rawCustom[$fieldId] ?? null;
                $value = is_scalar($rawValue) ? trim((string) $rawValue) : '';

                if ($value === '') {
                    if ($field['required']) {
                        $validator->errors()->add('custom_fields.'.$fieldId, 'This field is required.');
                    }

                    continue;
                }

                if (strlen($value) > 5000) {
                    $validator->errors()->add('custom_fields.'.$fieldId, 'The value may not be greater than 5000 characters.');

                    continue;
                }

                $customFields[$fieldId] = $value;
            }
        });

        try {
            $validated = $validator->validate();
        } catch (ValidationException $exception) {
            throw $exception;
        }

        $domainOption = $validated['domain_option'];
        $eppCode = $domainOption === 'transfer' ? trim((string) ($validated['epp_code'] ?? '')) : null;

        return [
            'billing_cycle' => $validated['billing_cycle'],
            'quantity' => (int) ($validated['quantity'] ?? 1),
            'domain_option' => $domainOption,
            'domain_name' => $domainName,
            'domain_type' => $domainType,
            'tld' => $tld,
            'regperiod' => $regperiod,
            'epp_code' => $eppCode,
            'config_options' => $configOptions,
            'custom_fields' => $customFields,
        ];
    }

    /**
     * @param  array<int, TldPricing>  $tlds
     */
    public function matchingTld(string $domainName, array $tlds): ?TldPricing
    {
        $domainName = strtolower($domainName);

        return collect($tlds)
            ->filter(static fn (TldPricing $tld): bool => str_ends_with($domainName, strtolower($tld->tld))
                && strlen($domainName) > strlen($tld->tld))
            ->sortByDesc(static fn (TldPricing $tld): int => strlen($tld->tld))
            ->first();
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<int, string>
     *
     * @throws ValidationException
     */
    public function validateNameservers(array $input): array
    {
        $hostname = '/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/i';
        $validator = Validator::make($input, [
            'ns1' => ['nullable', 'string', 'max:253', 'regex:'.$hostname],
            'ns2' => ['nullable', 'string', 'max:253', 'regex:'.$hostname],
            'ns3' => ['nullable', 'string', 'max:253', 'regex:'.$hostname],
            'ns4' => ['nullable', 'string', 'max:253', 'regex:'.$hostname],
            'ns5' => ['nullable', 'string', 'max:253', 'regex:'.$hostname],
        ]);

        $validator->after(function ($validator) use ($input): void {
            $values = array_map(
                static fn (string $key): string => trim((string) ($input[$key] ?? '')),
                ['ns1', 'ns2', 'ns3', 'ns4', 'ns5'],
            );
            $hasAnyNameserver = collect($values)->contains(static fn (string $value): bool => $value !== '');

            if ($hasAnyNameserver && ($values[0] === '' || $values[1] === '')) {
                $validator->errors()->add('ns1', 'Enter at least the first two nameservers, or leave all nameserver fields blank to use WHMCS defaults.');
            }

            foreach ($values as $index => $value) {
                if ($value !== '' && collect(array_slice($values, 0, $index))->contains(static fn (string $prior): bool => $prior === '')) {
                    $validator->errors()->add('ns'.($index + 1), 'Fill nameservers in order without leaving gaps.');
                    break;
                }
            }
        });

        $validated = $validator->validate();
        $nameservers = [];

        foreach (['ns1', 'ns2', 'ns3', 'ns4', 'ns5'] as $key) {
            $nameserver = strtolower(trim((string) ($validated[$key] ?? '')));

            if ($nameserver !== '') {
                $nameservers[] = $nameserver;
            }
        }

        return $nameservers;
    }
}
