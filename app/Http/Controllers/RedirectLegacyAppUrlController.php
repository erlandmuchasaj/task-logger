<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class RedirectLegacyAppUrlController
{
    public function __invoke(Request $request, string $path = ''): RedirectResponse
    {
        $query = $request->getQueryString();

        return redirect('/'.$path.($query === null ? '' : '?'.$query), 301);
    }
}
