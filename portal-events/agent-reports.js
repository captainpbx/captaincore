/**
 * Final reports of AI calls. A report that cannot be saved now is kept on disk and sent again, so a
 * busy or restarting server loses no call.
 */
import fs from 'node:fs/promises';
import path from 'node:path';

const FIRST_MS = 1000;
const MOST_MS = 60000;
const KEEP_MS = 24 * 3600 * 1000;

export class Reports {
  /** @param send (body) -> true saved, false refused for good; throws when it should be tried again */
  constructor(dir, send, { firstMs = FIRST_MS, mostMs = MOST_MS } = {}) {
    this.dir = dir;
    this.send = send;
    this.firstMs = firstMs;
    this.mostMs = mostMs;
    this.busy = 0; // not yet saved here or there
  }

  file(session) { return path.join(this.dir, `${session}.json`); }

  async deliver(body) {
    this.busy++;
    try {
      await this.send(body);
    } catch {
      await this.keep(body);
      this.again(body, this.firstMs);
    } finally {
      this.busy--;
    }
  }

  async keep(body) {
    try {
      await fs.mkdir(this.dir, { recursive: true, mode: 0o700 });
      await fs.writeFile(this.file(body.session), JSON.stringify({ at: Date.now(), body }), { mode: 0o600 });
    } catch (e) {
      console.error(`agent-bridge: report not kept on disk: ${e.code || e.message}`);
    }
  }

  again(body, wait, since = Date.now()) {
    setTimeout(async () => {
      try {
        await this.send(body);
      } catch {
        if (Date.now() - since < KEEP_MS) {
          this.again(body, Math.min(wait * 2, this.mostMs), since);
          return;
        }
        console.error('agent-bridge: a call report was given up after a day');
      }
      await fs.rm(this.file(body.session), { force: true }).catch(() => {});
    }, wait).unref();
  }

  /** Reports left by the last run. */
  async resume() {
    let names = [];
    try { names = await fs.readdir(this.dir); } catch { return 0; }
    let n = 0;
    for (const name of names.filter((x) => /^[0-9a-f-]{36}\.json$/.test(x))) {
      try {
        const { at, body } = JSON.parse(await fs.readFile(path.join(this.dir, name), 'utf8'));
        this.again(body, this.firstMs + n * 50, at);
        n++;
      } catch {
        await fs.rm(path.join(this.dir, name), { force: true }).catch(() => {});
      }
    }
    return n;
  }
}
