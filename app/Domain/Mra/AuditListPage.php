<?php

namespace App\Domain\Mra;

/**
 * One page of an audit list and the count of every row the filter matches.
 *
 * @template TSummary of object
 */
final class AuditListPage
{
    /** @param  list<TSummary>  $items */
    public function __construct(
        public array $items,
        public int $total,
    ) {}
}
