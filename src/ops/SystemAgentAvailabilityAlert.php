<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Ops;

use CaptainPbx\CaptainCore\Notification\NotificationCenter;
use CaptainPbx\CaptainCore\Notification\NotificationSeverity;
use CaptainPbx\CaptainCore\Notification\PlatformHealthAlert;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Platform-wide alert when the appliance host helper is down.
 * PHPUnit uses NullSystemAgent; skip publishing in the test environment.
 */
final class SystemAgentAvailabilityAlert implements PlatformHealthAlert
{
    public const DEDUPE_KEY = 'system.agent.unavailable';

    public function __construct(
        private readonly SystemAgent $agent,
        private readonly NotificationCenter $notifications,
        #[Autowire('%kernel.environment%')]
        private readonly string $environment,
    ) {
    }

    public function sync(): void
    {
        if ($this->environment === 'test') {
            return;
        }
        if ($this->agent->available()) {
            $this->notifications->dismissByDedupeKey(self::DEDUPE_KEY);

            return;
        }
        $this->notifications->publish(
            title: 'Host operations unavailable',
            body: 'HTTPS certificates, firewall, network, and timezone cannot be changed until the appliance host helper is running again. Open Captain Bridge, start System agent, then retry. If it stays down, start captain-system-agent from the appliance console.',
            severity: NotificationSeverity::Critical,
            category: 'system',
            recipientUserId: null,
            subjectTenantId: null,
            sourceModule: 'system',
            dedupeKey: self::DEDUPE_KEY,
            meta: [
                'href' => '/captain-system',
                'action' => 'Open Captain Bridge',
            ],
        );
    }
}
