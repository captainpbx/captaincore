<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Importing;

use CaptainPbx\CaptainCore\Database\Repository\RecordsFactory;
use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;

/** Resolves a deferred destination ref through the import ledger. */
final class DeferredLink
{
    public function __construct(
        private readonly RecordsFactory $factory,
    ) {
    }

    /**
     * @return array{type: string, id: ?string, arg: ?string}|null null when the ref is still missing
     */
    public function resolve(TenantContext $tenant, ImportRefs $refs, string $type, string $ref, string $arg = ''): ?array
    {
        $type = trim($type);
        $ref = trim($ref);
        if ($type === '') {
            return null;
        }
        if ($ref === '') {
            return ['type' => $type, 'id' => null, 'arg' => $arg !== '' ? $arg : null];
        }
        $id = $refs->get($ref);
        if ($id === null || $id === '' || $id === 'pending') {
            return null;
        }
        if ($type === 'voicemail') {
            $box = $this->mailboxForExtension($tenant, $id);
            if ($box === null) {
                return null;
            }
            $id = $box;
        }

        return ['type' => $type, 'id' => $id, 'arg' => $arg !== '' ? $arg : null];
    }

    private function mailboxForExtension(TenantContext $tenant, string $extensionId): ?string
    {
        foreach ($this->factory->tenant('vm_mailboxes', $tenant)->where(['extension_id' => $extensionId]) as $row) {
            if (!empty($row['enabled'])) {
                return (string) $row['id'];
            }
        }

        return null;
    }
}
