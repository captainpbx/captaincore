<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;

/** Adds notes (for example what a voice agent learned) to a call's details. */
interface CallNoteProvider
{
    /**
     * @param list<string> $linkedids
     * @return list<array{id: string, occurred_at: string, type: string, label: string, text: string}>
     */
    public function notes(TenantContext $context, array $linkedids): array;
}
