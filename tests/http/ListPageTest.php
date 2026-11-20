<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Http;

use CaptainPbx\CaptainCore\Http\ListPage;
use PHPUnit\Framework\TestCase;

final class ListPageTest extends TestCase
{
    public function testSliceDetectsAnotherPageWithoutCounting(): void
    {
        $rows = [['id' => 'a'], ['id' => 'b'], ['id' => 'c']];
        $page = ListPage::slice($rows, 2);
        self::assertTrue($page['has_more']);
        self::assertCount(2, $page['items']);
        self::assertSame('a', $page['items'][0]['id']);
    }

    public function testFirstPageTotalIsFreeWhenNothingFollows(): void
    {
        $totals = ListPage::totals(null, 1, 25, 3, false, false);
        self::assertSame(3, $totals['total']);
        self::assertSame(1, $totals['page_count']);
    }

    public function testDoesNotInventATotalWhenMoreRowsExist(): void
    {
        $totals = ListPage::totals(null, 1, 10, 10, true, false);
        self::assertNull($totals['total']);
        self::assertNull($totals['page_count']);
    }

    public function testOffsetCapStopsDeepPages(): void
    {
        $window = ListPage::window(5000, 25);
        self::assertTrue($window['capped']);
        self::assertLessThan(ListPage::OFFSET_CAP, $window['offset']);
        self::assertSame(400, $window['page']);
    }
}
