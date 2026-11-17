<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Default seeder (`php artisan db:seed`). Deliberately creates NOTHING.
 *
 * The portal needs no default rows, and production must never receive default passwords or
 * active demonstration accounts. Initial setup and optional data are separate, explicit steps:
 *
 *   php artisan portal:create-owner                                 first System Owner (once)
 *   php artisan db:seed --class=DemoSeeder                          local demo accounts only
 *   php artisan db:seed --class=PerformanceSeeder --database=...    *_perf database only
 *
 * (Replaced the Laravel skeleton sample on 17 Nov 2026: it used the removed `name` column.)
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->command?->info('No default data is seeded. Create the first System Owner with: php artisan portal:create-owner');
    }
}
