<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class LeadSubmission extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['owner_hash', 'payload_hash', 'capi_payload'];

    protected function casts(): array
    {
        return ['meta_event' => 'array', 'capi_payload' => 'encrypted:array', 'capi_sent_at' => 'datetime'];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }
}
