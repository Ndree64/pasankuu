<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            InitialAdminSeeder::class,
            InitialCurriculumSeeder::class,
            BadgeSeeder::class,
            SectionOneContentSeeder::class,
        ]);
    }
}
