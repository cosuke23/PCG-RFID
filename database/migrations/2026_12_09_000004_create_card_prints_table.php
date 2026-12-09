<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** One row per physical card printed (front side). Spoiled cards are kept and flagged. */
    public function up(): void
    {
        Schema::create('card_prints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('personnel_id')->constrained('personnel');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->date('issued_on');
            $table->date('valid_until');
            $table->timestamp('spoiled_at')->nullable();
            $table->string('spoil_reason', 200)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('card_prints');
    }
};
