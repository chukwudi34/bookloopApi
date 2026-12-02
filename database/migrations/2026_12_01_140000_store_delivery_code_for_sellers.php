<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            // Encrypted at rest (Laravel's encrypted cast) but readable by the
            // sellers of the order so they can show it at handover.
            $table->text('delivery_code')->nullable()->after('delivery_code_issued_at');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn('delivery_code_hash');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->string('delivery_code_hash', 64)->nullable()->after('delivered_at');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn('delivery_code');
        });
    }
};
