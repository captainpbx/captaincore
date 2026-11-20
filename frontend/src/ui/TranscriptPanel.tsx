import { useEffect, useState } from 'react';
import { api } from '../api';
import { useT } from '../i18n';
import { HelpTip } from './HelpTip';

type Transcript = {
  status: string;
  text: string | null;
  sentiment_overall?: string | null;
  transcript_id?: string | null;
  usage_seconds?: number;
};

type Props = {
  sourceType: string;
  sourceId: string;
  className?: string;
};

export function TranscriptPanel({ sourceType, sourceId, className }: Props) {
  const t = useT('captainai');
  const [data, setData] = useState<Transcript | null | undefined>(undefined);

  useEffect(() => {
    let cancelled = false;
    setData(undefined);
    void (async () => {
      const res = await api(
        'GET',
        `/api/v1/captainai/transcript?source_type=${encodeURIComponent(sourceType)}&source_id=${encodeURIComponent(sourceId)}`,
      );
      if (cancelled) return;
      if (!res.ok) {
        setData(null);
        return;
      }
      setData(((res.data as { transcript?: Transcript | null }).transcript ?? null) as Transcript | null);
    })();
    return () => {
      cancelled = true;
    };
  }, [sourceType, sourceId]);

  if (data === undefined) {
    return <p className={className}>{t('transcript.loading')}</p>;
  }
  if (data === null) {
    return null;
  }
  if (data.status === 'pending' || data.status === 'queued' || data.status === 'processing') {
    return <p className={className}>{t('transcript.pending', { status: data.status })}</p>;
  }
  if (!data.text) {
    return data.status === 'failed' || data.status === 'capped' ? (
      <p className={className}>{t('transcript.unavailable', { status: data.status })}</p>
    ) : null;
  }

  return (
    <div className={className}>
      <div style={{ display: 'flex', gap: '0.5rem', alignItems: 'baseline', marginBottom: '0.35rem' }}>
        <strong>{t('transcript.title')}</strong>
        <HelpTip float label={t('transcript.title')} help={t('help.transcript')} />
        {data.sentiment_overall ? (
          <span className={`cai-chip cai-chip--${data.sentiment_overall}`}>{data.sentiment_overall}</span>
        ) : null}
      </div>
      <p style={{ margin: 0, whiteSpace: 'pre-wrap', lineHeight: 1.45 }}>{data.text}</p>
    </div>
  );
}
