<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('email_verification_code_hash', 64)
                ->nullable()
                ->after('email_verified_at');
            $table->timestamp('email_verification_expires_at')
                ->nullable()
                ->after('email_verification_code_hash');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn([
                'email_verification_code_hash',
                'email_verification_expires_at',
            ]);
        });
    }
};
