<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('print_transfers', function (Blueprint $table) {
            $table->id();

            // Report Reference Number
            $table->string('reference_id')->unique();

            // Date Range
            $table->date('date_from')->nullable();
            $table->date('date_to')->nullable();

            // Transfer Reference
            $table->foreignId('transfer_id')
                ->nullable()
                ->constrained('transfers')
                ->nullOnDelete();

            // User who printed
            $table->foreignId('printed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            // Prepared By Information
            $table->string('prepared_by_position')->nullable();
            $table->string('prepared_by')->nullable();

            // Remarks
            $table->string('remarks')->nullable();

            // Date and Time Printed
            $table->timestamp('printed_at')->useCurrent();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('print_transfers');
    }
};