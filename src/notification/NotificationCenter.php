<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Notification;

/**
 * In-app notification / alert center (Captain Core common).
 * Modules call publish(); users read via API / NotificationBell UI.
 */
final class NotificationCenter
{
    public const TABLE = 'captaincore_notifications';

    public function __construct(
        private readonly \CaptainPbx\CaptainCore\Database\Repository\RecordsFactory $records,
        private readonly \CaptainPbx\CaptainCore\Database\SystemClock $clock,
        private readonly \CaptainPbx\CaptainCore\Mail\Mailer $mailer,
    ) {
    }

    /**
     * @param array<string, mixed> $meta
     * @return array<string, mixed>
     */
    public function publish(
        string $title,
        string $body,
        NotificationSeverity $severity = NotificationSeverity::Info,
        ?string $category = 'system',
        ?string $recipientUserId = null,
        ?string $subjectTenantId = null,
        ?string $sourceModule = null,
        ?string $dedupeKey = null,
        bool $email = false,
        ?string $emailTo = null,
        array $meta = [],
    ): array {
        $table = $this->records->system(self::TABLE);

        $metaJson = $meta === [] ? null : json_encode($meta, JSON_THROW_ON_ERROR);

        if ($dedupeKey !== null) {
            $open = null;
            $dismissed = null;
            foreach ($table->where(['dedupe_key' => $dedupeKey]) as $row) {
                if (empty($row['dismissed_at'])) {
                    $open = $row;
                    break;
                }
                $dismissed = $row;
            }
            if ($open !== null) {
                return $open;
            }
            if ($dismissed !== null) {
                $id = (string) $dismissed['id'];
                $table->update($id, [
                    'recipient_user_id' => $recipientUserId,
                    'subject_tenant_id' => $subjectTenantId,
                    'severity' => $severity->value,
                    'category' => $category ?? 'system',
                    'title' => $title,
                    'body' => $body,
                    'source_module' => $sourceModule,
                    'read_at' => null,
                    'dismissed_at' => null,
                    'meta_json' => $metaJson,
                ]);

                return $table->find($id) ?? $dismissed;
            }
        }

        $id = $table->insert([
            'recipient_user_id' => $recipientUserId,
            'subject_tenant_id' => $subjectTenantId,
            'severity' => $severity->value,
            'category' => $category ?? 'system',
            'title' => $title,
            'body' => $body,
            'source_module' => $sourceModule,
            'dedupe_key' => $dedupeKey,
            'read_at' => null,
            'dismissed_at' => null,
            'email_sent_at' => null,
            'meta_json' => $metaJson,
        ]);

        $row = $table->find($id) ?? ['id' => $id];

        if ($email && $emailTo !== null && $emailTo !== '') {
            try {
                $this->mailer->send(
                    to: $emailTo,
                    subject: '[' . strtoupper($severity->value) . '] ' . $title,
                    textBody: $body,
                );
                $sentAt = $this->clock->now()->format('Y-m-d H:i:s');
                $table->update($id, ['email_sent_at' => $sentAt]);
                $row['email_sent_at'] = $sentAt;
            } catch (\Throwable) {
                // Keep in-app notification even if mail fails.
            }
        }

        return $row;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listForUser(?string $userId, int $limit = 50, bool $unreadOnly = false): array
    {
        $limit = max(1, min(200, $limit));
        $rows = $this->records->system(self::TABLE)->filter([], 'created_at', 'DESC', $limit * 4);
        $out = [];
        foreach ($rows as $row) {
            if (!empty($row['dismissed_at'])) {
                continue;
            }
            $recipient = $row['recipient_user_id'] ?? null;
            // Broadcast (null recipient) visible to all; otherwise recipient-only.
            if ($recipient !== null && ($userId === null || $recipient !== $userId)) {
                continue;
            }
            if ($unreadOnly && !empty($row['read_at'])) {
                continue;
            }
            $out[] = $this->withAction($row);
            if (count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }

    public function unreadCount(?string $userId): int
    {
        return count($this->listForUser($userId, 200, true));
    }

    public function unreadCountForWorkspace(?string $userId, ?string $tenantId): int
    {
        return count($this->listForWorkspace($userId, $tenantId, 200, true));
    }

    public function markRead(string $id): void
    {
        $this->records->system(self::TABLE)->update($id, [
            'read_at' => $this->clock->now()->format('Y-m-d H:i:s'),
        ]);
    }

    public function dismiss(string $id): void
    {
        $this->records->system(self::TABLE)->update($id, [
            'dismissed_at' => $this->clock->now()->format('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Clears every open notification the person sees. Shared ones are gone for everyone, so an
     * organization's staff clear only their own organization's, never platform ones.
     */
    public function dismissAll(string $userId, ?string $tenantId, bool $platformAdmin): int
    {
        $n = 0;
        do {
            $before = $n;
            foreach ($this->listForUser($userId, 200) as $row) {
                $own = ($row['recipient_user_id'] ?? null) === $userId
                    || ($tenantId !== null && $tenantId !== '' && ($row['subject_tenant_id'] ?? null) === $tenantId);
                if ($platformAdmin || $own) {
                    $this->dismiss((string) $row['id']);
                    ++$n;
                }
            }
        } while ($n > $before);

        return $n;
    }

    /** Clear open notifications that share a dedupe key (e.g. when AMI recovers). */
    public function dismissByDedupeKey(string $dedupeKey): int
    {
        $dedupeKey = trim($dedupeKey);
        if ($dedupeKey === '') {
            return 0;
        }
        $n = 0;
        $table = $this->records->system(self::TABLE);
        foreach ($table->where(['dedupe_key' => $dedupeKey]) as $row) {
            if (!empty($row['dismissed_at'])) {
                continue;
            }
            $table->update((string) $row['id'], [
                'dismissed_at' => $this->clock->now()->format('Y-m-d H:i:s'),
            ]);
            ++$n;
        }

        return $n;
    }

    /**
     * Recent actionable alerts for dashboard (broadcast + user-scoped).
     *
     * @return list<array<string, mixed>>
     */
    public function recentAlerts(?string $userId, int $limit = 8): array
    {
        return $this->recentFrom($this->listForUser($userId, $limit * 2, false), $limit);
    }

    /**
     * SYSTEM workspace: platform alerts only (no subject_tenant_id).
     * Tenant workspace: that tenant plus platform-wide alerts.
     *
     * @return list<array<string, mixed>>
     */
    public function listForWorkspace(?string $userId, ?string $tenantId, int $limit = 50, bool $unreadOnly = false): array
    {
        $limit = max(1, min(200, $limit));
        $out = [];
        foreach ($this->listForUser($userId, $limit * 4, $unreadOnly) as $row) {
            if (!$this->visibleInWorkspace($row, $tenantId)) {
                continue;
            }
            $out[] = $row;
            if (count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function recentAlertsForWorkspace(?string $userId, ?string $tenantId, int $limit = 8): array
    {
        return $this->recentFrom($this->listForWorkspace($userId, $tenantId, $limit * 2, false), $limit);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function visibleInWorkspace(array $row, ?string $tenantId): bool
    {
        $subject = $row['subject_tenant_id'] ?? null;
        $subject = is_string($subject) && $subject !== '' ? $subject : null;
        if ($tenantId === null || $tenantId === '') {
            return $subject === null;
        }

        return $subject === null || $subject === $tenantId;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function recentFrom(array $rows, int $limit): array
    {
        $out = [];
        foreach ($rows as $row) {
            $sev = (string) ($row['severity'] ?? 'info');
            if ($sev === 'info' && !empty($row['read_at'])) {
                continue;
            }
            $out[] = $row;
            if (count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function withAction(array $row): array
    {
        $meta = [];
        $raw = $row['meta_json'] ?? null;
        if (is_string($raw) && $raw !== '') {
            try {
                $decoded = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
                $meta = is_array($decoded) ? $decoded : [];
            } catch (\JsonException) {
                $meta = [];
            }
        } elseif (is_array($raw)) {
            $meta = $raw;
        }
        $href = self::safeAppPath($meta['href'] ?? null);
        if ($href !== null) {
            $row['href'] = $href;
        }
        $action = $meta['action'] ?? null;
        if (is_string($action)) {
            $label = trim($action);
            if ($label !== '') {
                $row['action'] = $label;
            }
        }

        return $row;
    }

    public static function safeAppPath(mixed $href): ?string
    {
        if (!is_string($href)) {
            return null;
        }
        $href = trim($href);
        if ($href === '' || !str_starts_with($href, '/') || str_starts_with($href, '//') || str_contains($href, ':')) {
            return null;
        }

        return $href;
    }
}
