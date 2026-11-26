<?php

declare(strict_types=1);

namespace App\Http\Requests\Lead;

final class StoreContactLeadRequest extends LeadRequest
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
            'subject' => ['nullable', 'string', 'max:255', 'not_in:Finance question,Finance application,Financing'],
            'message' => ['nullable', 'string', 'max:5000'],
            'vehicle_interest' => ['nullable', 'string', 'max:255'],
            'vehicle_reference' => ['nullable', 'string', 'max:255'],
            'amount' => ['prohibited'],
            'term' => ['prohibited'],
            'credit_score' => ['prohibited'],
            'down_payment' => ['prohibited'],
            'form_type' => ['prohibited'],
            'term_months' => ['prohibited'],
            'credit_score_range' => ['prohibited'],
            'monthly_payment' => ['prohibited'],
            'loan_amount' => ['prohibited'],
            'vehicle_id' => ['nullable', 'integer', 'exists:vehicles,id'],
            'source' => ['nullable', 'string', 'in:hero,header,inventory_card,vehicle_detail,vehicle_sticky,mobile_sticky,footer,contact,home_final,mobile_menu,home_vehicle,inventory_empty'],
        ];
    }
}
