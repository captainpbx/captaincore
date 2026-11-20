import { useEffect, useId, useRef, useState, type DragEvent, type ReactNode } from 'react';
import { Button } from './Button';
import { Tabs, TabPanel } from './Tabs';
import { Toggle } from './Toggle';
import {
  ASTERISK_WAV_RATE,
  downsampleMono,
  encodeWavPcm16Mono,
  fmtBytes,
  fmtClock,
} from './wavEncode';

export type MediaAuthorSource = 'upload' | 'record' | 'tts';

export type MediaAuthorTrack = {
  id: string;
  name: string;
  bytes?: number | null;
  url?: string | null;
};

export type MediaAuthorSaveResult = {
  file: File | null;
  source: MediaAuthorSource;
};

type Props = {
  /** Suggested filename for recorded / renamed uploads (.wav). */
  filename?: string;
  accept?: string;
  maxBytes?: number;
  /** Short format guidance under Upload. */
  formatHelp?: string;
  /** Existing audio for edit preview (prompts). */
  existingUrl?: string | null;
  existingLabel?: string;
  /** Optional track library (MOH). */
  tracks?: MediaAuthorTrack[];
  onRemoveTrack?: (id: string) => void | Promise<void>;
  /** Shuffle / random play order (MOH class). */
  shuffle?: boolean;
  onShuffleChange?: (value: boolean) => void;
  requireAudio?: boolean;
  busy?: boolean;
  /** 0–100 while parent uploads; omit when idle. */
  uploadProgress?: number | null;
  saveLabel?: string;
  cancelLabel?: string;
  disabled?: boolean;
  className?: string;
  /** Extra fields above the media tabs (name, etc.). */
  header?: ReactNode;
  /** Which media tab opens first (prompts default to Upload). */
  initialTab?: MediaAuthorSource;
  /**
   * Replaces the placeholder TTS tab with a spoken-text tab (e.g. Captain AI). Save on that tab calls
   * `onSave` here instead of the studio's own onSave, and needs no recorded or uploaded file.
   */
  speech?: { label: string; content: ReactNode; onSave: () => void | Promise<void>; saveLabel?: string; disabled?: boolean };
  onCancel: () => void;
  onSave: (result: MediaAuthorSaveResult) => void | Promise<void>;
};

type RecPhase = 'idle' | 'recording' | 'paused' | 'preview';

const DEFAULT_HELP =
  'Recommended: PCM WAV, 8 kHz, mono, 16-bit. Keep prompts under ~2 minutes (~2 MB). Larger files work but convert slower.';

/**
 * Shared authoring UI for Prompts and Music on Hold:
 * Upload | Record | TTS (or a spoken-text tab passed as `speech`), live meter, preview transport, Save / Cancel.
 */
export function MediaAuthorStudio({
  filename = 'audio.wav',
  accept = '.wav,audio/wav,audio/x-wav',
  maxBytes = 15 * 1024 * 1024,
  formatHelp = DEFAULT_HELP,
  existingUrl = null,
  existingLabel = 'Current audio',
  tracks,
  onRemoveTrack,
  shuffle,
  onShuffleChange,
  requireAudio = false,
  busy = false,
  uploadProgress = null,
  saveLabel = 'Save',
  cancelLabel = 'Cancel',
  disabled = false,
  className,
  header,
  initialTab = 'upload',
  speech,
  onCancel,
  onSave,
}: Props) {
  const uid = useId();
  const [tab, setTab] = useState<MediaAuthorSource>(initialTab);
  const [error, setError] = useState('');
  const [pending, setPending] = useState<File | null>(null);
  const [source, setSource] = useState<MediaAuthorSource>('upload');
  const [previewUrl, setPreviewUrl] = useState<string | null>(null);
  const [dragOver, setDragOver] = useState(false);
  const [localProgress, setLocalProgress] = useState<number | null>(null);

  const [recPhase, setRecPhase] = useState<RecPhase>('idle');
  const [elapsedMs, setElapsedMs] = useState(0);
  const [level, setLevel] = useState(0);
  const [playing, setPlaying] = useState(false);
  const [playPct, setPlayPct] = useState(0);

  const streamRef = useRef<MediaStream | null>(null);
  const ctxRef = useRef<AudioContext | null>(null);
  const processorRef = useRef<ScriptProcessorNode | null>(null);
  const analyserRef = useRef<AnalyserNode | null>(null);
  const chunksRef = useRef<Float32Array[]>([]);
  const inputRateRef = useRef(48000);
  const startedAtRef = useRef(0);
  const accumulatedRef = useRef(0);
  const tickRef = useRef<number | null>(null);
  const rafRef = useRef<number | null>(null);
  const audioRef = useRef<HTMLAudioElement | null>(null);
  const fileInputRef = useRef<HTMLInputElement | null>(null);

  function revokePreview(): void {
    if (previewUrl) URL.revokeObjectURL(previewUrl);
    setPreviewUrl(null);
  }

  function cleanupMic(keepChunks = false): void {
    if (rafRef.current != null) {
      cancelAnimationFrame(rafRef.current);
      rafRef.current = null;
    }
    if (tickRef.current != null) {
      window.clearInterval(tickRef.current);
      tickRef.current = null;
    }
    processorRef.current?.disconnect();
    processorRef.current = null;
    analyserRef.current?.disconnect();
    analyserRef.current = null;
    void ctxRef.current?.close().catch(() => undefined);
    ctxRef.current = null;
    streamRef.current?.getTracks().forEach((t) => t.stop());
    streamRef.current = null;
    if (!keepChunks) {
      chunksRef.current = [];
      accumulatedRef.current = 0;
    }
    setLevel(0);
  }

  useEffect(() => {
    return () => {
      cleanupMic();
      if (previewUrl) URL.revokeObjectURL(previewUrl);
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps -- unmount only
  }, []);

  function setPendingFile(file: File, nextSource: MediaAuthorSource): void {
    revokePreview();
    setPending(file);
    setSource(nextSource);
    setPreviewUrl(URL.createObjectURL(file));
    setPlaying(false);
    setPlayPct(0);
    setError('');
  }

  function clearPending(): void {
    revokePreview();
    setPending(null);
    setPlaying(false);
    setPlayPct(0);
    setLocalProgress(null);
    if (fileInputRef.current) fileInputRef.current.value = '';
  }

  async function ingestFile(file: File, nextSource: MediaAuthorSource): Promise<void> {
    setError('');
    if (file.size > maxBytes) {
      setError(`File is too large (max ${fmtBytes(maxBytes)}).`);
      return;
    }
    const lower = file.name.toLowerCase();
    const allowed =
      /\.(wav|mp3|m4a|aac|ogg|opus|webm|flac|ulaw|alaw)$/i.test(lower) || file.type.startsWith('audio/');
    if (!allowed) {
      setError('Use WAV, MP3, M4A, OGG, WebM, or FLAC.');
      return;
    }
    setLocalProgress(0);
    // Local read progress so the bar moves before the network save.
    await new Promise<void>((resolve, reject) => {
      const reader = new FileReader();
      reader.onprogress = (ev) => {
        if (ev.lengthComputable) setLocalProgress(Math.round((ev.loaded / ev.total) * 100));
      };
      reader.onload = () => {
        setLocalProgress(100);
        resolve();
      };
      reader.onerror = () => reject(new Error('Could not read file'));
      reader.readAsArrayBuffer(file);
    }).catch((err: Error) => {
      setError(err.message);
      setLocalProgress(null);
      return;
    });
    setPendingFile(file, nextSource);
    setTimeout(() => setLocalProgress(null), 400);
  }

  function onDrop(e: DragEvent): void {
    e.preventDefault();
    setDragOver(false);
    const f = e.dataTransfer.files?.[0];
    if (f) void ingestFile(f, 'upload');
  }

  function meterLoop(): void {
    const analyser = analyserRef.current;
    if (!analyser) return;
    const data = new Uint8Array(analyser.fftSize);
    analyser.getByteTimeDomainData(data);
    let sum = 0;
    for (let i = 0; i < data.length; i++) {
      const v = (data[i]! - 128) / 128;
      sum += v * v;
    }
    const rms = Math.sqrt(sum / data.length);
    setLevel(Math.min(1, rms * 3.2));
    rafRef.current = requestAnimationFrame(meterLoop);
  }

  async function startRecording(restart = false): Promise<void> {
    setError('');
    if (restart) {
      cleanupMic();
      clearPending();
      setRecPhase('idle');
    }
    try {
      if (!navigator.mediaDevices?.getUserMedia) {
        throw new Error('This browser cannot access the microphone.');
      }
      const stream = await navigator.mediaDevices.getUserMedia({
        audio: { echoCancellation: true, noiseSuppression: true, channelCount: 1 },
      });
      streamRef.current = stream;
      const Ctx = window.AudioContext || (window as unknown as { webkitAudioContext: typeof AudioContext }).webkitAudioContext;
      const ctx = new Ctx();
      await ctx.resume();
      ctxRef.current = ctx;
      inputRateRef.current = ctx.sampleRate;
      const sourceNode = ctx.createMediaStreamSource(stream);
      const analyser = ctx.createAnalyser();
      analyser.fftSize = 256;
      analyserRef.current = analyser;
      const processor = ctx.createScriptProcessor(4096, 1, 1);
      processorRef.current = processor;
      chunksRef.current = [];
      processor.onaudioprocess = (ev) => {
        if (ctx.state === 'suspended') return;
        chunksRef.current.push(new Float32Array(ev.inputBuffer.getChannelData(0)));
      };
      sourceNode.connect(analyser);
      analyser.connect(processor);
      processor.connect(ctx.destination);
      startedAtRef.current = Date.now();
      accumulatedRef.current = 0;
      setElapsedMs(0);
      tickRef.current = window.setInterval(() => {
        setElapsedMs(accumulatedRef.current + (Date.now() - startedAtRef.current));
      }, 100);
      rafRef.current = requestAnimationFrame(meterLoop);
      setTab('record');
      setRecPhase('recording');
    } catch (err) {
      cleanupMic();
      setError(err instanceof Error ? err.message : 'microphone_denied');
      setRecPhase('idle');
    }
  }

  async function pauseRecording(): Promise<void> {
    if (recPhase !== 'recording' || !ctxRef.current) return;
    accumulatedRef.current += Date.now() - startedAtRef.current;
    await ctxRef.current.suspend();
    if (tickRef.current != null) {
      window.clearInterval(tickRef.current);
      tickRef.current = null;
    }
    setElapsedMs(accumulatedRef.current);
    setRecPhase('paused');
  }

  async function resumeRecording(): Promise<void> {
    if (recPhase !== 'paused' || !ctxRef.current) return;
    await ctxRef.current.resume();
    startedAtRef.current = Date.now();
    tickRef.current = window.setInterval(() => {
      setElapsedMs(accumulatedRef.current + (Date.now() - startedAtRef.current));
    }, 100);
    setRecPhase('recording');
  }

  function stopRecording(): void {
    if (recPhase !== 'recording' && recPhase !== 'paused') return;
    if (recPhase === 'recording') {
      accumulatedRef.current += Date.now() - startedAtRef.current;
    }
    const chunks = chunksRef.current;
    const rate = inputRateRef.current;
    cleanupMic(true);
    let total = 0;
    for (const c of chunks) total += c.length;
    const merged = new Float32Array(total);
    let offset = 0;
    for (const c of chunks) {
      merged.set(c, offset);
      offset += c.length;
    }
    chunksRef.current = [];
    const down = downsampleMono(merged, rate, ASTERISK_WAV_RATE);
    const blob = encodeWavPcm16Mono(down, ASTERISK_WAV_RATE);
    const name = filename.toLowerCase().endsWith('.wav') ? filename : `${filename}.wav`;
    const file = new File([blob], name, { type: 'audio/wav' });
    setPendingFile(file, 'record');
    setElapsedMs(accumulatedRef.current);
    setRecPhase('preview');
  }

  function restartRecording(): void {
    void startRecording(true);
  }

  function togglePreviewPlay(): void {
    const el = audioRef.current;
    if (!el || !previewUrl) return;
    if (playing) {
      el.pause();
      setPlaying(false);
      return;
    }
    void el.play().then(() => setPlaying(true)).catch(() => setError('Playback failed'));
  }

  function seekPreview(pct: number): void {
    const el = audioRef.current;
    if (!el || !el.duration) return;
    el.currentTime = (pct / 100) * el.duration;
  }

  async function handleSave(): Promise<void> {
    setError('');
    if (tab === 'tts' && speech) {
      try {
        await speech.onSave();
      } catch (err) {
        setError(err instanceof Error ? err.message : 'save_failed');
      }
      return;
    }
    if (requireAudio && !pending && !existingUrl) {
      setError('Add audio via Upload or Record before saving.');
      return;
    }
    if (recPhase === 'recording' || recPhase === 'paused') {
      setError('Stop the recording before saving.');
      return;
    }
    try {
      await onSave({ file: pending, source: pending ? source : 'upload' });
    } catch (err) {
      setError(err instanceof Error ? err.message : 'save_failed');
    }
  }

  const progress = uploadProgress ?? localProgress;
  const showTracks = Array.isArray(tracks);
  const extra = className ? ` ${className}` : '';

  return (
    <div className={`ax-media-studio${extra}`}>
      {header ? <div className="ax-media-studio__header">{header}</div> : null}

      {showTracks ? (
        <section className="ax-media-studio__library" aria-label="Tracks in this class">
          <div className="ax-media-studio__library-head">
            <h3 className="ax-media-studio__h">Tracks</h3>
            {onShuffleChange ? (
              <label className="ax-media-studio__shuffle">
                <span>Shuffle playback</span>
                <Toggle checked={Boolean(shuffle)} onChange={onShuffleChange} onLabel="On" offLabel="Off" />
              </label>
            ) : null}
          </div>
          {tracks!.length === 0 ? (
            <p className="ax-media-studio__muted">No tracks yet — add one below, then Save.</p>
          ) : (
            <ul className="ax-media-studio__tracks">
              {tracks!.map((t) => (
                <li key={t.id} className="ax-media-studio__track">
                  <div>
                    <strong>{t.name}</strong>
                    {t.bytes != null ? <span className="ax-media-studio__muted"> · {fmtBytes(t.bytes)}</span> : null}
                  </div>
                  <div className="ax-media-studio__track-actions">
                    {t.url ? <audio controls preload="none" src={t.url} className="ax-media-studio__mini-audio" /> : null}
                    {onRemoveTrack ? (
                      <Button type="button" variant="ghost" disabled={busy || disabled} onClick={() => void onRemoveTrack(t.id)}>
                        Remove
                      </Button>
                    ) : null}
                  </div>
                </li>
              ))}
            </ul>
          )}
        </section>
      ) : null}

      <Tabs
        aria-label="Audio source"
        size="sm"
        tabs={
          speech
            ? [
                { id: 'tts', label: speech.label },
                { id: 'record', label: 'Record' },
                { id: 'upload', label: 'Upload' },
              ]
            : [
                { id: 'upload', label: 'Upload' },
                { id: 'record', label: 'Record' },
                { id: 'tts', label: 'TTS', disabled: true, badge: 'Soon' },
              ]
        }
        current={tab}
        onChange={(id) => setTab(id as MediaAuthorSource)}
      />

      <TabPanel id="upload" current={tab}>
        <div
          className={`ax-media-studio__drop${dragOver ? ' is-over' : ''}${disabled || busy ? ' is-disabled' : ''}`}
          onDragOver={(e) => {
            e.preventDefault();
            setDragOver(true);
          }}
          onDragLeave={() => setDragOver(false)}
          onDrop={onDrop}
        >
          <p className="ax-media-studio__drop-title">Drop audio here, or browse</p>
          <p className="ax-media-studio__help">{formatHelp}</p>
          <div className="ax-media-studio__drop-actions">
            <Button type="button" disabled={disabled || busy} onClick={() => fileInputRef.current?.click()}>
              Choose file
            </Button>
            <input
              ref={fileInputRef}
              id={`${uid}-file`}
              type="file"
              accept={accept}
              hidden
              disabled={disabled || busy}
              onChange={(e) => {
                const f = e.target.files?.[0];
                if (f) void ingestFile(f, 'upload');
              }}
            />
          </div>
        </div>
      </TabPanel>

      <TabPanel id="record" current={tab}>
        <div className="ax-media-studio__recorder">
          <div className={`ax-media-studio__meter${recPhase === 'recording' ? ' is-live' : ''}`} aria-hidden>
            {Array.from({ length: 24 }).map((_, i) => {
              const threshold = (i + 1) / 24;
              const on = level >= threshold * 0.85;
              return <span key={i} className={`ax-media-studio__bar${on ? ' is-on' : ''}`} style={{ animationDelay: `${i * 30}ms` }} />;
            })}
          </div>
          <div className="ax-media-studio__rec-status" aria-live="polite">
            {recPhase === 'idle' ? 'Ready to record' : null}
            {recPhase === 'recording' ? `Recording ${fmtClock(elapsedMs)}` : null}
            {recPhase === 'paused' ? `Paused ${fmtClock(elapsedMs)}` : null}
            {recPhase === 'preview' ? `Take ready · ${fmtClock(elapsedMs)}` : null}
          </div>
          <div className="ax-media-studio__rec-actions">
            {recPhase === 'idle' ? (
              <Button type="button" variant="primary" disabled={disabled || busy} onClick={() => void startRecording()}>
                Start recording
              </Button>
            ) : null}
            {recPhase === 'recording' ? (
              <>
                <Button type="button" onClick={() => void pauseRecording()}>
                  Pause
                </Button>
                <Button type="button" variant="danger" onClick={stopRecording}>
                  Stop
                </Button>
                <Button type="button" variant="ghost" onClick={restartRecording}>
                  Restart
                </Button>
              </>
            ) : null}
            {recPhase === 'paused' ? (
              <>
                <Button type="button" variant="primary" onClick={() => void resumeRecording()}>
                  Resume
                </Button>
                <Button type="button" variant="danger" onClick={stopRecording}>
                  Stop
                </Button>
                <Button type="button" variant="ghost" onClick={restartRecording}>
                  Restart
                </Button>
              </>
            ) : null}
            {recPhase === 'preview' ? (
              <>
                <Button type="button" variant="ghost" onClick={restartRecording}>
                  Record again
                </Button>
              </>
            ) : null}
          </div>
          <p className="ax-media-studio__help">
            Uses your browser microphone. Audio is encoded as 8 kHz mono WAV before save. Allow mic access when prompted.
          </p>
        </div>
      </TabPanel>

      <TabPanel id="tts" current={tab}>
        {speech ? speech.content : <p className="ax-media-studio__muted">Text-to-speech will land in a later release.</p>}
      </TabPanel>

      {tab !== 'tts' && (previewUrl || existingUrl) && recPhase !== 'recording' && recPhase !== 'paused' ? (
        <section className="ax-media-studio__player" aria-label="Preview">
          <div className="ax-media-studio__player-head">
            <strong>{pending ? pending.name : existingLabel}</strong>
            {pending ? <span className="ax-media-studio__muted">{fmtBytes(pending.size)} · {source}</span> : null}
          </div>
          <audio
            ref={audioRef}
            src={previewUrl ?? existingUrl ?? undefined}
            preload="metadata"
            onTimeUpdate={() => {
              const el = audioRef.current;
              if (!el || !el.duration) return;
              setPlayPct((el.currentTime / el.duration) * 100);
            }}
            onEnded={() => {
              setPlaying(false);
              setPlayPct(0);
            }}
            onPause={() => setPlaying(false)}
            onPlay={() => setPlaying(true)}
          />
          <div className="ax-media-studio__transport">
            <button
              type="button"
              className="ax-media-studio__play"
              aria-label={playing ? 'Pause' : 'Play'}
              disabled={!previewUrl && !existingUrl}
              onClick={togglePreviewPlay}
            >
              {playing ? (
                <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden>
                  <rect x="6" y="5" width="4" height="14" rx="1" fill="currentColor" />
                  <rect x="14" y="5" width="4" height="14" rx="1" fill="currentColor" />
                </svg>
              ) : (
                <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden>
                  <path d="M8 5.5v13l11-6.5-11-6.5z" fill="currentColor" />
                </svg>
              )}
            </button>
            <input
              className="ax-media-studio__seek"
              type="range"
              min={0}
              max={100}
              step={0.1}
              value={playPct}
              aria-label="Seek"
              onChange={(e) => {
                const pct = Number(e.target.value);
                setPlayPct(pct);
                seekPreview(pct);
              }}
            />
            {pending ? (
              <Button type="button" variant="ghost" disabled={busy} onClick={clearPending}>
                Clear
              </Button>
            ) : null}
          </div>
        </section>
      ) : null}

      {progress != null ? (
        <div className="ax-media-studio__progress" role="progressbar" aria-valuenow={progress} aria-valuemin={0} aria-valuemax={100}>
          <div className="ax-media-studio__progress-bar" style={{ width: `${Math.max(2, progress)}%` }} />
          <span>{progress < 100 ? `Working… ${progress}%` : 'Ready'}</span>
        </div>
      ) : null}

      {error ? <p className="ax-media-studio__err">{error}</p> : null}

      <div className="ax-media-studio__foot">
        <Button type="button" variant="ghost" disabled={busy} onClick={onCancel}>
          {cancelLabel}
        </Button>
        <Button
          type="button"
          variant="primary"
          disabled={busy || (tab === 'tts' && speech ? !!speech.disabled : disabled)}
          onClick={() => void handleSave()}
        >
          {busy ? 'Saving…' : tab === 'tts' && speech?.saveLabel ? speech.saveLabel : saveLabel}
        </Button>
      </div>
    </div>
  );
}
