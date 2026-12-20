<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class AccountDetailsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'country' => strtoupper(trim((string) $this->input('country'))),
            'companyname' => $this->filled('companyname') ? trim((string) $this->input('companyname')) : null,
            'address2' => $this->filled('address2') ? trim((string) $this->input('address2')) : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'companyname' => ['nullable', 'string', 'max:191'],
            'address1' => ['required', 'string', 'max:191'],
            'address2' => ['nullable', 'string', 'max:191'],
            'city' => ['required', 'string', 'max:100'],
            'state' => ['required', 'string', 'max:100'],
            'postcode' => ['required', 'string', 'max:32'],
            'country' => ['required', 'string', 'size:2', 'alpha'],
            'phonenumber' => ['required', 'string', 'max:40'],
        ];
    }
}
