<?php

namespace App\Http\Controllers\Alkus;

use App\Http\Controllers\Controller;

class FrontendController extends Controller
{
    public function __invoke()
    {
        $index = public_path('alkus-build/index.html');
        abort_unless(is_file($index), 503);

        return response()->file($index, ['Cache-Control' => 'no-cache']);
    }
}
