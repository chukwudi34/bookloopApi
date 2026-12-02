<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('handle')->nullable()->unique()->after('name');
            $table->string('phone')->nullable()->after('email');
            $table->string('city')->nullable()->after('phone');
            $table->string('avatar_path')->nullable()->after('city');
            $table->unsignedBigInteger('school_id')->nullable()->index()->after('avatar_path');
            $table->unsignedBigInteger('wallet_balance_kobo')->default(0)->after('school_id');
            $table->boolean('is_admin')->default(false)->after('wallet_balance_kobo');
            $table->boolean('is_verified_seller')->default(false)->after('is_admin');
            $table->string('response_time_label')->nullable()->after('is_verified_seller');
            $table->timestamp('last_seen_at')->nullable()->after('response_time_label');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropForeign(['school_id']);
            $table->dropColumn('school_id');
            $table->dropColumn([
                'handle',
                'phone',
                'city',
                'avatar_path',
                'wallet_balance_kobo',
                'is_admin',
                'is_verified_seller',
                'response_time_label',
                'last_seen_at',
            ]);
        });
    }
};
