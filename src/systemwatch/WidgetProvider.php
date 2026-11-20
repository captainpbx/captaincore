<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\SystemWatch;

/**
 * A SystemWatch tile. Feature modules implement this; SystemWatch never imports siblings.
 */
interface WidgetProvider
{
    public function id(): string;

    public function title(): string;

    /**
     * Workspaces that may show this tile. Catalog and pull filter by current TenantContext.
     *
     * @return list<'system'|'tenant'>
     */
    public function workspaces(): array;

    /**
     * @return array{order: int, w: int, h: int}
     */
    public function defaultLayout(): array;

    /**
     * @return array<string, mixed>
     */
    public function data(): array;
}
