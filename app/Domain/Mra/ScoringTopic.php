<?php

namespace App\Domain\Mra;

/** A criteria group of an audit form, as far as scoring needs it. */
interface ScoringTopic
{
    public int $id { get; }

    public string $name { get; }

    public int $maxCriteria { get; }

    public bool $canBeNa { get; }
}
