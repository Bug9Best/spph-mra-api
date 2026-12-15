<?php

namespace App\Application\Hait;

use App\Application\Shared\NotFoundException;
use App\Domain\Hait\Rules\HaitRule;
use App\Domain\Hait\Rules\HaitRuleParams;
use App\Domain\Hait\Rules\HaitRuleRepository;
use App\Domain\Mra\AuditLog;
use App\Domain\Shared\DomainException;

/** The data-center rules (legacy hait_rules_admin.php, admins only): mode, severity and parameters; the type never changes. */
final class ManageHaitRules
{
    public const MODULE = 'HAIT_RULE';

    public function __construct(
        private HaitRuleRepository $rules,
        private AuditLog $log,
    ) {}

    /** @return list<HaitRule> */
    public function list(): array
    {
        return $this->rules->rules();
    }

    /** Saves the parameters in their checked, normalised form; a change applies from the next run. */
    public function save(int $id, string $mode, string $severity, string $paramsJson, int $actorId): HaitRule
    {
        $rule = $this->rules->findRule($id) ?? throw new NotFoundException('ไม่พบกฎ');
        if (! in_array($mode, HaitRule::MODES, true) || ! in_array($severity, HaitRule::SEVERITIES, true)) {
            throw new DomainException('โหมดหรือระดับความสำคัญไม่ถูกต้อง');
        }
        $v = HaitRuleParams::validate($rule->ruleType, $paramsJson);
        if (! $v['ok']) {
            throw new DomainException(implode(' · ', $v['errors']), 'params_json');
        }
        $json = (string) json_encode($v['params'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->rules->saveRule($id, $mode, $severity, $json);
        $this->log->record(self::MODULE, $id, $actorId, 'update:'.$mode, null, null);

        return $this->rules->findRule($id) ?? $rule;
    }
}
