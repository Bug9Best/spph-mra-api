<?php

namespace App\Infrastructure\Persistence;

use App\Domain\Identity\LoginAttempts;
use App\Domain\Shared\Clock;
use App\Infrastructure\Persistence\Models\LoginAttemptModel;

/** Same counts and table as the legacy app, so a lockout holds whichever app the user signs in to. */
final class DbLoginAttempts implements LoginAttempts
{
    public const MAX_PER_USERNAME = 5;

    public const MAX_PER_IP = 20;

    public const WINDOW_SECONDS = 900;

    public function __construct(private Clock $clock) {}

    public function lockedForSeconds(string $username, string $ip): int
    {
        $now = $this->clock->now();
        $since = $now->modify('-'.self::WINDOW_SECONDS.' seconds')->format('Y-m-d H:i:s');
        $last = null;
        foreach ([['username', $username, self::MAX_PER_USERNAME], ['ip', $ip, self::MAX_PER_IP]] as [$column, $value, $max]) {
            $row = LoginAttemptModel::where('success', 0)->where('created_at', '>=', $since)->where($column, $value)
                ->selectRaw('COUNT(*) AS failures, MAX(created_at) AS last_failure')->first();
            if ((int) $row->failures >= $max && ($last === null || $row->last_failure > $last)) {
                $last = $row->last_failure;
            }
        }
        if ($last === null) {
            return 0;
        }
        $unlocksAt = (new \DateTimeImmutable($last, $now->getTimezone()))->getTimestamp() + self::WINDOW_SECONDS;

        return max(1, $unlocksAt - $now->getTimestamp());
    }

    public function record(string $username, string $ip, bool $success): void
    {
        $username = mb_substr($username, 0, 100);
        $now = $this->clock->now();
        LoginAttemptModel::create([
            'username' => $username,
            'ip' => substr($ip, 0, 45),
            'success' => $success ? 1 : 0,
            'created_at' => $now->format('Y-m-d H:i:s'),
        ]);
        if ($success) {
            LoginAttemptModel::where('username', $username)->where('success', 0)->delete();
        }
        LoginAttemptModel::where('created_at', '<', $now->modify('-30 days')->format('Y-m-d H:i:s'))->delete();
    }
}
