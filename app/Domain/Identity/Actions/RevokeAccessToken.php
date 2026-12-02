<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\AccessToken;
use App\Domain\Identity\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Spatie\Activitylog\Support\CauserResolver;

/** D-93. Perm mcp.use, own token only. Soft-revokes: the row stays because audit entries point at it. Safe to repeat. */
final class RevokeAccessToken
{
    public function handle(User $actor, AccessToken $token): AccessToken
    {
        Gate::forUser($actor)->authorize('revoke', $token);

        if ($token->isRevoked()) {
            return $token;
        }

        resolve(CauserResolver::class)->withCauser($actor, fn () => DB::transaction(
            fn (): bool => $token->forceFill(['revoked_at' => now()])->save(),
        ));

        return $token;
    }
}
