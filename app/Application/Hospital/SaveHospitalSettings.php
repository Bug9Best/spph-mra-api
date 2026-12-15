<?php

namespace App\Application\Hospital;

use App\Domain\Hospital\HospitalSettings;
use App\Domain\Hospital\HospitalSettingsStore;
use App\Domain\Hospital\LogoStorage;

final class SaveHospitalSettings
{
    public function __construct(private HospitalSettingsStore $store, private LogoStorage $logos) {}

    /**
     * @param  array{name: string, address?: ?string, province?: ?string, affiliation?: ?string, size?: ?string, bed_count?: ?int, phone?: ?string}  $fields
     * @param  array{contents: string, extension: string}|null  $logo  a new logo, or null to keep the current one
     */
    public function execute(array $fields, ?array $logo = null): HospitalSettings
    {
        $current = $this->store->get();
        $settings = new HospitalSettings(
            name: trim($fields['name']),
            address: self::text($fields['address'] ?? null),
            province: self::text($fields['province'] ?? null),
            affiliation: self::text($fields['affiliation'] ?? null),
            size: self::text($fields['size'] ?? null),
            bedCount: (int) ($fields['bed_count'] ?? 0),
            phone: self::text($fields['phone'] ?? null),
            logoPath: $logo !== null ? $this->logos->store($logo['contents'], $logo['extension']) : $current->logoPath,
        );
        $this->store->save($settings);

        return $settings;
    }

    private static function text(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
