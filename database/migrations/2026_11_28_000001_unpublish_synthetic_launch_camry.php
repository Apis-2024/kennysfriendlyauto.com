<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('vehicles')) {
            return;
        }

        DB::table('vehicles')
            ->where('slug', '2025-toyota-camry-ms0001')
            ->where('stock_number', 'MS0001')
            ->where('name', '2025 Toyota Camry')
            ->where('price_on_request', true)
            ->whereNull('price')
            ->whereNull('mileage')
            ->update([
                'is_active' => false,
                'is_featured' => false,
                'status' => 'draft',
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // Intentionally left non-publishing so rollbacks never re-expose synthetic inventory.
    }
};
