<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

use CaptainPbx\CaptainCore\Database\Validation\ValidationException;
use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/** Asks every module that reserves dialable numbers whether a number is already taken. */
final class ReservedDialNumbers
{
    /** @param iterable<DialNumberReservation> $sources */
    public function __construct(
        #[AutowireIterator('captain.dial_number_reservation')]
        private readonly iterable $sources = [],
    ) {
    }

    public function ownerOf(TenantContext $context, string $number): ?string
    {
        foreach ($this->sources as $source) {
            $owner = $source->ownerOf($context, $number);
            if ($owner !== null && $owner !== '') {
                return $owner;
            }
        }

        return null;
    }

    /** Throws a field error "Already used by …" when another module answers this number. */
    public function assertFree(TenantContext $context, string $number, string $field): void
    {
        $owner = $this->ownerOf($context, $number);
        if ($owner !== null) {
            throw new ValidationException([$field => ['Already used by ' . $owner]]);
        }
    }
}
