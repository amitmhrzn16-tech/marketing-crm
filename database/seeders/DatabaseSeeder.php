<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Demo sign-ins share one published password, so they never belong on the live site.
        if (app()->isProduction()) {
            return;
        }

        $this->call([DemoSeeder::class]);
    }
}
