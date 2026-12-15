<?php

namespace App\Domain\Hospital;

interface HospitalSettingsStore
{
    public function get(): HospitalSettings;

    public function save(HospitalSettings $settings): void;
}
