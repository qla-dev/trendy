<?php

namespace App\Services\Alkus;

use Dotenv\Dotenv;

class AlkusEnvironment
{
    public function load(): array
    {
        return Dotenv::createArrayBacked(base_path(), '.envalkus')->load();
    }
}
