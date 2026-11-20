import { useEffect, useRef, useState } from 'react';
import { Button } from './Button';

type Props = {
  /** Suggested download/upload filename (should end in .wav). */
  filename?: string;
  disabled?: boolean;
  onCapture: (file: File) => void | Promise<void>;
  className?: string;
};

const TARGET_RATE = 8000;

function downsample(input: Float32Array, fromRate: number, toRate: number): Float32Array {
  if (fromRate === toRate) return input;
  const ratio = fromRate / toRate;
  const outLen = Math.max(1, Math.floor(input.length / ratio));
  const out = new Float32Array(outLen);
  for (let i = 0; i < outLen; i++) {
    const start = Math.floor(i * ratio);
    const end = Math.min(input.length, Math.floor((i + 1) * ratio));
    let sum = 0;
    let n = 0;
    for (let j = start; j < end; j++) {
      sum += input[j]!;
      n++;
    }
    out[i] = n > 0 ? sum / n : 0;
  }
  return out;
}

function encodeWavPcm16Mono(samples: Float32Array, sampleRate: number): Blob {
  const dataLen = samples.length * 2;
  const buffer = new ArrayBuffer(44 + dataLen);
  const view = new DataView(buffer);
  const writeStr = (offset: number, s: string) => {
    for (let i = 0; i < s.length; i++) view.setUint8(offset + i, s.charCodeAt(i));
  };
  writeStr(0, 'RIFF');
  view.setUint32(4, 36 + dataLen, true);
  writeStr(8, 'WAVE');
  writeStr(12, 'fmt ');
  view.setUint32(16, 16, true);
  view.setUint16(20, 1, true); // PCM
  view.setUint16(22, 1, true); // mono
  view.setUint32(24, sampleRate, true);
  view.setUint32(28, sampleRate * 2, true);
  view.setUint16(32, 2, true);
  view.setUint16(34, 16, true);
  writeStr(36, 'data');
  view.setUint32(40, dataLen, true);
  let offset = 44;
  for (let i = 0; i < samples.length; i++) {
    const s = Math.max(-1, Math.min(1, samples[i]!));
    view.setInt16(offset, s < 0 ? s * 0x8000 : s * 0x7fff, true);
    offset += 2;
  }
  return new Blob([buffer], { type: 'audio/wav' });
}

function fmtMs(ms: number): string {
  const s = Math.floor(ms / 1000);
  return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
}

/**
 * Browser microphone recorder → 8 kHz mono PCM WAV (Asterisk-friendly).
 * Phone feature-code record stays a separate path.
 */
export function BrowserMicRecorder({ filename = 'recording.wav', disabled, onCapture, className }: Props) {
  const [phase, setPhase] = useState<'idle' | 'recording' | 'preview' | 'busy'>('idle');
  const [error, setError] = useState('');
  const [elapsedMs, setElapsedMs] = useState(0);
  const [previewUrl, setPreviewUrl] = useState<string | null>(null);
  const [pendingFile, setPendingFile] = useState<File | null>(null);

  const streamRef = useRef<MediaStream | null>(null);
  const ctxRef = useRef<AudioContext | null>(null);
  const processorRef = useRef<ScriptProcessorNode | null>(null);
  const chunksRef = useRef<Float32Array[]>([]);
  const inputRateRef = useRef(48000);
  const startedAtRef = useRef(0);
  const tickRef = useRef<number | null>(null);

  function cleanupStream(): void {
    processorRef.current?.disconnect();
    processorRef.current = null;
    void ctxRef.current?.close().catch(() => undefined);
    ctxRef.current = null;
    streamRef.current?.getTracks().forEach((t) => t.stop());
    streamRef.current = null;
    if (tickRef.current != null) {
      window.clearInterval(tickRef.current);
      tickRef.current = null;
    }
  }

  useEffect(() => {
    return () => {
      cleanupStream();
      if (previewUrl) URL.revokeObjectURL(previewUrl);
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps -- unmount only
  }, []);

  async function start(): Promise<void> {
    setError('');
    if (previewUrl) {
      URL.revokeObjectURL(previewUrl);
      setPreviewUrl(null);
    }
    setPendingFile(null);
    try {
      if (!navigator.mediaDevices?.getUserMedia) {
        throw new Error('This browser cannot access the microphone.');
      }
      const stream = await navigator.mediaDevices.getUserMedia({
        audio: {
          echoCancellation: true,
          noiseSuppression: true,
          channelCount: 1,
        },
      });
      streamRef.current = stream;
      const Ctx = window.AudioContext || (window as unknown as { webkitAudioContext: typeof AudioContext }).webkitAudioContext;
      const ctx = new Ctx();
      ctxRef.current = ctx;
      inputRateRef.current = ctx.sampleRate;
      const source = ctx.createMediaStreamSource(stream);
      // ScriptProcessor is deprecated but widely available; buffer size 4096 is fine for prompts/MOH.
      const processor = ctx.createScriptProcessor(4096, 1, 1);
      processorRef.current = processor;
      chunksRef.current = [];
      processor.onaudioprocess = (ev) => {
        const input = ev.inputBuffer.getChannelData(0);
        chunksRef.current.push(new Float32Array(input));
      };
      source.connect(processor);
      processor.connect(ctx.destination);
      startedAtRef.current = Date.now();
      setElapsedMs(0);
      tickRef.current = window.setInterval(() => setElapsedMs(Date.now() - startedAtRef.current), 250);
      setPhase('recording');
    } catch (err) {
      cleanupStream();
      setError(err instanceof Error ? err.message : 'microphone_denied');
      setPhase('idle');
    }
  }

  function stop(): void {
    if (phase !== 'recording') return;
    const chunks = chunksRef.current;
    const rate = inputRateRef.current;
    cleanupStream();
    let total = 0;
    for (const c of chunks) total += c.length;
    const merged = new Float32Array(total);
    let offset = 0;
    for (const c of chunks) {
      merged.set(c, offset);
      offset += c.length;
    }
    const down = downsample(merged, rate, TARGET_RATE);
    const blob = encodeWavPcm16Mono(down, TARGET_RATE);
    const name = filename.toLowerCase().endsWith('.wav') ? filename : `${filename}.wav`;
    const file = new File([blob], name, { type: 'audio/wav' });
    const url = URL.createObjectURL(blob);
    setPreviewUrl(url);
    setPendingFile(file);
    setPhase('preview');
  }

  async function useTake(): Promise<void> {
    if (!pendingFile) return;
    setPhase('busy');
    try {
      await onCapture(pendingFile);
      if (previewUrl) URL.revokeObjectURL(previewUrl);
      setPreviewUrl(null);
      setPendingFile(null);
      setElapsedMs(0);
      setPhase('idle');
    } catch (err) {
      setError(err instanceof Error ? err.message : 'save_failed');
      setPhase('preview');
    }
  }

  function discard(): void {
    if (previewUrl) URL.revokeObjectURL(previewUrl);
    setPreviewUrl(null);
    setPendingFile(null);
    setElapsedMs(0);
    setPhase('idle');
  }

  const extra = className ? ` ${className}` : '';

  return (
    <div className={`ax-mic${extra}`}>
      {phase === 'idle' || phase === 'busy' ? (
        <Button type="button" disabled={disabled || phase === 'busy'} onClick={() => void start()}>
          {phase === 'busy' ? 'Saving…' : 'Record with microphone'}
        </Button>
      ) : null}
      {phase === 'recording' ? (
        <div className="ax-mic__row">
          <span className="ax-mic__live" aria-live="polite">
            Recording {fmtMs(elapsedMs)}
          </span>
          <Button type="button" variant="danger" onClick={stop}>
            Stop
          </Button>
        </div>
      ) : null}
      {phase === 'preview' && previewUrl ? (
        <div className="ax-mic__preview">
          <audio controls src={previewUrl} className="ax-mic__audio" />
          <div className="ax-mic__row">
            <Button type="button" variant="ghost" onClick={discard}>
              Discard
            </Button>
            <Button type="button" variant="primary" onClick={() => void useTake()}>
              Use recording
            </Button>
          </div>
        </div>
      ) : null}
      {error ? <p className="ax-mic__err">{error}</p> : null}
    </div>
  );
}
