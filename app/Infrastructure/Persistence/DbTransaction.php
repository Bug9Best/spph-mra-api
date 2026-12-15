<?php

namespace App\Infrastructure\Persistence;

use App\Domain\Shared\Transaction;
use Illuminate\Support\Facades\DB;

final class DbTransaction implements Transaction
{
    public function run(callable $work): mixed
    {
        return DB::transaction($work);
    }
}
