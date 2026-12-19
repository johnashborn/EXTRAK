<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([ReferenceSeeder::class, BoholPlacesSeeder::class]);

        if (config('extrack.demo') || app()->environment('local')) {
            $this->call(DemoSeeder::class);
        }
    }
}
