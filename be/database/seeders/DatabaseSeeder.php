<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // The admin login is created only when ADMIN_* values are set, so the demo seed still runs without them.
        if (env('ADMIN_EMAIL') && env('ADMIN_NAME') && strlen((string) env('ADMIN_PASSWORD')) >= 8) {
            $this->call(AdminAccountSeeder::class);
        }

        $this->call(FrontOfficeDemoSeeder::class);
        // Five sample records for each Front Office Setup list (rooms, room types, amenities, rates, inclusions).
        $this->call(AdminSetupDemoSeeder::class);
    }
}
