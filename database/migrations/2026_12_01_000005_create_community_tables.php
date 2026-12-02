<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exchanges', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('proposer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('recipient_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('offered_listing_id')->constrained('listings')->cascadeOnDelete();
            $table->foreignId('wanted_listing_id')->constrained('listings')->cascadeOnDelete();
            $table->unsignedBigInteger('cash_adjustment_kobo')->default(0);
            $table->string('status')->default('pending');
            $table->text('message')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['recipient_id', 'status']);
            $table->index(['proposer_id', 'status']);
        });

        Schema::create('donations', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('donor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('recipient_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('listing_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('school_id')->nullable()->constrained()->nullOnDelete();
            $table->string('book_title');
            $table->string('book_cover_path')->nullable();
            $table->foreignId('class_level_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status')->default('requested');
            $table->timestamp('collected_at')->nullable();
            $table->timestamps();

            $table->index(['donor_id', 'status']);
            $table->index(['recipient_id', 'status']);
        });

        Schema::create('owned_books', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('textbook_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('class_level_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('listing_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('cover_path')->nullable();
            $table->string('status')->default('active');
            $table->timestamp('acquired_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });

        Schema::create('booklists', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_level_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_session_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->timestamps();

            $table->unique(['school_id', 'class_level_id', 'academic_session_id'], 'booklists_unique_per_class');
        });

        Schema::create('booklist_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('booklist_id')->constrained()->cascadeOnDelete();
            $table->foreignId('textbook_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_required')->default(true);
            $table->timestamps();

            $table->unique(['booklist_id', 'textbook_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booklist_items');
        Schema::dropIfExists('booklists');
        Schema::dropIfExists('owned_books');
        Schema::dropIfExists('donations');
        Schema::dropIfExists('exchanges');
    }
};
