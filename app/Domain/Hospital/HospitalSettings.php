<?php

namespace App\Domain\Hospital;

/** The single `hospital_settings` row: shown in the navbar and on report headers. */
final class HospitalSettings
{
    public function __construct(
        public string $name,
        public ?string $address = null,
        public ?string $province = null,
        public ?string $affiliation = null,
        public ?string $size = null,
        public int $bedCount = 0,
        public ?string $phone = null,
        public ?string $logoPath = null,
    ) {}
}
