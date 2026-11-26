<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class MetaLeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        $origin = $this->header('Origin');

        return $this->header('Sec-Fetch-Site') !== 'cross-site'
            && ($origin === null || hash_equals($this->getSchemeAndHttpHost(), rtrim($origin, '/')));
    }

    protected function prepareForValidation(): void
    {
        abort_if(strlen($this->getContent()) > 4096, 413);
        abort_if(array_diff(array_keys($this->except('_token')), ['event_name', 'event_id', 'email', 'phone', 'first_name', 'last_name', 'fbp', 'fbc', 'content_id', 'currency', 'price', 'test_event_code']) !== [], 422);
    }

    public function rules(): array
    {
        return [
            'event_name' => ['required', 'string', 'in:Lead'],
            'event_id' => ['required', 'uuid'],
            // Compatibility fields cannot override the accepted server payload.
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:64'],
            'first_name' => ['nullable', 'string', 'max:255'],
            'last_name' => ['nullable', 'string', 'max:255'],
            'fbp' => ['nullable', 'string', 'max:255'],
            'fbc' => ['nullable', 'string', 'max:255'],
            'content_id' => ['nullable', 'string', 'max:255'],
            'currency' => ['nullable', 'string', 'in:USD'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'test_event_code' => ['nullable', 'string', 'max:0'],
        ];
    }
}
