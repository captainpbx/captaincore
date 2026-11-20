/**
 * Push one job onto BullMQ queue captaincore-jobs.
 * Usage: node enqueue.js '{"run_id":"...","timeout_seconds":600,...}'
 */
import { Queue } from 'bullmq';
import IORedis from 'ioredis';

const payload = JSON.parse(process.argv[2] || '{}');
if (!payload.run_id) {
  console.error('enqueue.js: missing run_id');
  process.exit(1);
}

const redisUrl = process.env.REDIS_URL || 'redis://127.0.0.1:6379';
const connection = new IORedis(redisUrl, { maxRetriesPerRequest: null });
const queue = new Queue('captaincore-jobs', { connection });

try {
  await queue.add('exec', payload, {
    jobId: String(payload.run_id),
    removeOnComplete: { count: 200 },
    removeOnFail: { count: 200 },
  });
} finally {
  await queue.close();
  connection.disconnect();
}
