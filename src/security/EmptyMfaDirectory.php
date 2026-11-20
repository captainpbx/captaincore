<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Security;

final class EmptyMfaDirectory implements MfaDirectory
{
    public function tenantSummary(string $tenantId): array
    {
        return [
            'mode' => 'off',
            'surfaces' => 'portal',
            'users' => 0,
            'enrolled' => 0,
            'missing' => 0,
        ];
    }

    public function enrolledForIdentities(array $identityIds): array
    {
        $out = [];
        foreach ($identityIds as $id) {
            $out[(string) $id] = false;
        }

        return $out;
    }
}
