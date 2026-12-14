<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// D-99: the second guard behind CreateEmployee and UpdateEmployee. The column is empty or a time within one day, the
// same bounds as a log (logs_duration_check). The list of choices stays in config, so it is not repeated here. The
// owner asked for it knowing that it rebuilds the users table.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(
            'ALTER TABLE users ADD CONSTRAINT users_daily_working_minutes_check CHECK (daily_working_minutes IS NULL OR (daily_working_minutes > 0 AND daily_working_minutes <= 1440))'
        );
    }

    public function down(): void
    {
        //
    }
};
