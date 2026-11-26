<?php

declare(strict_types=1);

namespace App\Http\Requests\Lead;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

abstract class LeadRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $phone = $this->input('phone');
        if (is_string($phone) && preg_match('/\A\+?[0-9().\s-]+\z/', $phone)) {
            $digits = preg_replace('/\D/', '', $phone);
            // Accept local US numbers or +1-prefixed values and persist the 10-digit national number.
            if (strlen($digits) === 11 && str_starts_with($digits, '1')) {
                $digits = substr($digits, 1);
            }
            $this->merge(['phone' => $digits]);
        }
    }

    final public function rules(): array
    {
        return [
            'submission_id' => ['required', 'uuid'],
            'website' => ['nullable', 'string', 'max:0'],
            'preferred_contact_language' => ['required', 'string', 'in:English,Español'],
            ...$this->leadRules(),
            'phone' => ['bail', 'required', 'string', 'max:32', function (string $attribute, mixed $value, Closure $fail): void {
                $digits = preg_replace('/\D/', '', (string) $value);
                if (! preg_match('/\A[0-9]{10}\z/', (string) $value) || strlen($digits) !== 10) {
                    $fail('Enter a valid 10-digit US phone number.');
                }
            }],
        ];
    }

    abstract public function leadRules(): array;
}
