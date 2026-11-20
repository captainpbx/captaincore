<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\DataPack;

final class DataPackCapability
{
    public const EXPORT = 'export';
    public const IMPORT = 'import';
    public const VERIFY = 'verify';
    public const INCREMENTAL = 'incremental';
    public const TENANT_FILTER = 'tenant_filter';
}
