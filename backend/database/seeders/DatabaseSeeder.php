<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(CatalogueSeeder::class);
        // A sample business for development only. Elsewhere: php artisan db:seed --class=DemoSeeder
        if (app()->environment('local')) {
            $this->call(DemoSeeder::class);
        }
    }
}
