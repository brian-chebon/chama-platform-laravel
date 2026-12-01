<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Local development gets the same fictional data as the public demo (SPEC §25).
     */
    public function run(): void
    {
        $this->call(DemoSeeder::class);
    }
}
