<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D-96: the superadmin decides who can be impersonated. Everyone can be until it is switched off. A NOT NULL column
// with a default, added at the end, is an instant change on MySQL 8 and users is a small table.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('can_be_impersonated')->default(true);
        });
    }

    public function down(): void
    {
        //
    }
};
