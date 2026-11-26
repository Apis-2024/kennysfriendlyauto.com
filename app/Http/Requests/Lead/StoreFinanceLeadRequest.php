<?php

declare(strict_types=1);

namespace App\Http\Requests\Lead;

final class StoreFinanceLeadRequest extends LeadRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function leadRules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:255'],

            'vehicle_interest' => ['nullable', 'string', 'max:255'],
            'amount' => ['nullable', 'numeric', 'min:0'],
            'down_payment' => ['nullable', 'numeric', 'min:0'],
            'term_months' => ['nullable', 'integer', 'min:12', 'max:96'],
            'credit_score_range' => ['nullable', 'string', 'max:255'],

            'message' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
