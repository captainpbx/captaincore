<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Bulk;

/**
 * Module-registered Captain Bulk CSV sheet (tenant tables only).
 */
interface BulkSheetProvider
{
    public function packId(): string;

    public function sheet(): BulkSheet;
}
