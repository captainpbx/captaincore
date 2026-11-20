<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Database\Retention;

/**
 * Keep-windows for high-growth tables. Off by default - operators enable this
 * under Administration → Maintenance. Detail is dropped first; daily rollups last.
 */
final class RetentionPolicy
{
    public const TABLE = 'settings_retention';

    public function __construct(
        public readonly bool $enabled = false,
        public readonly int $cdrEventsDays = 30,
        public readonly int $cdrRecordsDays = 365,
        public readonly int $cdrReportDailyDays = 1095,
        public readonly int $auditEventsDays = 730,
        public readonly int $loginEventsDays = 90,
        public readonly int $celSourceDays = 14,
        public readonly int $purgeBatchSize = 200,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(?array $row): self
    {
        if ($row === null) {
            return new self();
        }

        return new self(
            self::flag($row['enabled'] ?? 0),
            max(1, (int) ($row['cdr_events_days'] ?? 30)),
            max(1, (int) ($row['cdr_records_days'] ?? 365)),
            max(1, (int) ($row['cdr_report_daily_days'] ?? 1095)),
            max(1, (int) ($row['audit_events_days'] ?? 730)),
            max(1, (int) ($row['auth_login_events_days'] ?? 90)),
            max(1, (int) ($row['cel_source_days'] ?? 14)),
            max(1, min(1000, (int) ($row['purge_batch_size'] ?? 200))),
        );
    }

    /**
     * @return array<string, int|bool>
     */
    public function toArray(): array
    {
        return [
            'enabled' => $this->enabled,
            'cdr_events_days' => $this->cdrEventsDays,
            'cdr_records_days' => $this->cdrRecordsDays,
            'cdr_report_daily_days' => $this->cdrReportDailyDays,
            'audit_events_days' => $this->auditEventsDays,
            'auth_login_events_days' => $this->loginEventsDays,
            'cel_source_days' => $this->celSourceDays,
            'purge_batch_size' => $this->purgeBatchSize,
        ];
    }

    /**
     * @return array<string, int>
     */
    public function persistRow(): array
    {
        $row = $this->toArray();
        $row['enabled'] = $this->enabled ? 1 : 0;

        return $row;
    }

    private static function flag(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === '1';
    }
}
