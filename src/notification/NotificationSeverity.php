<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Notification;

/** Severity for in-app alerts / notifications. */
enum NotificationSeverity: string
{
    case Info = 'info';
    case Warning = 'warning';
    case Critical = 'critical';
}
