<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Events;

interface DomainEventConsumer
{
    public function consume(DomainEvent $event): void;
}
