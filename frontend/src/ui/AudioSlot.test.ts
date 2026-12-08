import { beforeEach, describe, expect, it, vi } from 'vitest';

const calls: { method: string; url: string; body?: unknown }[] = [];
let prompts: Record<string, unknown>[] = [];

vi.mock('../api', () => ({
  api: vi.fn(async (method: string, url: string, body?: unknown) => {
    calls.push({ method, url, body });
    if (method === 'GET') {
      return { ok: true, data: { prompts } };
    }
    return { ok: true, data: { prompt: { id: 'NEW', name: (body as { name: string }).name } } };
  }),
  formatApiError: (_d: unknown, f: string) => f,
  postMultipart: vi.fn(),
}));

const { ttsPrompt } = await import('./AudioSlot');

describe('ttsPrompt', () => {
  beforeEach(() => {
    calls.length = 0;
    prompts = [];
  });

  it('reuses the prompt this slot made for the same words', async () => {
    prompts = [{ id: 'OLD', name: 'Reminder', source: 'tts', status: 'ready', tts_text: 'Hello there' }];
    expect(await ttsPrompt('Reminder', 'Hello there', '')).toEqual({ id: 'OLD', name: 'Reminder' });
    expect(calls.some((c) => c.method !== 'GET')).toBe(false);
  });

  it('never overwrites a prompt and picks the next free name', async () => {
    prompts = [
      { id: 'REC', name: 'Reminder', source: 'upload', status: 'ready', tts_text: null },
      { id: 'T2', name: 'reminder 2', source: 'tts', status: 'ready', tts_text: 'Other words' },
    ];
    const made = await ttsPrompt('Reminder', 'Hello there', '');
    expect(made).toEqual({ id: 'NEW', name: 'Reminder 3' });
    expect(calls.filter((c) => c.method === 'PATCH')).toHaveLength(0);
    expect(calls.find((c) => c.method === 'POST')?.url).toBe('/api/v1/prompts/tts');
  });

  it('keeps voices apart by name', async () => {
    prompts = [{ id: 'OLD', name: 'Reminder', source: 'tts', status: 'ready', tts_text: 'Hello there' }];
    expect((await ttsPrompt('Reminder', 'Hello there', 'en-GB-1')).name).toBe('Reminder (en-GB-1)');
  });
});
