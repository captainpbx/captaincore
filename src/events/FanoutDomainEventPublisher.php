<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Events;

/**
 * Fan-out to every DomainEventConsumer. One slow/failing consumer must not skip the others:
 * each consumer runs in isolation; if any fail, the first error is rethrown so the AMI bus
 * entry is not XACK'd and can be retried (consumers must stay idempotent).
 */
final class FanoutDomainEventPublisher implements DomainEventPublisher
{
    /** @param iterable<DomainEventConsumer> $consumers */
    public function __construct(
        private readonly iterable $consumers,
    ) {
    }

    public function publish(DomainEvent $event): void
    {
        $first = null;
        foreach ($this->consumers as $consumer) {
            try {
                $consumer->consume($event);
            } catch (\Throwable $e) {
                $first ??= $e;
            }
        }
        if ($first !== null) {
            throw $first;
        }
    }
}
