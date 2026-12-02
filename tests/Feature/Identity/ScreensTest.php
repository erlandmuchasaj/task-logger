<?php

declare(strict_types=1);

use App\Domain\Identity\Actions\CreateAccessToken;
use App\Domain\Identity\Actions\RevokeAccessToken;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\AccessToken;

/** Several tokens, one of them revoked, so a lazy-loaded relation on the Connect your AI agent page would throw (NFR-09). */
it('D-93 the Connect your AI agent page renders for every role, with tokens, without N+1 queries', function (RoleName $role): void {
    $user = userWithRole($role);
    resolve(CreateAccessToken::class)->handle($user, 'Laptop');
    resolve(CreateAccessToken::class)->handle($user, 'Desktop');

    $revoked = resolve(CreateAccessToken::class)->handle($user, 'Work phone');

    resolve(RevokeAccessToken::class)->handle($user, AccessToken::query()->findOrFail($revoked->accessToken->getKey()));

    $this->actingAs($user)->get('/connect-agent')->assertOk()->assertSee(['Laptop', 'Desktop', 'Work phone']);
})->group('D-93')->with(RoleName::cases());
