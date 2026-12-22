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
        Schema::create('dispenses', function (Blueprint $table) {
            $table->id();

            // Reference Number
            // Example: DSP-202609-00012
            $table->string('reference_no', 30)->nullable()->unique();

            // Patient Information
            $table->string('full_name');
            $table->string('brgy')->nullable();
            $table->date('date_of_birth')->nullable();
            $table->enum('sex', ['Male', 'Female'])->nullable();

            // PhilHealth Information
            $table->boolean('has_philhealth')->default(false);
            $table->string('philhealth_facility')->nullable();
            $table->string('philhealth_number', 50)->nullable();

            // Dispensing Information
            $table->unsignedInteger('qty')->default(1);
            $table->string('dispense_by');
            $table->string('dispense_by_position')->nullable();
            $table->string('received_by');
            $table->string('receiver_relationship')->nullable();

            // Printing Information
            $table->timestamp('printed_at')->nullable();
            $table->unsignedInteger('print_count')->default(0);

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dispenses');
    }
};