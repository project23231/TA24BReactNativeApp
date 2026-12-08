<?php

namespace Database\Seeders;

use App\Models\Cinema;
use App\Models\Hall;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Database\Seeder;

class HallSeeder extends Seeder
{
    public function run(): void
    {
        foreach (Cinema::all() as $cinema) {
            // Seat maps are fixtures, independent of the venue's real halls.
            Hall::factory()
                ->count(3)
                ->for($cinema)
                ->sequence(fn (Sequence $sequence) => ['name' => 'Demo hall '.($sequence->index + 1)])
                ->create();
        }
    }
}
