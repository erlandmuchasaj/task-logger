<?php

declare(strict_types=1);

use App\Domain\Identity\Actions\CreateAccessToken;
use App\Domain\Identity\Actions\RevokeAccessToken;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\AccessToken;
use App\Domain\Identity\Models\ActivityLog;
use App\Domain\Identity\Models\User;
use App\Domain\Work\Actions\CreateLog;
use App\Domain\Work\Models\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\NewAccessToken;

/** @param array<string, mixed> $arguments */
function callTool(string $plainToken, string $tool, array $arguments = []): TestResponse
{
    return test()->withToken($plainToken)->postJson('/mcp', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => ['name' => $tool, 'arguments' => (object) $arguments],
    ]);
}

function tokenFor(User $user): NewAccessToken
{
    return resolve(CreateAccessToken::class)->handle($user, 'Claude Code');
}

beforeEach(fn () => RateLimiter::clear('mcp'));

it('D-93 a valid bearer token calls a tool as its owner', function (): void {
    $employee = userWithRole(RoleName::Employee);

    callTool(tokenFor($employee)->plainTextToken, 'logged-today')
        ->assertOk()
        ->assertSee('No, nothing is logged for today');
})->group('D-93');

it('D-93 a request without a token, or with a made-up one, gets 401', function (): void {
    $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertUnauthorized();
    callTool('1|not-a-real-token', 'logged-today')->assertUnauthorized();
})->group('D-93');

it('D-93 a request without a token gets 401, not a redirect, even when it does not ask for JSON', function (): void {
    $this->post('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], ['Accept' => 'text/html'])->assertUnauthorized();
})->group('D-93');

it('D-93 a signed-in browser session without a bearer token gets 401', function (): void {
    $this->actingAs(userWithRole(RoleName::Employee))
        ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
        ->assertUnauthorized();
})->group('D-93');

it('D-93 a revoked token gets 401 and its row stays, with its audit trail', function (): void {
    $employee = userWithRole(RoleName::Employee);
    $token = tokenFor($employee);
    $row = AccessToken::query()->findOrFail($token->accessToken->getKey());

    resolve(RevokeAccessToken::class)->handle($employee, $row);

    callTool($token->plainTextToken, 'logged-today')->assertUnauthorized();
    expect(AccessToken::query()->find($row->getKey()))->not->toBeNull()
        ->and($row->refresh()->isRevoked())->toBeTrue();
})->group('D-93');

it('D-93 a token of a deactivated or anonymised owner gets 401', function (string $state): void {
    $employee = userWithRole(RoleName::Employee);
    $token = tokenFor($employee);
    $employee->forceFill([$state => now()])->save();

    callTool($token->plainTextToken, 'logged-today')->assertUnauthorized();
})->group('D-93')->with(['banned_at', 'anonymized_at']);

it('D-93 the 61st request in a minute is throttled', function (): void {
    $token = tokenFor(userWithRole(RoleName::Employee))->plainTextToken;

    foreach (range(1, 60) as $request) {
        callTool($token, 'my-manager')->assertOk();
    }

    callTool($token, 'my-manager')->assertTooManyRequests();
})->group('D-93');

it('D-95 requests with a missing or made-up token are throttled per IP before authentication', function (): void {
    config(['task-logger.mcp.requests_per_minute_per_ip' => 3]);

    foreach (range(1, 3) as $request) {
        callTool('1|not-a-real-token', 'logged-today')->assertUnauthorized();
    }

    callTool('1|not-a-real-token', 'logged-today')->assertTooManyRequests();
    callTool(tokenFor(userWithRole(RoleName::Employee))->plainTextToken, 'logged-today')->assertTooManyRequests();
})->group('D-95');

it('D-93 no activity row holds the token hash, and a plain read writes none', function (): void {
    $employee = userWithRole(RoleName::Employee);
    $token = tokenFor($employee);
    $before = ActivityLog::query()->count();

    callTool($token->plainTextToken, 'logged-today')->assertOk();
    callTool($token->plainTextToken, 'my-manager')->assertOk();

    expect(ActivityLog::query()->count())->toBe($before)
        ->and(ActivityLog::query()->where('properties', 'like', '%'.$token->accessToken->token.'%')->exists())->toBeFalse()
        ->and(ActivityLog::query()->where('properties', 'like', '%'.explode('|', $token->plainTextToken)[1].'%')->exists())->toBeFalse();
})->group('D-93');

it('D-93 a write through the agent is stamped with the token that made it', function (): void {
    $setup = loggingSetup();
    $token = tokenFor($setup['employee']);

    callTool($token->plainTextToken, 'log-hours', ['task' => (string) $setup['task']->id, 'hours' => 1, 'date' => '2026-03-10'])->assertOk();

    $log = Log::query()->where('user_id', $setup['employee']->id)->sole();
    $activity = ActivityLog::query()->where('subject_type', $log->getMorphClass())->where('subject_id', $log->id)->where('event', 'created')->sole();

    expect($activity->access_token_id)->toBe($token->accessToken->getKey());
})->group('D-93');

it('D-93 a log made on the screen carries no token', function (): void {
    $setup = loggingSetup();

    resolve(CreateLog::class)->handle($setup['employee'], logData(['taskId' => $setup['task']->id]));

    expect(latestActivity()->access_token_id)->toBeNull();
})->group('D-93');
