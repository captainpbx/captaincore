import { useEffect, useState } from 'react';
import { api, formatApiError, postMultipart } from '../api';
import { useT } from '../i18n';
import { AudioPlayer } from './AudioPlayer';
import { Button } from './Button';
import { Field, Fields } from './Field';
import { MediaAuthorStudio, type MediaAuthorSaveResult } from './MediaAuthorStudio';
import { Modal } from './Modal';

type PromptOpt = { id: string; name: string; status?: string; stream_url?: string; has_audio?: boolean };
type Voice = { id: string; label: string; language: string };

type Props = {
  value: string;
  onChange: (id: string) => void;
  initialTtsText?: string;
  /** When incremented, open the create studio. */
  openCreateToken?: number;
  help?: string;
  label?: string;
  createLabel?: string;
  previewLabel?: string;
  emptyLabel?: string;
  /** Caller-supplied hint when type-to-speech is off (plain text). */
  unavailableHint?: string;
};

export function PromptPicker({
  value,
  onChange,
  initialTtsText = '',
  openCreateToken = 0,
  help,
  label,
  createLabel,
  previewLabel,
  emptyLabel,
  unavailableHint,
}: Props) {
  const t = useT('captaincore');
  const fieldLabel = label ?? t('prompt_picker.label');
  const create = createLabel ?? t('prompt_picker.create');
  const preview = previewLabel ?? t('prompt_picker.preview');
  const empty = emptyLabel ?? t('prompt_picker.empty');
  const ttsOff = unavailableHint ?? t('prompt_picker.tts_unavailable');
  const [prompts, setPrompts] = useState<PromptOpt[]>([]);
  const [open, setOpen] = useState(false);
  const [name, setName] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [ttsOn, setTtsOn] = useState(false);
  const [voices, setVoices] = useState<Voice[]>([]);
  const [ttsText, setTtsText] = useState(initialTtsText);
  const [voice, setVoice] = useState('');

  async function reload(): Promise<void> {
    const res = await api('GET', '/api/v1/prompts');
    if (!res.ok) {
      throw new Error(formatApiError(res.data, 'load_failed'));
    }
    const list = Array.isArray(res.data.prompts) ? (res.data.prompts as PromptOpt[]) : [];
    setPrompts(list.filter((p) => p.status !== 'error'));
  }

  async function loadTts(): Promise<void> {
    const res = await api('GET', '/api/v1/prompts/tts');
    if (!res.ok) {
      setTtsOn(false);
      return;
    }
    setTtsOn(!!res.data.available);
    const next = Array.isArray(res.data.voices) ? (res.data.voices as Voice[]) : [];
    setVoices(next);
    if (next[0] && voice === '') {
      setVoice(next[0].id);
    }
  }

  useEffect(() => {
    reload().catch(() => undefined);
    loadTts().catch(() => undefined);
  }, []);

  useEffect(() => {
    if (openCreateToken > 0) {
      setName('');
      setTtsText(initialTtsText);
      setOpen(true);
    }
  }, [openCreateToken, initialTtsText]);

  const selected = prompts.find((p) => p.id === value);
  const stream = selected?.stream_url ?? (value ? `/api/v1/prompts/${value}/stream` : '');

  async function saveUpload(result: MediaAuthorSaveResult): Promise<void> {
    const trimmed = name.trim();
    if (!trimmed) {
      throw new Error(t('prompt_picker.name_required'));
    }
    if (!result.file) {
      throw new Error(t('prompt_picker.need_audio'));
    }
    setBusy(true);
    setError('');
    try {
      const fd = new FormData();
      fd.set('name', trimmed);
      fd.set('source', result.source);
      fd.set('file', result.file);
      const body = await postMultipart('/api/v1/prompts', fd);
      const saved = body.prompt as PromptOpt | undefined;
      if (saved && typeof saved.id === 'string') {
        await reload();
        onChange(saved.id);
        setOpen(false);
      }
    } finally {
      setBusy(false);
    }
  }

  async function saveTts(): Promise<void> {
    const trimmed = name.trim();
    if (!trimmed) {
      throw new Error(t('prompt_picker.name_required'));
    }
    setBusy(true);
    setError('');
    try {
      const res = await api('POST', '/api/v1/prompts/tts', {
        name: trimmed,
        text: ttsText,
        voice,
      });
      if (!res.ok) {
        throw new Error(formatApiError(res.data, t('prompt_picker.tts_failed')));
      }
      const saved = res.data.prompt as PromptOpt | undefined;
      if (saved && typeof saved.id === 'string') {
        await reload();
        onChange(saved.id);
        setOpen(false);
      }
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="ax-prompt-picker">
      <Field name="prompt_id" label={fieldLabel} help={help}>
        <div className="ax-prompt-picker__row">
          <select value={value} onChange={(e) => onChange(e.target.value)}>
            <option value="">{empty}</option>
            {prompts.map((p) => (
              <option key={p.id} value={p.id}>
                {p.name}
              </option>
            ))}
          </select>
          {value ? (
            <AudioPlayer fetchUrl={stream} className="ax-prompt-picker__player" />
          ) : (
            <span className="ax-prompt-picker__muted">{preview}</span>
          )}
          <Button type="button" variant="ghost" onClick={() => setOpen(true)}>
            {create}
          </Button>
        </div>
      </Field>
      {error ? <p className="ax-prompt-picker__err">{error}</p> : null}
      {open ? (
        <Modal
          size="lg"
          title={create}
          onClose={() => {
            if (!busy) setOpen(false);
          }}
        >
          <MediaAuthorStudio
            filename={`${(name || 'prompt').replace(/[^a-zA-Z0-9._-]+/g, '_') || 'prompt'}.wav`}
            accept=".wav,.mp3,.m4a,.aac,.ogg,.webm,.flac,audio/*"
            requireAudio
            busy={busy}
            saveLabel={t('prompt_picker.save')}
            initialTab={initialTtsText ? 'tts' : 'upload'}
            onCancel={() => setOpen(false)}
            onSave={(r) => void saveUpload(r).catch((e: Error) => setError(e.message))}
            speech={{
              label: t('prompt_picker.tts'),
              disabled: busy || ttsText.trim() === '' || name.trim() === '',
              onSave: () => saveTts(),
              content: (
                <Fields>
                  {!ttsOn ? <p className="ax-media-studio__muted">{ttsOff}</p> : null}
                  <Field name="tts_name" label={t('prompt_picker.name')} help={t('prompt_picker.help.name')}>
                    <input value={name} onChange={(e) => setName(e.target.value)} disabled={busy} />
                  </Field>
                  <Field name="tts_text" label={t('prompt_picker.text')} help={t('prompt_picker.help.text')}>
                    <textarea
                      rows={4}
                      maxLength={500}
                      value={ttsText}
                      onChange={(e) => setTtsText(e.target.value)}
                      disabled={busy}
                    />
                  </Field>
                  {voices.length > 0 ? (
                    <Field name="tts_voice" label={t('prompt_picker.voice')}>
                      <select value={voice} onChange={(e) => setVoice(e.target.value)} disabled={busy}>
                        {voices.map((v) => (
                          <option key={v.id} value={v.id}>
                            {v.label}
                          </option>
                        ))}
                      </select>
                    </Field>
                  ) : null}
                </Fields>
              ),
            }}
            header={
              <Field name="name" label={t('prompt_picker.name')} help={t('prompt_picker.help.name')}>
                <input value={name} onChange={(e) => setName(e.target.value)} disabled={busy} />
              </Field>
            }
          />
        </Modal>
      ) : null}
    </div>
  );
}
