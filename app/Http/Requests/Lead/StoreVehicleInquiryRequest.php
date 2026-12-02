<?php

declare(strict_types=1);

namespace App\Http\Requests\Lead;

use App\Models\Vehicle;

final class StoreVehicleInquiryRequest extends LeadRequest
{
    public function authorize(): bool
    {
        $vehicle = $this->route('vehicle');

        abort_unless($vehicle instanceof Vehicle && $vehicle->is_active && $vehicle->status === Vehicle::STATUS_AVAILABLE, 404);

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
            'preferred_contact_time' => ['nullable', 'string', 'max:255'],
            'amount' => ['prohibited'],
            'down_payment' => ['prohibited'],
            'credit_score' => ['prohibited'],
            'message' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
