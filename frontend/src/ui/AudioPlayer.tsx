import { type CSSProperties, useEffect, useRef, useState } from 'react';
import { axFetch } from '../api';

type SeekRequest = {
  seconds: number;
  /** Change this to seek again, including to the same second. */
  token: number;
};

type Props = {
  src?: string | null;
  /** Lazy-load via credentials fetch (session APIs). */
  fetchUrl?: string;
  durationMs?: number;
  onPlay?: () => void;
  /** Fired when playback reaches the end (not pause). */
  onEnded?: () => void;
  /** Current playback position in seconds. */
  onTime?: (seconds: number) => void;
  /** Seek and start playback. Ignored until `token` changes. */
  seekRequest?: SeekRequest | null;
  className?: string;
};

function fmt(ms: number): string {
  const s = Math.max(0, Math.floor(ms / 1000));
  return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
}

/**
 * Branded inline audio control for voicemail / recordings.
 * Prefer fetchUrl for authenticated same-origin media.
 */
export function AudioPlayer({
  src,
  fetchUrl,
  durationMs = 0,
  onPlay,
  onEnded,
  onTime,
  seekRequest,
  className,
}: Props) {
  const audioRef = useRef<HTMLAudioElement | null>(null);
  const [objectUrl, setObjectUrl] = useState<string | null>(null);
  const [playing, setPlaying] = useState(false);
  const [progress, setProgress] = useState(0);
  const [currentMs, setCurrentMs] = useState(0);
  const [loading, setLoading] = useState(false);
  const [err, setErr] = useState(false);

  useEffect(() => {
    return () => {
      if (objectUrl) URL.revokeObjectURL(objectUrl);
    };
  }, [objectUrl]);

  async function ensureSrc(): Promise<string | null> {
    if (src) return src;
    if (objectUrl) return objectUrl;
    if (!fetchUrl) return null;
    setLoading(true);
    setErr(false);
    try {
      const res = await axFetch(fetchUrl);
      if (!res.ok) throw new Error('fetch_failed');
      const blob = await res.blob();
      const url = URL.createObjectURL(blob);
      setObjectUrl(url);
      setLoading(false);
      return url;
    } catch {
      setLoading(false);
      setErr(true);
      return null;
    }
  }

  async function toggle() {
    const url = await ensureSrc();
    if (!url) return;
    const el = audioRef.current;
    if (!el) return;
    if (el.src !== url) el.src = url;
    if (playing) {
      el.pause();
      setPlaying(false);
      return;
    }
    try {
      await el.play();
      setPlaying(true);
      onPlay?.();
    } catch {
      setErr(true);
    }
  }

  useEffect(() => {
    if (!seekRequest) return;
    let cancelled = false;
    void (async () => {
      const url = await ensureSrc();
      if (cancelled || !url) return;
      const el = audioRef.current;
      if (!el) return;
      if (el.src !== url) el.src = url;
      const go = () => {
        if (cancelled) return;
        const max = Number.isFinite(el.duration) ? el.duration : seekRequest.seconds;
        el.currentTime = Math.min(Math.max(0, seekRequest.seconds), max);
        void el.play().then(() => setPlaying(true)).catch(() => setErr(true));
      };
      if (el.readyState >= 1) go();
      else el.addEventListener('loadedmetadata', go, { once: true });
    })();
    return () => {
      cancelled = true;
    };
    // token is the only signal that a new seek was requested
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [seekRequest?.token]);

  function onSeek(pct: number) {
    const el = audioRef.current;
    if (!el || !el.duration) return;
    el.currentTime = (pct / 100) * el.duration;
    setProgress(pct);
  }

  const extra = className ? ` ${className}` : '';

  return (
    <div className={`ax-audio${playing ? ' is-playing' : ''}${!playing && progress === 0 ? ' is-idle' : ''}${err ? ' is-error' : ''}${extra}`}>
      <audio
        ref={audioRef}
        preload="none"
        onTimeUpdate={() => {
          const el = audioRef.current;
          if (!el || !el.duration) return;
          setCurrentMs(el.currentTime * 1000);
          setProgress((el.currentTime / el.duration) * 100);
          onTime?.(el.currentTime);
        }}
        onEnded={() => {
          setPlaying(false);
          setProgress(0);
          setCurrentMs(0);
          onEnded?.();
        }}
        onPause={() => setPlaying(false)}
        onPlay={() => setPlaying(true)}
      />
      <button
        type="button"
        className="ax-audio__play"
        aria-label={playing ? 'Pause' : 'Play'}
        disabled={loading}
        onClick={() => void toggle()}
      >
        {loading ? (
          <span className="ax-audio__spin" aria-hidden />
        ) : playing ? (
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
      <div className="ax-audio__body">
        <input
          className="ax-audio__seek"
          type="range"
          min={0}
          max={100}
          step={0.1}
          value={progress}
          style={{ '--ax-played': `${progress}%` } as CSSProperties}
          aria-label="Seek"
          onChange={(e) => onSeek(Number(e.target.value))}
        />
        <div className="ax-audio__times">
          {playing || currentMs > 0 ? <span>{fmt(currentMs)}</span> : null}
          {durationMs > 0 ? <span>{fmt(durationMs)}</span> : null}
        </div>
      </div>
      {err ? <span className="ax-audio__err">Unavailable</span> : null}
    </div>
  );
}
