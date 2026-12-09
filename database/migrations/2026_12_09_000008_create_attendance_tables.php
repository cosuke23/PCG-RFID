<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Duty hours. end_time earlier than start_time = shift crosses midnight.
        Schema::create('schedules', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('start_time', 5); // HH:MM
            $table->string('end_time', 5);
            $table->unsignedSmallInteger('grace_minutes')->default(15);
            $table->string('work_days', 7)->default('12345'); // ISO weekdays: 1 = Monday … 7 = Sunday
            $table->timestamps();
        });

        Schema::table('personnel', function (Blueprint $table) {
            $table->foreignId('schedule_id')->nullable()->constrained()->nullOnDelete();
        });

        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->string('name', 150);
            $table->timestamps();
        });

        /*
         * Append-only. Taps and manual corrections both live here; nothing is edited or deleted.
         * status: ok (tap counted) | rejected (card refused) | pending / approved / denied (manual entry)
         * Only "ok" and "approved" rows count toward attendance.
         */
        Schema::create('attendance_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('personnel_id')->nullable()->constrained('personnel')->nullOnDelete();
            $table->foreignId('card_id')->nullable()->constrained()->nullOnDelete();
            $table->string('uid', 20)->nullable();
            $table->string('type', 3)->nullable(); // in | out
            $table->date('duty_date')->nullable();
            $table->timestamp('logged_at');
            $table->string('status', 10)->index();
            $table->string('rejected_reason', 20)->nullable(); // scan result: expired, revoked, …
            $table->string('source', 10)->default('tap'); // tap | manual
            $table->string('station', 50)->nullable();
            $table->string('reason', 200)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['personnel_id', 'duty_date']);
            $table->index('logged_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_logs');
        Schema::dropIfExists('holidays');
        Schema::table('personnel', fn (Blueprint $table) => $table->dropConstrainedForeignId('schedule_id'));
        Schema::dropIfExists('schedules');
    }
};
