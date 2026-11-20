/**
 * Captain Core BullMQ worker - pulls job messages and execs via Captain.
 * One slow job occupies one worker slot only; scale with systemd replicas.
 * lockDuration must exceed the longest JobType timeout so a long PHP child
 * is not marked stalled and re-run.
 */
import { DelayedError, Worker } from 'bullmq';
import { spawn } from 'node:child_process';
import IORedis from 'ioredis';

const redisUrl = process.env.REDIS_URL || 'redis://127.0.0.1:6379';
const concurrency = Number(process.env.CAPTAINCORE_JOB_CONCURRENCY || 4);
const perTenantMax = Number(process.env.CAPTAINCORE_JOB_PER_TENANT || 3);
const lockDuration = Number(process.env.CAPTAINCORE_JOB_LOCK_MS || 720000);
const captain = process.env.CAPTAIN_BIN || 'captain';
const connection = new IORedis(redisUrl, { maxRetriesPerRequest: null });

/** @type {Map<string, number>} */
const inFlightByTenant = new Map();

function tenantOf(job) {
  return String(job.data?.scope_key || job.data?.tenant_id || 'platform');
}

function runCaptainExec(runId, timeoutSeconds) {
  const timeoutMs = Math.max(1000, Number(timeoutSeconds || 120) * 1000);
  return new Promise((resolve, reject) => {
    const child = spawn(captain, ['jobs:exec', String(runId)], {
      stdio: ['ignore', 'pipe', 'pipe'],
      env: process.env,
    });
    let stderr = '';
    const timer = setTimeout(() => {
      child.kill('SIGKILL');
      reject(new Error(`timeout after ${timeoutSeconds}s`));
    }, timeoutMs);
    child.stderr.on('data', (c) => { stderr += c; });
    child.on('error', (err) => {
      clearTimeout(timer);
      reject(err);
    });
    child.on('close', (code) => {
      clearTimeout(timer);
      if (code === 0) resolve();
      else reject(new Error(stderr || `captain jobs:exec exited ${code}`));
    });
  });
}

const worker = new Worker(
  'captaincore-jobs',
  async (job, token) => {
    const tenant = tenantOf(job);
    const current = inFlightByTenant.get(tenant) || 0;
    if (current >= perTenantMax) {
      await job.moveToDelayed(Date.now() + 2000, token);
      throw new DelayedError();
    }
    inFlightByTenant.set(tenant, current + 1);
    try {
      const runId = job.data?.run_id || job.data?.instance_id;
      if (!runId) throw new Error('missing run_id');
      await runCaptainExec(runId, job.data?.timeout_seconds);
    } finally {
      inFlightByTenant.set(tenant, Math.max(0, (inFlightByTenant.get(tenant) || 1) - 1));
    }
  },
  {
    connection,
    concurrency,
    lockDuration,
    lockRenewTime: Math.min(30000, Math.max(5000, Math.floor(lockDuration / 4))),
    stalledInterval: Math.min(60000, Math.max(5000, Math.floor(lockDuration / 10))),
    maxStalledCount: 1,
  },
);

worker.on('failed', (job, err) => {
  console.error('[captaincore-jobs] failed', job?.id, err.message);
});

console.log(
  `[captaincore-jobs] worker up concurrency=${concurrency} perTenantMax=${perTenantMax} lockMs=${lockDuration}`,
);
