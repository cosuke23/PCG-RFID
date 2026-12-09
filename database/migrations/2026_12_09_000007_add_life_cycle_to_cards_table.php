<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Module 5: each card carries its own expiry, issue number and release record.
     * card_print_id links the registered card to the physical print it came from.
     */
    public function up(): void
    {
        Schema::table('cards', function (Blueprint $table) {
            $table->unsignedInteger('issue_no')->default(1);
            $table->date('valid_until')->nullable()->index();
            $table->foreignId('card_print_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->timestamp('released_at')->nullable();
            $table->foreignId('released_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('cards', function (Blueprint $table) {
            $table->dropConstrainedForeignId('card_print_id');
            $table->dropConstrainedForeignId('released_by');
            $table->dropColumn(['issue_no', 'valid_until', 'released_at']);
        });
    }
};
