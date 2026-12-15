<?php

namespace App\Infrastructure\Persistence;

use App\Domain\Hospital\HospitalSettings;
use App\Domain\Hospital\HospitalSettingsStore;
use App\Infrastructure\Persistence\Models\HospitalSettingsModel;

/** Always row id=1; it is created on first read, as the legacy settings page did. */
final class EloquentHospitalSettingsStore implements HospitalSettingsStore
{
    public function get(): HospitalSettings
    {
        if (! HospitalSettingsModel::whereKey(1)->exists()) {
            HospitalSettingsModel::create(['id' => 1]);
        }
        $m = HospitalSettingsModel::findOrFail(1);

        return new HospitalSettings(
            name: (string) ($m->hospital_name ?? ''),
            address: $m->address,
            province: $m->province,
            affiliation: $m->affiliation,
            size: $m->hospital_size,
            bedCount: (int) $m->bed_count,
            phone: $m->phone,
            logoPath: $m->logo_path,
        );
    }

    public function save(HospitalSettings $s): void
    {
        HospitalSettingsModel::updateOrCreate(['id' => 1], [
            'hospital_name' => $s->name,
            'address' => $s->address,
            'province' => $s->province,
            'affiliation' => $s->affiliation,
            'hospital_size' => $s->size,
            'bed_count' => $s->bedCount,
            'phone' => $s->phone,
            'logo_path' => $s->logoPath,
        ]);
    }
}
