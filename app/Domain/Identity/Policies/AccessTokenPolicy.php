<?php

declare(strict_types=1);

namespace App\Domain\Identity\Policies;

use App\Domain\Identity\Models\AccessToken;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Permissions;

/** D-93: a person makes and revokes their own tokens, and only while they hold mcp.use. */
final class AccessTokenPolicy
{
    public function create(User $user): bool
    {
        return $user->can(Permissions::MCP_USE);
    }

    public function revoke(User $user, AccessToken $token): bool
    {
        return $user->can(Permissions::MCP_USE)
            && $token->tokenable_type === $user->getMorphClass()
            && $token->tokenable_id === $user->getKey();
    }
}
