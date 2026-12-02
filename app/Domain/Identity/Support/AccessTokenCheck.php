<?php

declare(strict_types=1);

namespace App\Domain\Identity\Support;

use App\Domain\Identity\Models\AccessToken;
use App\Domain\Identity\Models\User;

/**
 * Sanctum's extra check on a bearer token (D-93): a revoked token is dead, and so is any token whose owner
 * is deactivated or anonymised, even if their tokens were not revoked (a later reinstatement must not revive them).
 * Registered with `Sanctum::authenticateAccessTokensUsing`.
 */
final class AccessTokenCheck
{
    public function __invoke(AccessToken $token, bool $valid): bool
    {
        if (! $valid || $token->isRevoked()) {
            return false;
        }

        $owner = $token->tokenable;

        return $owner instanceof User && ! $owner->isBanned() && $owner->anonymized_at === null;
    }
}
