<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Blank card stock. Deliveries add, adjustments add or subtract.
     * Cards used are not stored here: every row in card_prints (good or spoiled) is one blank card used.
     */
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20); // delivery | adjustment
            $table->integer('quantity'); // cards; negative for adjustments that remove stock
            $table->date('moved_on');
            $table->string('supplier', 150)->nullable();
            $table->string('reference', 100)->nullable(); // delivery receipt / PO number
            $table->decimal('unit_cost', 10, 2)->nullable();
            $table->string('note', 200)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
