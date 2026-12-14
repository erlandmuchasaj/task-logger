<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D-100: one row per missing-hours message that went out. The unique key is the claim: the job inserts the row before
// it sends, so a second run, or two at once, sends nothing twice. `period` is the day that was checked (kind "day") or
// the Monday of the week that was checked (kind "week"). A send log, not business data, so it has no model and no audit.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('missing_hours_notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->string('kind', 8);
            $table->date('period');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['user_id', 'kind', 'period']);
        });

        Schema::getConnection()->statement(
            "ALTER TABLE missing_hours_notices ADD CONSTRAINT missing_hours_notices_kind_check CHECK (kind IN ('day', 'week'))"
        );
    }

    public function down(): void
    {
        //
    }
};
