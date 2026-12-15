<?php

namespace App\Domain\Shared;

/** Runs several writes as one unit: all of them are kept, or none. */
interface Transaction
{
    /**
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public function run(callable $work): mixed;
}
