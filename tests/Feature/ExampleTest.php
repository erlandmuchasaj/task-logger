<?php

declare(strict_types=1);

use App\Domain\Identity\Enums\RoleName;

it('redirects guests from the site root to login', function (): void {
    $this->get('/')->assertRedirect('/login');
});

it('shows the dashboard at the site root when signed in', function (): void {
    $this->actingAs(userWithRole(RoleName::Employee))->get('/')->assertOk();
});

it('permanently redirects the old /app address to the site root, keeping path and query', function (): void {
    $this->get('/app')->assertStatus(301)->assertRedirect('/');
    $this->get('/app/login')->assertStatus(301)->assertRedirect('/login');
    $this->get('/app/logs?tab=calendar')->assertStatus(301)->assertRedirect('/logs?tab=calendar');
});

it('has no self-registration route (NFR-01, FR-01)', function (): void {
    $this->get('/register')->assertNotFound();
});
