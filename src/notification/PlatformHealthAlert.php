<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Notification;

/**
 * Appliance-wide health probe that publishes / clears NotificationCenter rows.
 * Feature modules implement this; Core never imports a module class.
 * HealthService and SystemWatch collect run every tagged implementer.
 */
interface PlatformHealthAlert
{
    public function sync(): void;
}
