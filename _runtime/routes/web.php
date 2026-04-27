<?php

use Illuminate\Support\Facades\Route;

Route::get('/{any?}', function () {
    $index = public_path('build/index.html');

    if (! file_exists($index)) {
        return response(
            'Frontend not built. Run `npm run build` in marketing/frontend.',
            503
        );
    }

    return response()->file($index);
})->where('any', '^(?!api).*$');
