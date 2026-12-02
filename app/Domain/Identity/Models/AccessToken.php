<?php

declare(strict_types=1);

namespace App\Domain\Identity\Models;

use App\Domain\Shared\LogsBusinessActivity;
use Database\Factories\AccessTokenFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\PersonalAccessToken;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A personal access token that lets an employee's own AI agent call the MCP server (D-93). It is
 * soft-revoked, never deleted, because audit entries point at it.
 *
 * @property int $id
 * @property string $name
 * @property string $token the SHA-256 hash, never the plain token
 * @property Carbon|null $last_used_at
 * @property Carbon|null $revoked_at
 */
#[Fillable(['name', 'token', 'abilities', 'expires_at', 'revoked_at'])]
#[UseFactory(AccessTokenFactory::class)]
#[Table(name: 'personal_access_tokens')]
final class AccessToken extends PersonalAccessToken
{
    /** @use HasFactory<AccessTokenFactory> */
    use HasFactory;

    use LogsBusinessActivity {
        getActivitylogOptions as private businessActivityOptions;
    }

    /** The hash must never reach the audit trail, and Sanctum's `last_used_at` write on every call must not make an entry. */
    public function getActivitylogOptions(): LogOptions
    {
        return $this->businessActivityOptions()->logExcept(['token', 'last_used_at']);
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    protected function casts(): array
    {
        return ['revoked_at' => 'datetime'];
    }
}
