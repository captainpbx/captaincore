<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Logging;

use CaptainPbx\CaptainCore\Http\RequestIdSubscriber;
use CaptainPbx\CaptainCore\Importing\Rehearsal;
use CaptainPbx\CaptainCore\Security\AuthSession;
use CaptainPbx\CaptainCore\Tenancy\CurrentTenant;
use Symfony\Component\HttpFoundation\RequestStack;

final class AppLogger
{
    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly AuthSession $session,
        private readonly CurrentTenant $tenant,
        private readonly string $path,
        private readonly ?Rehearsal $rehearsal = null,
    ) {
    }

    /**
     * @param array<string, mixed> $context
     */
    public function info(string $module, string $action, string $message, array $context = []): void
    {
        $this->write('INFO', $module, $action, $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function warning(string $module, string $action, string $message, array $context = []): void
    {
        $this->write('WARNING', $module, $action, $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function error(string $module, string $action, string $message, array $context = []): void
    {
        $this->write('ERROR', $module, $action, $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function write(string $level, string $module, string $action, string $message, array $context): void
    {
        $request = $this->requestStack->getCurrentRequest();
        $requestId = is_string($request?->attributes->get(RequestIdSubscriber::ATTRIBUTE))
            ? (string) $request->attributes->get(RequestIdSubscriber::ATTRIBUTE)
            : null;
        $userId = null;
        try {
            $userId = $this->session->identity()?->id;
        } catch (\Throwable) {
            $userId = null;
        }
        $line = json_encode([
            'timestamp' => gmdate('c'),
            'level' => $level,
            'request_id' => $requestId,
            'user_id' => $userId,
            'tenant_id' => $this->tenant->context()->tenantIdOrNull(),
            'module' => $module,
            'action' => $action,
            'message' => $message,
            'context' => $this->redact($context),
        ] + ($this->rehearsal?->active() ? ['rehearsal' => true] : []), JSON_UNESCAPED_SLASHES);
        if ($line === false) {
            return;
        }
        $dir = dirname($this->path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        @file_put_contents($this->path, $line . "\n", FILE_APPEND | LOCK_EX);
    }

    /**
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    private function redact(array $context): array
    {
        $out = [];
        foreach ($context as $key => $value) {
            $out[$key] = preg_match('/password|secret|token|credential|authorization/i', (string) $key) === 1
                ? '[redacted]'
                : $value;
        }

        return $out;
    }
}
