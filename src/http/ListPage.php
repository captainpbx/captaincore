<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Http;

/**
 * Shared list paging: never scan the whole table to paint one page.
 */
final class ListPage
{
    public const PER_PAGE_DEFAULT = 25;
    public const PER_PAGE_MAX = 100;
    public const OFFSET_CAP = 10000;

    public static function perPage(mixed $raw, int $default = self::PER_PAGE_DEFAULT): int
    {
        return max(1, min(self::PER_PAGE_MAX, (int) ($raw ?? $default)));
    }

    public static function page(mixed $raw): int
    {
        return max(1, (int) ($raw ?? 1));
    }

    /**
     * @return array{page: int, offset: int, capped: bool}
     */
    public static function window(int $page, int $perPage, int $cap = self::OFFSET_CAP): array
    {
        $page = max(1, $page);
        $perPage = max(1, $perPage);
        $offset = ($page - 1) * $perPage;
        if ($offset < $cap) {
            return ['page' => $page, 'offset' => $offset, 'capped' => false];
        }
        $page = intdiv($cap - 1, $perPage) + 1;

        return ['page' => $page, 'offset' => ($page - 1) * $perPage, 'capped' => true];
    }

    /**
     * Caller must SELECT limit+1 rows.
     *
     * @param list<array<string, mixed>> $rows
     * @return array{items: list<array<string, mixed>>, has_more: bool}
     */
    public static function slice(array $rows, int $perPage): array
    {
        $hasMore = count($rows) > $perPage;

        return [
            'items' => $hasMore ? array_slice($rows, 0, $perPage) : $rows,
            'has_more' => $hasMore,
        ];
    }

    public static function flag(mixed $raw): bool
    {
        if (is_bool($raw)) {
            return $raw;
        }
        if (is_int($raw) || is_float($raw)) {
            return (int) $raw === 1;
        }

        return in_array(strtolower(trim((string) $raw)), ['1', 'true', 'yes', 'on'], true);
    }

    /**
     * Exact COUNT only when the caller already paid for it. Page 1 with no extra
     * row is free: total is the page length.
     *
     * @return array{total: int|null, page_count: int|null}
     */
    public static function totals(?int $counted, int $page, int $perPage, int $itemCount, bool $hasMore, bool $capped): array
    {
        if ($counted !== null) {
            $pageCount = max(1, (int) ceil($counted / max(1, $perPage)));

            return ['total' => $counted, 'page_count' => $pageCount];
        }
        if (!$hasMore && $page === 1 && !$capped) {
            return ['total' => $itemCount, 'page_count' => 1];
        }

        return ['total' => null, 'page_count' => null];
    }
}
