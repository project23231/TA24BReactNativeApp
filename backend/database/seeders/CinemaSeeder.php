<?php

namespace Database\Seeders;

use App\Models\Cinema;
use Illuminate\Database\Seeder;

class CinemaSeeder extends Seeder
{
    public function run(): void
    {
        $cinemas = require database_path('data/cinemas.php');

        foreach ($cinemas as [$name, $city, $address]) {
            Cinema::updateOrCreate(
                ['name' => $name, 'city' => $city],
                ['address' => $address],
            );
        }
    }
}
