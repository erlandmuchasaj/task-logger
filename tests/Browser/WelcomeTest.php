<?php

declare(strict_types=1);

it('shows the sign-in screen at the site root for a guest', function (): void {
    $page = visit('/');

    $page->assertPathIs('/login')->assertSee('Sign in');
});
