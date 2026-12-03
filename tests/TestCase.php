<?php

namespace Tests;

use App\Models\Branch;
use App\Models\Division;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function createTestBranch(string $name): Branch
    {
        return Branch::query()->create([
            'name' => $name,
            'code' => 'TEST-'.str_pad((string) ((int) Branch::query()->max('id') + 1), 6, '0', STR_PAD_LEFT),
        ]);
    }

    protected function createTestDivision(Branch $branch, string $name): Division
    {
        return $branch->divisions()->create(['name' => $name]);
    }
}
