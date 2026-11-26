<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lead_submissions', function (Blueprint $table): void {
            $table->text('capi_payload')->nullable();
            $table->timestamp('capi_sent_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('lead_submissions', function (Blueprint $table): void {
            $table->dropColumn(['capi_payload', 'capi_sent_at']);
        });
    }
};
