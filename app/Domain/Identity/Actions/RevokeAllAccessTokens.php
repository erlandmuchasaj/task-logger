<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\AccessToken;
use App\Domain\Identity\Models\User;
use Spatie\Activitylog\Support\CauserResolver;

/**
 * D-93. Revokes every live token of a person when they are deactivated or anonymised (D-20, D-46). A system
 * step: the caller has already authorised the offboarding. Safe to repeat. Returns how many it revoked.
 */
final class RevokeAllAccessTokens
{
    public function handle(User $employee, ?User $actor = null): int
    {
        $tokens = AccessToken::query()
            ->where('tokenable_type', $employee->getMorphClass())
            ->where('tokenable_id', $employee->getKey())
            ->whereNull('revoked_at')
            ->get();

        resolve(CauserResolver::class)->withCauser($actor, function () use ($tokens): void {
            foreach ($tokens as $token) {
                $token->forceFill(['revoked_at' => now()])->save();
            }
        });

        return $tokens->count();
    }
}
