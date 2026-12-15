<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Seeds nothing: the API shares the legacy `mra` database, whose rows belong to the running hospital system.
 * Tests build their own rows.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void {}
}
