<?php

declare(strict_types=1);

namespace App\Services\Lead;

use App\Models\Lead;

final readonly class ContactLeadService
{
    /**
     * @param array{
     *     first_name:string,
     *     last_name?:string|null,
     *     phone:string,
     *     email?:string|null,
     *     subject?:string|null,
     *     message?:string|null
     * } $data
     */
    public function create(array $data): Lead
    {
        /** @var Lead $lead */
        $lead = Lead::query()->create([
            'type' => isset($data['vehicle_id']) ? Lead::TYPE_VEHICLE_INQUIRY : Lead::TYPE_CONTACT,
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'] ?? null,
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'],
            'subject' => $data['subject'] ?? (isset($data['vehicle_name']) ? 'Vehicle inquiry: '.$data['vehicle_name'] : 'Contact request'),
            'message' => $data['message'] ?? null,
            'status' => Lead::STATUS_NEW,
            'source' => $data['source'] ?? 'contact',
            'vehicle_id' => $data['vehicle_id'] ?? null,
            'payload' => [
                'preferred_contact_language' => $data['preferred_contact_language'],
                'vehicle_name' => $data['vehicle_name'] ?? null,
                'vehicle_year' => $data['vehicle_year'] ?? null,
                'vehicle_make' => $data['vehicle_make'] ?? null,
                'vehicle_model' => $data['vehicle_model'] ?? null,
                'vehicle_url' => $data['vehicle_url'] ?? null,
                'stock_number' => $data['stock_number'] ?? null,
            ],
        ]);

        return $lead;
    }
}
