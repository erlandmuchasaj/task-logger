<?php

declare(strict_types=1);

use App\Domain\Identity\Actions\CreateAccessToken;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\AccessToken;
use App\Domain\Identity\Models\User;
use App\Filament\Pages\ConnectAgent;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

it('D-93 every role opens the Connect your AI agent page', function (RoleName $role): void {
    $this->actingAs(userWithRole($role))->get('/connect-agent')->assertOk()->assertSee('Connect your AI agent');
})->group('D-93')->with(RoleName::cases());

it('D-93 a signed-in user without mcp.use gets 403, and a guest is sent to sign in', function (): void {
    $this->get('/connect-agent')->assertRedirect();
    $this->actingAs(User::factory()->create()->refresh())->get('/connect-agent')->assertForbidden();
})->group('D-93');

it('D-93 the employee makes a token, sees it once, and revokes it', function (): void {
    $employee = userWithRole(RoleName::Employee);
    $this->actingAs($employee);

    $page = Livewire::test(ConnectAgent::class)
        ->set('name', 'My laptop')
        ->call('createToken')
        ->assertHasNoErrors();

    $row = AccessToken::query()->where('tokenable_id', $employee->id)->sole();
    $plain = $page->get('plainToken');

    expect($row->name)->toBe('My laptop')
        ->and($plain)->toStartWith($row->id.'|');

    $page->assertSee($plain)->call('revokeToken', $row->id)->assertSet('plainToken', null);

    expect($row->refresh()->isRevoked())->toBeTrue();
})->group('D-93');

it('D-93 the browser cannot overwrite the plain token the page shows', function (): void {
    $this->actingAs(userWithRole(RoleName::Employee));

    expect(fn () => Livewire::test(ConnectAgent::class)->set('plainToken', 'forged'))
        ->toThrow('Cannot update locked property: [plainToken]');
})->group('D-93');

it('D-93 an empty token name is refused on the page', function (): void {
    $this->actingAs(userWithRole(RoleName::Employee));

    Livewire::test(ConnectAgent::class)->set('name', '  ')->call('createToken')->assertHasErrors('name');

    expect(AccessToken::query()->count())->toBe(0);
})->group('D-93');

it("D-93 a person cannot revoke someone else's token by guessing its id", function (): void {
    $other = userWithRole(RoleName::Employee);
    $token = AccessToken::query()->findOrFail(resolve(CreateAccessToken::class)->handle($other, 'Theirs')->accessToken->getKey());
    $this->actingAs(userWithRole(RoleName::Superadmin));

    Livewire::test(ConnectAgent::class)->call('revokeToken', $token->id)->assertNotFound();

    expect($token->refresh()->isRevoked())->toBeFalse();
})->group('D-93');

it("D-93 the page lists only the caller's tokens", function (): void {
    $other = userWithRole(RoleName::Employee);
    resolve(CreateAccessToken::class)->handle($other, 'Somebody elses laptop');
    $this->actingAs(userWithRole(RoleName::Employee));

    Livewire::test(ConnectAgent::class)->assertDontSee('Somebody elses laptop')->assertSee('No tokens yet.');
})->group('D-93');

it('D-93 while impersonating the token section is hidden', function (): void {
    $this->actingAs(userWithRole(RoleName::Employee))
        ->withSession([config('task-logger.impersonation.session_key') => userWithRole(RoleName::Superadmin)->id])
        ->get('/connect-agent')
        ->assertOk()
        ->assertSee('not available while you are viewing the app as someone else')
        ->assertDontSee('Create token');
})->group('D-93');

it('D-93 the Claude Desktop snippet allows plain http only when the app runs on http', function (): void {
    $this->actingAs(userWithRole(RoleName::Employee));

    URL::forceScheme('http');
    expect(Livewire::test(ConnectAgent::class)->instance()->setups()['Claude Desktop'])->toContain('--allow-http');

    URL::forceScheme('https');
    expect(Livewire::test(ConnectAgent::class)->instance()->setups()['Claude Desktop'])->not->toContain('--allow-http');
})->group('D-93');
