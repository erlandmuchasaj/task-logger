<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D-99: the daily working time of a part-time employee, in whole minutes. Nullable at the end of the table with no
// backfill, so it is an instant change: a person with no value (every existing row) reads as the full-day default in
// config. There is no CHECK constraint, because adding one rebuilds the table (database/CLAUDE.md); CreateEmployee and
// UpdateEmployee check the value against the list in config.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedSmallInteger('daily_working_minutes')->nullable();
        });
    }

    public function down(): void
    {
        //
    }
};
