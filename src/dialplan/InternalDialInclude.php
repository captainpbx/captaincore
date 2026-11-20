<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Dialplan;

/**
 * Lets a module make numbers dialable from a tenant's phones without editing the internal dialing
 * context: each context returned is included ahead of the built-in ones. Return nothing when the
 * module is turned off; the generated dialplan is then exactly what it was without the module.
 */
interface InternalDialInclude
{
    /** @return list<string> Context names to include in tenant-{slug}-from-internal. */
    public function contexts(string $tenantSlug, string $tenantId): array;
}
