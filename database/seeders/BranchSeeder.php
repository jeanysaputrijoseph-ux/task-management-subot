<?php

namespace Database\Seeders;

use App\Models\Branch;
use Illuminate\Database\Seeder;

class BranchSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['Tasikmalaya', 'Bogor', 'Sukabumi'] as $name) {
            Branch::query()->firstOrCreate(['name' => $name]);
        }
    }
}
