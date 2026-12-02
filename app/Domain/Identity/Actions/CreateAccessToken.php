<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\AccessToken;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\ActivityContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\NewAccessToken;
use Spatie\Activitylog\Support\CauserResolver;

/**
 * D-93. Perm mcp.use. Makes a personal access token for the person's own AI agent: full access, no expiry.
 * The plain text is on the result once and never again. Refused while someone is acting as another user,
 * so an impersonator cannot mint a credential in the name of the person they are acting as. The rule binds
 * root too, which is why it is here and not in the Policy.
 */
final class CreateAccessToken
{
    public function handle(User $actor, string $name): NewAccessToken
    {
        Gate::forUser($actor)->authorize('create', AccessToken::class);

        if (resolve(ActivityContext::class)->impersonatorId() !== null) {
            throw ValidationException::withMessages(['name' => 'You cannot create an access token while acting as another user.']);
        }

        $name = mb_trim($name);

        if ($name === '' || mb_strlen($name) > 100) {
            throw ValidationException::withMessages(['name' => 'Give the token a name of up to 100 characters.']);
        }

        return resolve(CauserResolver::class)->withCauser($actor, fn (): NewAccessToken => DB::transaction(
            fn (): NewAccessToken => $actor->createToken($name),
        ));
    }
}
