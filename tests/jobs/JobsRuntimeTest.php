<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Jobs;

use CaptainPbx\Tests\Support\ApiTestCase;
use CaptainPbx\CaptainCore\Jobs\DueScanner;
use CaptainPbx\CaptainCore\Jobs\JobExecutor;
use CaptainPbx\CaptainCore\Jobs\JobQueue;
use CaptainPbx\CaptainCore\Jobs\MemoryJobQueue;

final class JobsRuntimeTest extends ApiTestCase
{
    public function testScanEnqueuesAndExecutorRecordsStatus(): void
    {
        $this->createPlatformAdmin();
        $queue = static::getContainer()->get(JobQueue::class);
        self::assertInstanceOf(MemoryJobQueue::class, $queue);
        $queue->clear();

        $scan = static::getContainer()->get(DueScanner::class)->scan();
        self::assertGreaterThanOrEqual(1, $scan['seeded']);
        self::assertGreaterThanOrEqual(1, $scan['enqueued']);
        $jobs = $queue->all();
        self::assertNotEmpty($jobs);
        $purge = null;
        foreach ($jobs as $job) {
            if (($job['type_id'] ?? '') === 'db-purge') {
                $purge = $job;
                break;
            }
        }
        self::assertNotNull($purge);
        self::assertSame('db-purge', $purge['type_id']);
        self::assertArrayHasKey('timeout_seconds', $purge);
        self::assertGreaterThan(0, $purge['timeout_seconds']);

        $message = static::getContainer()->get(JobExecutor::class)->execute($purge['run_id']);
        self::assertStringContainsString('retention_enabled=0', $message);

        $this->login('admin', 'correct-horse-battery');
        $list = $this->api('GET', '/api/v1/jobs');
        self::assertResponseIsSuccessful();
        self::assertNotEmpty($list['schedules'] ?? []);
        $purgeSchedule = null;
        foreach ($list['schedules'] as $row) {
            if (($row['type_id'] ?? '') === 'db-purge') {
                $purgeSchedule = $row;
                break;
            }
        }
        self::assertNotNull($purgeSchedule);
        $last = $purgeSchedule['last_run'] ?? null;
        self::assertIsArray($last);
        self::assertSame('ok', $last['status'] ?? null);

        $second = static::getContainer()->get(JobExecutor::class)->execute($purge['run_id']);
        self::assertStringContainsString('retention_enabled=0', $second);
    }

    public function testSkipIfRunningDoesNotStartASecondHandler(): void
    {
        $this->createPlatformAdmin();
        $queue = static::getContainer()->get(JobQueue::class);
        self::assertInstanceOf(MemoryJobQueue::class, $queue);
        $queue->clear();
        $firstScan = static::getContainer()->get(DueScanner::class)->scan();
        self::assertGreaterThanOrEqual(1, $firstScan['enqueued']);
        $jobs = $queue->all();
        $purge = null;
        foreach ($jobs as $job) {
            if (($job['type_id'] ?? '') === 'db-purge') {
                $purge = $job;
                break;
            }
        }
        self::assertNotNull($purge);

        $repo = static::getContainer()->get(\CaptainPbx\CaptainCore\Jobs\JobRepository::class);
        $repo->mark($purge['run_id'], 'running', null, true, false);
        $schedule = $repo->schedules()->where(['type_id' => 'db-purge'])[0] ?? null;
        self::assertNotNull($schedule);
        $repo->schedules()->update((string) $schedule['id'], [
            'next_run_at' => '2000-01-01 00:00:00.000000',
        ]);

        $queue->clear();
        $again = static::getContainer()->get(DueScanner::class)->scan();
        self::assertSame(0, $again['enqueued']);
        self::assertGreaterThanOrEqual(1, $again['skipped']);
    }
}
