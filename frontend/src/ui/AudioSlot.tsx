import { useEffect, useRef, useState, type ReactNode } from 'react';
import { api, formatApiError, postMultipart } from '../api';
import { useT } from '../i18n';
import { Alert } from './Alert';
import { AudioPlayer } from './AudioPlayer';
import { Button } from './Button';
import { Field, Fields } from './Field';
import { MediaAuthorStudio, type MediaAuthorSaveResult } from './MediaAuthorStudio';
import { Modal } from './Modal';

export type PromptOption = { id: string; name: string; stream_url: string };

/*
 * The organization's prompt library (Sounds → Prompts), shared by every audio slot on the page so a
 * recording made in one slot can be picked in the others straight away.
 */
let library: PromptOption[] = [];
const listeners = new Set<(list: PromptOption[]) => void>();

export function seedPromptLibrary(list: PromptOption[]): void {
  library = [...list].sort((a, b) => a.name.localeCompare(b.name));
  listeners.forEach((l) => l(library));
}

function usePromptLibrary(): PromptOption[] {
  const [list, setList] = useState(library);
  useEffect(() => {
    listeners.add(setList);
    setList(library);
    return () => {
      listeners.delete(setList);
    };
  }, []);
  return list;
}

type Props = {
  name: string;
  label: string;
  help: string;
  /** Text Captain AI reads when no recording is chosen. */
  text: string;
  onText: (text: string) => void;
  /** Recording from the prompt library; when set it plays instead of the text. */
  promptId: string | null | undefined;
  onPrompt: (id: string | null) => void;
  aiAvailable: boolean;
  canRecord: boolean;
  /** Name for a new recording in the prompt library. */
  defaultName: string;
  /** Details that can be inserted into the text, e.g. first_name. */
  chips?: readonly string[];
  multiline?: boolean;
  maxLength?: number;
  placeholder?: string;
  required?: boolean;
  voice?: string;
  language?: string;
  /** Shown under the player when a recording is chosen (e.g. "say the date and time after"). */
  recordingExtra?: ReactNode;
  /** Set up for the first time: the button says "Add audio" until this part is saved once. */
  fresh?: boolean;
  /** POST {text, voice, language} → {text, url}: lets the person hear Captain AI before saving. */
  speakUrl?: string;
};

/**
 * One spoken part of a call (shared by modules that play audio to callers). "Add audio" / "Edit audio"
 * opens one dialog where the part is read by Captain AI, recorded with the microphone, uploaded, or
 * picked from the saved recordings (Sounds → Prompts).
 */
export function AudioSlot(p: Props) {
  const t = useT('captaincore');
  const list = usePromptLibrary();
  const [open, setOpen] = useState(false);
  const [saved, setSaved] = useState(false);
  const current = list.find((x) => x.id === p.promptId);
  const recorded = !!p.promptId;
  const hasAudio = recorded || p.text.trim() !== '';
  const add = !hasAudio || (p.fresh && !saved);

  return (
    <div className="ax-aslot">
      <div className="ax-aslot__head">
        <strong>
          {p.label}
          {p.required ? ' *' : ''}
        </strong>
      </div>
      <div className="ax-aslot__row">
        <div className="ax-aslot__body">
          {recorded ? (
            <>
              <span>{current?.name ?? t('audio_slot.audio.recording_missing')}</span>
              {current ? <AudioPlayer fetchUrl={current.stream_url} /> : null}
              {p.recordingExtra}
            </>
          ) : p.text.trim() !== '' ? (
            <span className="ax-aslot__text">“{p.text}”</span>
          ) : (
            <span className="ax-aslot-muted">{p.required ? t('audio_slot.audio.not_set_required') : t('audio_slot.audio.not_set')}</span>
          )}
          {!recorded && p.text.trim() !== '' && !p.aiAvailable ? <span className="ax-aslot__warn">{t('audio_slot.audio.ai_missing')}</span> : null}
          <span className="ax-aslot-muted">{p.help}</span>
        </div>
        <Button type="button" variant={add ? 'primary' : 'secondary'} onClick={() => setOpen(true)}>
          {add ? t('audio_slot.audio.add') : t('audio_slot.audio.edit')}
        </Button>
      </div>
      {open ? (
        <AudioDialog
          {...p}
          onText={(text) => {
            setSaved(true);
            p.onText(text);
          }}
          onPrompt={(id) => {
            setSaved(true);
            p.onPrompt(id);
          }}
          onClose={() => setOpen(false)}
        />
      ) : null}
    </div>
  );
}

function TextEditor(p: Props & { autoFocus?: boolean; value?: string; onValue?: (v: string) => void }) {
  const t = useT('captaincore');
  const ref = useRef<HTMLTextAreaElement & HTMLInputElement>(null);
  const value = p.value ?? p.text;
  const setValue = p.onValue ?? p.onText;

  function insert(name: string): void {
    const el = ref.current;
    const token = `{${name}}`;
    const at = el?.selectionStart ?? value.length;
    const end = el?.selectionEnd ?? value.length;
    setValue(value.slice(0, at) + token + value.slice(end));
    window.setTimeout(() => {
      el?.focus();
      el?.setSelectionRange(at + token.length, at + token.length);
    }, 0);
  }

  return (
    <>
      <Fields>
        <Field name={p.name} label={t('audio_slot.audio.ai_reads')} help={t('audio_slot.help.audio_text')}>
          {p.multiline ? (
            <textarea
              ref={ref}
              className="ax-aslot-textarea"
              value={value}
              maxLength={p.maxLength ?? 700}
              placeholder={p.placeholder}
              autoFocus={p.autoFocus}
              onChange={(e) => setValue(e.target.value)}
            />
          ) : (
            <input
              ref={ref}
              value={value}
              maxLength={p.maxLength ?? 300}
              placeholder={p.placeholder}
              autoFocus={p.autoFocus}
              onChange={(e) => setValue(e.target.value)}
            />
          )}
        </Field>
      </Fields>
      {p.chips?.length ? (
        <div className="ax-aslot-chips" aria-label={t('audio_slot.field.variables')}>
          {p.chips.map((c) => (
            <button key={c} type="button" onClick={() => insert(c)} title={t('audio_slot.help.chip')}>
              {`{${c}}`}
            </button>
          ))}
        </div>
      ) : null}
    </>
  );
}

/** Captain AI | Record | Upload, plus "use a saved recording", in one dialog. */
type TtsPrompt = { id: string; name: string };

/*
 * Speech for a slot is stored as a Sounds prompt. Never overwrite an existing prompt: it may be a
 * recording picked from the library and used elsewhere. Reuse the one this slot made earlier for the
 * same words and voice (same name, same text), otherwise add "<name> 2", "<name> 3", ...
 */
export async function ttsPrompt(base: string, text: string, voice: string): Promise<TtsPrompt> {
  const name = (voice ? `${base} (${voice})` : base).slice(0, 120);
  const ours = (n: string) => n === name || (n.startsWith(`${name} `) && /^\d+$/.test(n.slice(name.length + 1)));
  const taken = new Set<string>();
  const res = await api('GET', '/api/v1/prompts');
  if (res.ok) {
    const rows = ((res.data as { prompts?: unknown }).prompts ?? []) as { id?: string; name?: string; source?: string; tts_text?: string | null; status?: string }[];
    for (const row of rows) {
      const n = String(row.name ?? '');
      taken.add(n.toLowerCase());
      if (row.id && ours(n) && row.source === 'tts' && row.status === 'ready' && (row.tts_text ?? '').trim() === text) {
        return { id: row.id, name: n };
      }
    }
  }
  let pick = name;
  for (let i = 2; taken.has(pick.toLowerCase()) && i < 100; i++) {
    pick = `${name} ${i}`;
  }
  const made = await api('POST', '/api/v1/prompts/tts', { name: pick, text, voice });
  const prompt = (made.data as { prompt?: { id?: string; name?: string } }).prompt;
  if (!made.ok || !prompt?.id) {
    throw new Error(made.ok ? '' : formatApiError(made.data, ''));
  }
  return { id: prompt.id, name: prompt.name ?? pick };
}

function AudioDialog(p: Props & { onClose: () => void }) {
  const t = useT('captaincore');
  const list = usePromptLibrary();
  const [text, setText] = useState(p.text);
  const [title, setTitle] = useState(p.defaultName);
  const [saved, setSaved] = useState(p.promptId ?? '');
  const [busy, setBusy] = useState(false);
  const [progress, setProgress] = useState<number | null>(null);
  const [error, setError] = useState('');
  const [sample, setSample] = useState<{ text: string; url: string | null } | null>(null);
  const current = list.find((x) => x.id === p.promptId);

  async function listen(): Promise<void> {
    setError('');
    try {
      if (!p.speakUrl) {
        return;
      }
      const res = await api('POST', p.speakUrl, { text, voice: p.voice ?? '', language: p.language ?? 'en' });
      if (!res.ok) {
        throw new Error(formatApiError(res.data, t('audio_slot.record.failed')));
      }
      setSample(res.data as { text: string; url: string | null });
    } catch (e) {
      setError((e as Error).message);
    }
  }

  async function saveAi(): Promise<void> {
    const trimmed = text.trim();
    if (trimmed === '') {
      throw new Error(t('audio_slot.audio.not_set_required'));
    }
    p.onText(trimmed);
    // Placeholders are filled on each call; a stored clip would freeze the Listen sample.
    const liveFill = /\{[a-z][a-z0-9_]{0,31}\}/.test(trimmed);
    if (liveFill || trimmed.length > 500 || !p.aiAvailable) {
      p.onPrompt(null);
      p.onClose();
      return;
    }
    setBusy(true);
    try {
      const prompt = await ttsPrompt(title.trim() || p.defaultName, trimmed, p.voice ?? '');
      seedPromptLibrary([
        ...library.filter((x) => x.id !== prompt.id),
        { id: prompt.id, name: prompt.name, stream_url: `/api/v1/prompts/${prompt.id}/stream` },
      ]);
      p.onPrompt(prompt.id);
      p.onClose();
    } catch (e) {
      throw new Error(e instanceof Error && e.message ? e.message : t('prompt_picker.tts_failed'));
    } finally {
      setBusy(false);
    }
  }

  async function saveFile(result: MediaAuthorSaveResult): Promise<void> {
    if (!result.file) {
      // No new audio, but a saved recording was picked from the list.
      if (saved && saved !== p.promptId) {
        p.onPrompt(saved);
        p.onClose();
        return;
      }
      throw new Error(t('audio_slot.record.need_audio'));
    }
    setBusy(true);
    setProgress(0);
    try {
      const fd = new FormData();
      fd.set('name', title.trim() || p.defaultName);
      fd.set('description', text);
      fd.set('source', result.source);
      fd.set('file', result.file);
      const body = await postMultipart('/api/v1/prompts', fd, setProgress);
      const prompt = body.prompt as { id?: string; name?: string } | undefined;
      if (!prompt?.id) {
        throw new Error(String(body.message ?? t('audio_slot.record.failed')));
      }
      seedPromptLibrary([...library.filter((x) => x.id !== prompt.id), { id: prompt.id, name: prompt.name ?? title, stream_url: `/api/v1/prompts/${prompt.id}/stream` }]);
      p.onPrompt(prompt.id);
      p.onClose();
    } finally {
      setBusy(false);
      setProgress(null);
    }
  }

  const speechContent = (
    <div>
      {!p.aiAvailable ? <Alert tone="warning">{t('audio_slot.audio.ai_missing_dialog')}</Alert> : null}
      <TextEditor {...p} value={text} onValue={setText} autoFocus />
      <div className="ax-aslot-inline">
        <Button type="button" variant="secondary" disabled={!p.speakUrl || !p.aiAvailable || text.trim() === ''} onClick={() => void listen()}>
          {t('audio_slot.action.listen')}
        </Button>
        <span className="ax-aslot-muted">{t('audio_slot.audio.ai_note')}</span>
      </div>
      {sample ? (
        <div className="ax-aslot-clip ax-aslot-gap">
          <span>{sample.text}</span>
          {sample.url ? <AudioPlayer fetchUrl={sample.url} /> : null}
        </div>
      ) : null}
    </div>
  );

  return (
    <Modal title={t('audio_slot.audio.dialog_title', { label: p.label })} hint={t('audio_slot.audio.dialog_hint')} size="lg" onClose={() => !busy && p.onClose()}>
      {error ? <Alert tone="danger">{error}</Alert> : null}
      <MediaAuthorStudio
        className="ax-aslot-dialog"
        filename={`${(title || p.defaultName).replace(/[^a-zA-Z0-9._-]+/g, '_')}.wav`}
        accept=".wav,.mp3,.m4a,.aac,.ogg,.webm,.flac,audio/*"
        existingUrl={current?.stream_url ?? null}
        existingLabel={current?.name}
        busy={busy}
        uploadProgress={progress}
        saveLabel={t('audio_slot.audio.use_recording')}
        disabled={!p.canRecord}
        initialTab={p.promptId ? 'record' : p.aiAvailable ? 'tts' : 'record'}
        speech={{
          label: 'Captain AI',
          content: speechContent,
          saveLabel: t('audio_slot.audio.use_ai'),
          disabled: text.trim() === '',
          onSave: () => saveAi(),
        }}
        onCancel={p.onClose}
        onSave={saveFile}
        header={
          <Fields>
            <Field name={`${p.name}_saved`} label={t('audio_slot.audio.saved')} help={t('audio_slot.help.audio_saved')}>
              <select value={saved} onChange={(e) => setSaved(e.target.value)} disabled={list.length === 0}>
                <option value="">{list.length ? t('audio_slot.audio.saved_pick') : t('audio_slot.audio.saved_none')}</option>
                {list.map((x) => (
                  <option key={x.id} value={x.id}>
                    {x.name}
                  </option>
                ))}
              </select>
            </Field>
            <Field name={`${p.name}_title`} label={t('audio_slot.record.name')} help={t('audio_slot.help.record_name')}>
              <input value={title} maxLength={120} onChange={(e) => setTitle(e.target.value)} disabled={busy} />
            </Field>
          </Fields>
        }
      />
      {!p.canRecord ? <p className="ax-aslot-muted">{t('audio_slot.record.no_permission')}</p> : null}
    </Modal>
  );
}
