<?php

declare(strict_types=1);

use App\Domain\Identity\Actions\CreateAccessToken;
use App\Domain\Identity\Actions\RevokeAccessToken;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\AccessToken;
use App\Domain\Identity\Models\ActivityLog;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Permissions;
use App\Domain\People\Actions\AnonymizeEmployee;
use App\Domain\People\Actions\DeactivateEmployee;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

it('D-93 every role may make an access token', function (RoleName $role): void {
    $user = userWithRole($role);

    $token = resolve(CreateAccessToken::class)->handle($user, '  Claude Code  ');

    expect($token->accessToken->name)->toBe('Claude Code')
        ->and($token->plainTextToken)->toContain('|')
        ->and($user->can(Permissions::MCP_USE))->toBeTrue();
})->group('D-93')->with(RoleName::cases());

it('D-93 a person without mcp.use cannot make a token', function (): void {
    resolve(CreateAccessToken::class)->handle(User::factory()->create(), 'Claude Code');
})->group('D-93')->throws(AuthorizationException::class);

it('D-93 a token needs a name of 1 to 100 characters', function (string $name): void {
    resolve(CreateAccessToken::class)->handle(userWithRole(RoleName::Employee), $name);
})->group('D-93')->with(['empty' => '   ', 'long' => str_repeat('a', 101)])->throws(ValidationException::class);

it('D-93 nobody makes a token while impersonating, root included', function (RoleName $role): void {
    $user = userWithRole($role);
    asRequest(impersonatedBy: userWithRole(RoleName::Superadmin)->id);

    expect(fn () => resolve(CreateAccessToken::class)->handle($user, 'Claude Code'))->toThrow(ValidationException::class)
        ->and(AccessToken::query()->count())->toBe(0);
})->group('D-93')->with([RoleName::Employee, RoleName::Superadmin]);

it("D-93 a person revokes their own token, and nobody else's, not even root", function (): void {
    $owner = userWithRole(RoleName::Employee);
    $token = AccessToken::query()->findOrFail(resolve(CreateAccessToken::class)->handle($owner, 'Claude Code')->accessToken->getKey());

    foreach ([userWithRole(RoleName::Employee), userWithRole(RoleName::Superadmin)] as $other) {
        expect(fn () => resolve(RevokeAccessToken::class)->handle($other, $token))->toThrow(AuthorizationException::class);
    }

    expect($token->refresh()->isRevoked())->toBeFalse();

    resolve(RevokeAccessToken::class)->handle($owner, $token);

    expect($token->refresh()->isRevoked())->toBeTrue()
        ->and(latestActivity('updated')->causer_id)->toBe($owner->id);
})->group('D-93');

it('D-93 creating and revoking a token are audited without the hash', function (): void {
    $owner = userWithRole(RoleName::Employee);
    $created = resolve(CreateAccessToken::class)->handle($owner, 'Claude Code');
    resolve(RevokeAccessToken::class)->handle($owner, AccessToken::query()->findOrFail($created->accessToken->getKey()));

    $rows = ActivityLog::query()->where('subject_type', $created->accessToken->getMorphClass())->get();

    expect($rows->pluck('event')->all())->toContain('created', 'updated')
        ->and($rows->toJson())->not->toContain($created->accessToken->token);
})->group('D-93');

it('D-93 deactivating an employee revokes every token, and the rows stay', function (): void {
    $employee = userWithRole(RoleName::Employee);
    resolve(CreateAccessToken::class)->handle($employee, 'One');
    resolve(CreateAccessToken::class)->handle($employee, 'Two');

    $kept = resolve(CreateAccessToken::class)->handle(userWithRole(RoleName::Employee), 'Not theirs');

    resolve(DeactivateEmployee::class)->handle(userWithRole(RoleName::Superadmin), $employee);

    expect(AccessToken::query()->where('tokenable_id', $employee->id)->whereNull('revoked_at')->count())->toBe(0)
        ->and(AccessToken::query()->where('tokenable_id', $employee->id)->count())->toBe(2)
        ->and(AccessToken::query()->findOrFail($kept->accessToken->getKey())->isRevoked())->toBeFalse();
})->group('D-93');

it('D-93 anonymising an employee revokes every token', function (): void {
    $employee = userWithRole(RoleName::Employee);
    resolve(CreateAccessToken::class)->handle($employee, 'One');

    resolve(AnonymizeEmployee::class)->handle($employee);

    expect(AccessToken::query()->where('tokenable_id', $employee->id)->whereNull('revoked_at')->count())->toBe(0);
})->group('D-93');
