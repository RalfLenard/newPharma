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
        Schema::create('items', function (Blueprint $table) {
            $table->id();

            // Select from the existing item_names table
            $table->foreignId('item_name_id')
                ->constrained('item_names')
                ->cascadeOnDelete();

            $table->string('vol')->nullable();                  // Volume / Packaging
            $table->string('brand')->nullable();                // Brand
            $table->string('sec')->nullable();                  // Category / Section
            $table->string('lot')->nullable();                  // Lot number
            $table->date('exp')->nullable();                    // Expiration date
            $table->string('fund')->nullable();                 // Fund Source
            $table->unsignedInteger('order_qty')->default(0);   // On order quantity
            $table->unsignedInteger('beginning_balance')->default(0);
            $table->integer('current_stock')->default(0);       // Kept up to date by Item::refreshCurrentStock()
            $table->string('unit');                             // Unit
            $table->decimal('unit_cost', 12, 2)->default(0);    // Unit Cost
            $table->string('quarter_delivered')->nullable();
            $table->date('date_received')->nullable();

            // Operational & Archiving
            $table->text('notes')->nullable();
            $table->boolean('archived')->default(false);
            $table->date('archived_date')->nullable();
            $table->string('archived_reason')->nullable();

            $table->timestamps();

            // Indexes
            $table->index('sec');
            $table->index('fund');
            $table->index('archived');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('items');
    }
};