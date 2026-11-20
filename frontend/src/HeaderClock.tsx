import { useEffect, useState } from 'react';

type Props = {
  timezone: string;
};

function formatNow(timezone: string, now: Date): { time: string; date: string; zone: string } {
  let zoneLabel = timezone;
  try {
    const parts = new Intl.DateTimeFormat('en-GB', {
      timeZone: timezone,
      timeZoneName: 'short',
      hour: '2-digit',
      minute: '2-digit',
      second: '2-digit',
      hour12: false,
      weekday: 'short',
      day: '2-digit',
      month: 'short',
    }).formatToParts(now);
    const get = (type: Intl.DateTimeFormatPartTypes): string =>
      parts.find((p) => p.type === type)?.value ?? '';
    const time = `${get('hour')}:${get('minute')}:${get('second')}`;
    const date = `${get('weekday')} ${get('day')} ${get('month')}`;
    const short = get('timeZoneName');
    if (short) {
      zoneLabel = short;
    }
    return { time, date, zone: zoneLabel };
  } catch {
    return {
      time: now.toISOString().slice(11, 19),
      date: now.toISOString().slice(0, 10),
      zone: timezone,
    };
  }
}

/** Live system clock for the shell header (platform timezone from settings). */
export function HeaderClock({ timezone }: Props) {
  const [now, setNow] = useState(() => new Date());

  useEffect(() => {
    const id = window.setInterval(() => setNow(new Date()), 1000);
    return () => window.clearInterval(id);
  }, []);

  const { time, date, zone } = formatNow(timezone || 'UTC', now);
  const title = `System time (${timezone || 'UTC'})`;

  return (
    <div className="header-clock" title={title} aria-label={title}>
      <span className="header-clock-time">{time}</span>
      <span className="header-clock-meta">
        <span className="header-clock-zone">{zone}</span>
        <span className="header-clock-date">{date}</span>
      </span>
    </div>
  );
}
