<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D-93: an audit entry written through an MCP call names the access token that made it. Tokens are
// soft-revoked, never deleted, so the link can restrict deletes and never dangles.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_log', function (Blueprint $table) {
            $table->foreignId('access_token_id')
                ->nullable()
                ->constrained('personal_access_tokens')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        //
    }
};
