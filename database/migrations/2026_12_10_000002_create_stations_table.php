<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reader stations: the PCs with a card reader (gate kiosks, guard desks).
 * A PC is enrolled by an admin; it then carries a secret token in a cookie and only the
 * token's SHA-256 hash is stored here. Additive only: existing tables just get a nullable column.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stations', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50)->unique();
            $table->string('location', 150)->nullable();
            $table->string('mode', 5)->default('auto'); // kiosk mode: auto | in | out
            $table->boolean('is_active')->default(true);
            $table->string('token_hash', 64)->nullable()->unique();
            $table->timestamp('enrolled_at')->nullable();
            $table->foreignId('enrolled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_seen_at')->nullable();
            $table->string('last_ip', 45)->nullable();
            $table->string('reader_name', 100)->nullable();
            $table->boolean('reader_ok')->nullable();
            $table->timestamps();
        });

        Schema::table('scans', function (Blueprint $table) {
            $table->foreignId('station_id')->nullable()->constrained()->nullOnDelete();
        });

        Schema::table('attendance_logs', function (Blueprint $table) {
            $table->foreignId('station_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('attendance_logs', fn (Blueprint $table) => $table->dropConstrainedForeignId('station_id'));
        Schema::table('scans', fn (Blueprint $table) => $table->dropConstrainedForeignId('station_id'));
        Schema::dropIfExists('stations');
    }
};
