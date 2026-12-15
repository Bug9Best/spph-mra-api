<?php

namespace App\Application\Hait;

use App\Domain\Hait\HaitOpdRepository;
use App\Domain\Hait\HaitScope;
use App\Domain\Hait\HaitSettings;
use App\Domain\Hait\Rules\HaitRuleRepository;

/** What the guide (hait/hait_help.php) quotes from the data: both forms' topics, the rule list and the current settings. */
final class HaitHelp
{
    public function __construct(
        private HaitOpdRepository $forms,
        private HaitRuleRepository $rules,
        private HaitSettings $settings,
    ) {}

    /** @return array<string, mixed> */
    public function show(): array
    {
        $topics = fn (HaitScope $scope) => array_map(fn ($t) => ['name' => $t->name, 'min' => $t->minScore, 'max' => $t->maxScore, 'can_na' => $t->canBeNa], $this->forms->topics($scope));
        $setting = fn (string $key, string $default) => $this->settings->raw($key) ?? $default;

        return [
            'opd' => $topics(HaitScope::Opd),
            'ipd' => $topics(HaitScope::Ipd),
            'rules' => array_map(fn ($r) => ['code' => $r->code, 'scope' => $r->scope, 'title' => $r->title, 'mode' => $r->mode], $this->rules->rules()),
            'settings' => [
                'a1_target' => $setting('a1_pass_pct', '80'),
                'icd_target' => $setting('icd_accuracy_target', '90'),
                'pct_default' => $setting('sample_pct_default', '5'),
                'pct_high' => $setting('sample_pct_high_volume', '3'),
                'min_n' => $setting('sample_min_n', '40'),
            ],
        ];
    }
}
