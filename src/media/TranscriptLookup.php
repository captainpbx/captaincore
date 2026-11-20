<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Media;

interface TranscriptLookup
{
    /**
     * @return array{
     *   status: string,
     *   text: string|null,
     *   sentiment_overall?: string|null,
     *   summary?: string|null
     * }|null
     */
    public function get(string $tenantId, string $sourceType, string $sourceId): ?array;
}
