<?php

namespace App\Infrastructure\Persistence;

use App\Domain\Hait\HaitSettings;
use Illuminate\Support\Facades\DB;

final class DbHaitSettings implements HaitSettings
{
    /** @var array<string, string>|null */
    private ?array $values = null;

    public function enabled(): bool
    {
        return $this->value('hait_enabled', '0') === '1';
    }

    public function passPercent(): float
    {
        return (float) $this->value('a1_pass_pct', '80');
    }

    public function icdTarget(): float
    {
        $v = $this->value('icd_accuracy_target', '90');

        return is_numeric($v) ? (float) $v : 90.0;
    }

    public function sampleMinimum(): int
    {
        return (int) $this->value('sample_min_n', '40');
    }

    public function samplePercents(): array
    {
        return [(float) $this->value('sample_pct_default', '5'), (float) $this->value('sample_pct_high_volume', '3')];
    }

    public function reviewPercent(): float
    {
        $pct = (float) $this->value('review_pct', '10');

        return $pct > 0 && $pct <= 100 ? $pct : 10.0;
    }

    public function raw(string $key): ?string
    {
        $this->load();

        return $this->values[$key] ?? null;
    }

    public function set(string $key, string $value, ?int $userId): void
    {
        DB::table('hait_settings')->updateOrInsert(['setting_key' => $key], ['setting_value' => $value, 'updated_by' => $userId, 'updated_at' => now()]);
        $this->values = null;
    }

    private function load(): void
    {
        $this->values ??= DB::table('hait_settings')->pluck('setting_value', 'setting_key')->map(fn ($v) => (string) $v)->all();
    }

    private function value(string $key, string $default): string
    {
        $this->load();

        return $this->values[$key] ?? $default;
    }
}
