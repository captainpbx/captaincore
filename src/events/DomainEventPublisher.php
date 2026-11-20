<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Events;

/**
 * In-process fan-out of normalized domain events to all DomainEventConsumer modules.
 *
 * Product code (CDR, voicemail, …) and a future developer-events / pub-sub module
 * all subscribe the same way - never by talking to AMI or the spool directly.
 */
interface DomainEventPublisher
{
    public function publish(DomainEvent $event): void;
}
