<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * On MariaDB/MySQL with explicit_defaults_for_timestamp = OFF (XAMPP's default), the first
 * TIMESTAMP column of a table silently gets "ON UPDATE CURRENT_TIMESTAMP". For attendance_logs
 * that was logged_at: approving or denying a correction overwrote the recorded time with the
 * approval time. Giving the column an explicit default removes the ON UPDATE clause.
 * Only the column definition changes; existing rows keep their values.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE attendance_logs MODIFY logged_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP');
        }
    }

    public function down(): void
    {
        // Not restored: the ON UPDATE behaviour was a bug.
    }
};
