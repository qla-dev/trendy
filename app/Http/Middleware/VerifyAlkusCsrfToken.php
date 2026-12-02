<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;

class VerifyAlkusCsrfToken extends VerifyCsrfToken
{
    protected $addHttpCookie = false;
}
