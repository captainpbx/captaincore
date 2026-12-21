import { type ReactNode, type SVGProps } from 'react';

type IconProps = SVGProps<SVGSVGElement> & { title?: string };

const iconStroke = {
  stroke: 'currentColor',
  strokeWidth: 1.6,
  strokeLinecap: 'round' as const,
  strokeLinejoin: 'round' as const,
};

function Icon({
  title,
  children,
  ...props
}: Omit<IconProps, 'children'> & { children: (stroke: typeof iconStroke) => ReactNode }) {
  return (
    <svg viewBox="0 0 24 24" fill="none" aria-hidden={title ? undefined : true} role={title ? 'img' : 'presentation'} {...props}>
      {title ? <title>{title}</title> : null}
      {children(iconStroke)}
    </svg>
  );
}

export function IconDashboard(props: IconProps) {
  return (
    <Icon {...props}>
      {(stroke) => (
        <>
          <rect x="3.5" y="3.5" width="7" height="7" rx="1.4" {...stroke} />
          <rect x="13.5" y="3.5" width="7" height="7" rx="1.4" {...stroke} />
          <rect x="3.5" y="13.5" width="7" height="7" rx="1.4" {...stroke} />
          <rect x="13.5" y="13.5" width="7" height="7" rx="1.4" {...stroke} />
        </>
      )}
    </Icon>
  );
}

/** Binoculars - Captain Watch / tenant Watch nav. */
export function IconWatch(props: IconProps) {
  return (
    <Icon {...props}>
      {(stroke) => (
        <>
          <path d="M5.2 8.2V5.8c0-.7.5-1.3 1.2-1.3h1.8c.7 0 1.2.6 1.2 1.3v2.4" {...stroke} />
          <path d="M14.6 8.2V5.8c0-.7.5-1.3 1.2-1.3h1.8c.7 0 1.2.6 1.2 1.3v2.4" {...stroke} />
          <path d="M4.5 8.2h5.4v7.5c0 1.4-1.1 2.5-2.5 2.5h-.4c-1.4 0-2.5-1.1-2.5-2.5V8.2Z" {...stroke} />
          <path d="M14.1 8.2h5.4v7.5c0 1.4-1.1 2.5-2.5 2.5h-.4c-1.4 0-2.5-1.1-2.5-2.5V8.2Z" {...stroke} />
          <path d="M9.9 10.8h4.2M9.9 13.4h4.2" {...stroke} />
        </>
      )}
    </Icon>
  );
}

export function IconExtensions(props: IconProps) {
  return (
    <Icon {...props}>
      {(stroke) => (
        <>
          <circle cx="9" cy="8" r="3" {...stroke} />
          <path d="M4.5 19c.6-3 2.6-4.6 4.5-4.6S13 16 13.6 19" {...stroke} />
          <path d="M16 8.5c1.6 0 3 .9 3 2.4 0 1.6-1.4 2.5-3 2.5" {...stroke} />
          <path d="M19.6 7.2c.8-.6 1.4-1.6 1.4-2.6" {...stroke} />
          <path d="M20.8 13.6c.8.5 1.3 1.4 1.3 2.4" {...stroke} />
        </>
      )}
    </Icon>
  );
}

export function IconCalls(props: IconProps) {
  return (
    <Icon {...props}>
      {(stroke) => (
        <path
          d="M8.2 3.8c.6-.6 1.6-.6 2.1 0l1.6 1.6c.5.5.6 1.3.2 1.9l-1 1.4c-.3.4-.2 1 .2 1.3 1.2.9 2.6 2.3 3.5 3.5.3.4.9.5 1.3.2l1.4-1c.6-.4 1.4-.3 1.9.2l1.6 1.6c.6.6.6 1.5 0 2.1l-1.1 1.1c-.7.7-1.8 1-2.8.7-2.4-.7-5.2-2.6-7.6-5-2.4-2.4-4.3-5.2-5-7.6-.3-1 0-2.1.7-2.8l1.1-1.2z"
          {...stroke}
        />
      )}
    </Icon>
  );
}

/** Phone + shield - Calling Policy (who may dial what). */
export function IconCallingPolicy(props: IconProps) {
  return (
    <Icon {...props}>
      {(stroke) => (
        <>
          <path
            d="M6.4 4.2c.5-.5 1.3-.5 1.8 0l1.3 1.3c.4.4.5 1.1.2 1.6l-.8 1.1c-.2.3-.2.8.2 1.1.9.7 2 1.8 2.8 2.8.3.4.8.4 1.1.2l1.1-.8c.5-.3 1.2-.2 1.6.2l1.3 1.3c.5.5.5 1.3 0 1.8l-.9.9c-.6.6-1.5.8-2.3.6-1.8-.5-4-2-5.9-3.9-1.9-1.9-3.4-4.1-3.9-5.9-.2-.8 0-1.7.6-2.3l.9-.9z"
            {...stroke}
          />
          <path d="M15.2 4.2 19.5 6v3.8c0 2.6-1.7 4-4.3 5-2.6-1-4.3-2.4-4.3-5V6l4.3-1.8z" {...stroke} />
          <path d="M14.2 9.1 15.4 10.3l2.2-2.4" {...stroke} />
        </>
      )}
    </Icon>
  );
}

export function IconContacts(props: IconProps) {
  return (
    <Icon {...props}>
      {(stroke) => (
        <>
          <circle cx="10" cy="8" r="3" {...stroke} />
          <path d="M4.6 19c.7-3.2 3-5 5.4-5s4.7 1.8 5.4 5" {...stroke} />
          <path d="M16.5 8.2c2.2.4 3.8 2.2 4.2 4.6" {...stroke} />
          <path d="M16.8 14.2c1.1.4 2 .9 2.7 1.8" {...stroke} />
        </>
      )}
    </Icon>
  );
}

export function IconGroups(props: IconProps) {
  return (
    <Icon {...props}>
      {(stroke) => (
        <>
          <circle cx="9" cy="8.5" r="2.6" {...stroke} />
          <circle cx="15.5" cy="8.5" r="2.6" {...stroke} />
          <path d="M4.8 18.5c.5-2.6 2.2-4 4.2-4s3.7 1.4 4.2 4" {...stroke} />
          <path d="M13.2 18.5c.4-2 1.6-3.4 3.2-3.8 1.7-.4 3.4.7 4 2.6" {...stroke} />
        </>
      )}
    </Icon>
  );
}

export function IconVoicemail(props: IconProps) {
  return (
    <Icon {...props}>
      {(stroke) => (
        <>
          <circle cx="7.5" cy="12" r="3.4" {...stroke} />
          <circle cx="16.5" cy="12" r="3.4" {...stroke} />
          <path d="M10.9 12h2.2" {...stroke} />
        </>
      )}
    </Icon>
  );
}

/** Clock - office / after-hours schedules. */
export function IconBusinessHours(props: IconProps) {
  return (
    <Icon {...props}>
      {(stroke) => (
        <>
          <circle cx="12" cy="12" r="8" {...stroke} />
          <path d="M12 7.5V12l3.2 2" {...stroke} />
        </>
      )}
    </Icon>
  );
}

/** Calendar page with a bell dot - reminders. */
export function IconCalendar(props: IconProps) {
  return (
    <Icon {...props}>
      {(stroke) => (
        <>
          <rect x="4.5" y="6" width="15" height="13" rx="2" {...stroke} />
          <path d="M4.5 10h15M9 4v3.5M15 4v3.5" {...stroke} />
          <path d="M9.5 14.5l1.7 1.7 3.4-3.4" {...stroke} />
        </>
      )}
    </Icon>
  );
}

/** Four tiles - Captain Apps (modules built on top of the phone system). */
export function IconApps(props: IconProps) {
  return (
    <Icon {...props}>
      {(stroke) => (
        <>
          <rect x="4.5" y="4.5" width="6" height="6" rx="1.5" {...stroke} />
          <rect x="13.5" y="4.5" width="6" height="6" rx="1.5" {...stroke} />
          <rect x="4.5" y="13.5" width="6" height="6" rx="1.5" {...stroke} />
          <path d="M16.5 13.5v6M13.5 16.5h6" {...stroke} />
        </>
      )}
    </Icon>
  );
}

/** Beacon light - emergency codes. */
export function IconBeacon(props: IconProps) {
  return (
    <Icon {...props}>
      {(stroke) => (
        <>
          <path d="M7.5 17.5v-4a4.5 4.5 0 0 1 9 0v4" {...stroke} />
          <path d="M5.5 19.5h13M12 4v2M5.6 6.6l1.4 1.4M18.4 6.6L17 8M3.5 12h2M18.5 12h2" {...stroke} />
        </>
      )}
    </Icon>
  );
}

/** Three people - conference room. */
export function IconConference(props: IconProps) {
  return (
    <Icon {...props}>
      {(stroke) => (
        <>
          <circle cx="12" cy="7" r="2.1" {...stroke} />
          <circle cx="6.5" cy="15" r="2.1" {...stroke} />
          <circle cx="17.5" cy="15" r="2.1" {...stroke} />
          <path d="M8.8 16.6 11 9.4M15.2 16.6 13 9.4M8.2 15.6h7.6" {...stroke} />
        </>
      )}
    </Icon>
  );
}

/** Several handsets - ring group / simultaneous ring. */
export function IconRingGroup(props: IconProps) {
  return (
    <Icon {...props}>
      {(stroke) => (
        <>
          <circle cx="8" cy="9" r="2.2" {...stroke} />
          <circle cx="16" cy="9" r="2.2" {...stroke} />
          <circle cx="12" cy="16" r="2.2" {...stroke} />
          <path d="M9.8 10.2 11 14.2M14.2 10.2 13 14.2M10 9h4" {...stroke} />
        </>
      )}
    </Icon>
  );
}

/** Branching keypad - IVR menu tree. */
export function IconIvr(props: IconProps) {
  return (
    <Icon {...props}>
      {(stroke) => (
        <>
          <path d="M12 4.5v4.5" {...stroke} />
          <circle cx="12" cy="4.5" r="1.4" {...stroke} />
          <path d="M12 9H7.5v3.5M12 9h4.5v3.5" {...stroke} />
          <rect x="5.2" y="12.5" width="4.6" height="3.2" rx="1" {...stroke} />
          <rect x="14.2" y="12.5" width="4.6" height="3.2" rx="1" {...stroke} />
          <path d="M7.5 15.7v2.3h9v-2.3" {...stroke} />
          <rect x="9.7" y="18" width="4.6" height="2.2" rx="0.8" {...stroke} />
        </>
      )}
    </Icon>
  );
}

export function IconReports(props: IconProps) {
  return (
    <Icon {...props}>
      {(stroke) => (
        <>
          <path d="M5 19V9" {...stroke} />
          <path d="M10 19V5" {...stroke} />
          <path d="M15 19v-6" {...stroke} />
          <path d="M20 19v-9" {...stroke} />
          <path d="M4.5 13.5 10 8l5 3 5.5-6" {...stroke} />
        </>
      )}
    </Icon>
  );
}

export function IconSettings(props: IconProps) {
  return (
    <Icon {...props}>
      {(stroke) => (
        <>
          <circle cx="12" cy="12" r="3" {...stroke} />
          <path
            d="M12 3.6 13.4 6c.2.4.6.6 1 .6l2.6.1-1.4 2.2c-.2.4-.2.8 0 1.2L17 12.3l-1.4 2.2c-.2.4-.2.8 0 1.2l1.4 2.2-2.6.1c-.4 0-.8.2-1 .6L12 20.4 10.6 18c-.2-.4-.6-.6-1-.6l-2.6-.1 1.4-2.2c.2-.4.2-.8 0-1.2L7 12.3l1.4-2.2c.2-.4.2-.8 0-1.2L7 6.7l2.6-.1c.4 0 .8-.2 1-.6L12 3.6z"
            {...stroke}
          />
        </>
      )}
    </Icon>
  );
}

export function IconUser(props: IconProps) {
  return (
    <Icon {...props}>
      {(stroke) => (
        <>
          <circle cx="12" cy="8" r="3.2" {...stroke} />
          <path d="M5.2 19c.9-3.6 3.4-5.4 6.8-5.4s5.9 1.8 6.8 5.4" {...stroke} />
        </>
      )}
    </Icon>
  );
}

export function IconLock(props: IconProps) {
  return (
    <Icon {...props}>
      {(stroke) => (
        <>
          <rect x="5.5" y="10.5" width="13" height="9.5" rx="2" {...stroke} />
          <path d="M8.5 10.5V8a3.5 3.5 0 0 1 7 0v2.5" {...stroke} />
        </>
      )}
    </Icon>
  );
}

export function IconEye(props: IconProps) {
  return (
    <Icon {...props}>
      {(stroke) => (
        <>
          <path d="M3 12s3.4-6 9-6 9 6 9 6-3.4 6-9 6-9-6-9-6z" {...stroke} />
          <circle cx="12" cy="12" r="2.3" {...stroke} />
        </>
      )}
    </Icon>
  );
}

export function IconEyeOff(props: IconProps) {
  return (
    <Icon {...props}>
      {(stroke) => (
        <>
          <path d="M4 5.5 19.5 21" {...stroke} />
          <path d="M10.2 6.3C10.8 6.1 11.4 6 12 6c5.6 0 9 6 9 6a16 16 0 0 1-3.2 3.8" {...stroke} />
          <path d="M6.6 8.6A16 16 0 0 0 3 12s3.4 6 9 6c1.3 0 2.5-.3 3.6-.8" {...stroke} />
        </>
      )}
    </Icon>
  );
}

export function IconGlobe(props: IconProps) {
  return (
    <Icon {...props}>
      {(stroke) => (
        <>
          <circle cx="12" cy="12" r="8" {...stroke} />
          <path d="M4 12h16M12 4c2.4 2.4 3.6 5.1 3.6 8s-1.2 5.6-3.6 8c-2.4-2.4-3.6-5.1-3.6-8s1.2-5.6 3.6-8z" {...stroke} />
        </>
      )}
    </Icon>
  );
}

export function IconLinkedIn(props: IconProps) {
  return (
    <Icon {...props}>
      {(stroke) => (
        <>
          <rect x="4" y="4" width="16" height="16" rx="3" {...stroke} />
          <path d="M8 10.5V16M8 8v.2M11.5 16v-3.4c0-1.3.9-2.1 2.1-2.1 1.3 0 2.4.8 2.4 2.4V16" {...stroke} />
        </>
      )}
    </Icon>
  );
}

export function IconGitHub(props: IconProps) {
  return (
    <Icon {...props}>
      {(stroke) => (
        <path
          d="M12 4.4c-4.2 0-7.6 3.4-7.6 7.6 0 3.4 2.2 6.2 5.2 7.2.4.1.5-.2.5-.4v-1.4c-2.1.5-2.6-.9-2.6-.9-.3-.9-.8-1.1-.8-1.1-.7-.5.1-.5.1-.5.8.1 1.2.8 1.2.8.7 1.2 1.8.8 2.2.6.1-.5.3-.8.5-1-1.7-.2-3.5-.9-3.5-3.8 0-.8.3-1.5.8-2.1-.1-.2-.4-1 .1-2.1 0 0 .7-.2 2.2.8a7.6 7.6 0 0 1 4 0c1.5-1 2.2-.8 2.2-.8.5 1.1.2 1.9.1 2.1.5.6.8 1.3.8 2.1 0 2.9-1.8 3.6-3.5 3.8.3.3.6.8.6 1.6v2.3c0 .2.1.5.5.4 3-.1 5.2-3.8 5.2-7.2 0-4.2-3.4-7.6-7.6-7.6z"
          {...stroke}
        />
      )}
    </Icon>
  );
}

export function IconYouTube(props: IconProps) {
  return (
    <Icon {...props}>
      {(stroke) => (
        <>
          <rect x="3.2" y="6.5" width="17.6" height="11" rx="3" {...stroke} />
          <path d="M11 10.2v3.6l3.2-1.8-3.2-1.8z" {...stroke} />
        </>
      )}
    </Icon>
  );
}

export function IconTenants(props: IconProps) {
  return (
    <Icon {...props}>
      {(stroke) => (
        <>
          <path d="M4.5 19V8.5L12 4.5l7.5 4V19" {...stroke} />
          <path d="M9 19v-5h6v5" {...stroke} />
        </>
      )}
    </Icon>
  );
}

export function IconDevices(props: IconProps) {
  return (
    <Icon {...props}>
      {(stroke) => (
        <>
          <rect x="6.5" y="3.5" width="11" height="17" rx="2.2" {...stroke} />
          <path d="M10 17.5h4" {...stroke} />
        </>
      )}
    </Icon>
  );
}

export function IconAudit(props: IconProps) {
  return (
    <Icon {...props}>
      {(stroke) => (
        <>
          <path d="M7 4.5h8.5L19 8v11.5H7z" {...stroke} />
          <path d="M15.5 4.5V8H19M9.5 12h6M9.5 15.5h4.5" {...stroke} />
        </>
      )}
    </Icon>
  );
}

export function IconSun(props: IconProps) {
  return (
    <Icon {...props}>
      {(stroke) => (
        <>
          <circle cx="12" cy="12" r="3.4" {...stroke} />
          <path d="M12 3.5v2.2M12 18.3v2.2M3.5 12h2.2M18.3 12h2.2M6.1 6.1l1.6 1.6M16.3 16.3l1.6 1.6M6.1 17.9l1.6-1.6M16.3 7.7l1.6-1.6" {...stroke} />
        </>
      )}
    </Icon>
  );
}

export function IconMoon(props: IconProps) {
  return (
    <Icon {...props}>
      {(stroke) => <path d="M15.2 4.8A7.4 7.4 0 1 0 19.2 15 6.2 6.2 0 0 1 15.2 4.8z" {...stroke} />}
    </Icon>
  );
}

export function IconSystem(props: IconProps) {
  return (
    <Icon {...props}>
      {(stroke) => (
        <>
          <rect x="3.5" y="5" width="17" height="12" rx="2" {...stroke} />
          <path d="M8 20h8M12 17v3" {...stroke} />
        </>
      )}
    </Icon>
  );
}

export function IconCaptain(props: IconProps) {
  return (
    <Icon {...props}>
      {(stroke) => (
        <>
          <circle cx="12" cy="12" r="8" {...stroke} />
          <circle cx="12" cy="12" r="2.2" {...stroke} />
          <path d="M12 4v3M12 17v3M4 12h3M17 12h3M6.2 6.2l2.1 2.1M15.7 15.7l2.1 2.1M17.8 6.2l-2.1 2.1M8.3 15.7l-2.1 2.1" {...stroke} />
        </>
      )}
    </Icon>
  );
}

/** Spark - Captain AI nav category. */
export function IconCaptainAi(props: IconProps) {
  return (
    <Icon {...props}>
      {(stroke) => (
        <>
          <path d="M12 3.5 13.6 9.2 19.5 10.5 13.6 11.8 12 17.5 10.4 11.8 4.5 10.5 10.4 9.2Z" {...stroke} />
          <path d="M18.2 14.5 19 16.8 21.5 17.5 19 18.2 18.2 20.5 17.4 18.2 15 17.5 17.4 16.8Z" {...stroke} />
          <path d="M5.8 14.8 6.4 16.5 8.2 17 6.4 17.5 5.8 19.2 5.2 17.5 3.4 17 5.2 16.5Z" {...stroke} />
        </>
      )}
    </Icon>
  );
}

/** An anvil. */
export function IconForge(props: IconProps) {
  return (
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true" {...props}>
      <path
        d="M8 6h13v2.5a5 5 0 0 1-5 5h-1V16h2.5a1 1 0 0 1 1 1v2h-11v-2a1 1 0 0 1 1-1H11v-2.6C9.2 12.9 8 11.2 8 9.5V6ZM8 8H3a5 5 0 0 0 5 4"
        stroke="currentColor"
        strokeWidth="1.8"
        strokeLinecap="round"
        strokeLinejoin="round"
      />
    </svg>
  );
}

export function IconShield(props: IconProps) {
  return (
    <Icon {...props}>
      {(stroke) => <path d="M12 3.5 19 6.5v6c0 4.4-3 6.8-7 8.5-4-1.7-7-4.1-7-8.5v-6l7-3z" {...stroke} />}
    </Icon>
  );
}

export function IconCloud(props: IconProps) {
  return (
    <Icon {...props}>
      {(stroke) => (
        <path d="M7.5 17.5h9.2c2 0 3.6-1.5 3.6-3.4 0-1.8-1.4-3.3-3.2-3.4-.4-2.4-2.4-4.2-4.9-4.2-2.2 0-4 1.3-4.8 3.2-2 .2-3.6 1.9-3.6 4 0 2.1 1.7 3.8 3.7 3.8z" {...stroke} />
      )}
    </Icon>
  );
}

export function IconHeadset(props: IconProps) {
  return (
    <Icon {...props}>
      {(stroke) => (
        <>
          <path d="M5.5 12.5V11a6.5 6.5 0 0 1 13 0v1.5" {...stroke} />
          <rect x="3.8" y="11.5" width="3.4" height="5.2" rx="1.4" {...stroke} />
          <rect x="16.8" y="11.5" width="3.4" height="5.2" rx="1.4" {...stroke} />
          <path d="M18.5 16.6v1.2c0 1.4-1.2 2.5-2.7 2.5H12" {...stroke} />
        </>
      )}
    </Icon>
  );
}

/** Record disc - call recordings library. */
export function IconRecording(props: IconProps) {
  return (
    <Icon {...props}>
      {(stroke) => (
        <>
          <circle cx="12" cy="12" r="8" {...stroke} />
          <circle cx="12" cy="12" r="2.4" {...stroke} />
          <path d="M12 4v2.2M12 17.8V20M4 12h2.2M17.8 12H20" {...stroke} />
        </>
      )}
    </Icon>
  );
}

/** Speaker - Audio category (prompts / sounds / MOH bucket). */
export function IconAudio(props: IconProps) {
  return (
    <Icon {...props}>
      {(stroke) => (
        <>
          <path d="M4.5 9.5h3.2L12 5.8v12.4L7.7 14.5H4.5z" {...stroke} />
          <path d="M15.2 9.2c1.1.9 1.8 2.2 1.8 3.8s-.7 2.9-1.8 3.8" {...stroke} />
          <path d="M17.8 7c1.8 1.4 2.9 3.5 2.9 6s-1.1 4.6-2.9 6" {...stroke} />
        </>
      )}
    </Icon>
  );
}

/** Music note - Music on Hold (distinct from sounds headset). */
export function IconMoh(props: IconProps) {
  return (
    <Icon {...props}>
      {(stroke) => (
        <>
          <path d="M10 18.5a2.5 2.5 0 1 1-2.5-2.5" {...stroke} />
          <path d="M17.5 16a2.5 2.5 0 1 1-2.5-2.5" {...stroke} />
          <path d="M10 16V5.5l7.5-1.5V13.5" {...stroke} />
        </>
      )}
    </Icon>
  );
}

/** The menu panel with an arrow for what a click does: left closes it, right opens it. */
export function IconPanelMove({ opens, ...props }: IconProps & { opens: boolean }) {
  return (
    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" role="presentation" {...props}>
      <rect x="3" y="4" width="18" height="16" rx="2" stroke="currentColor" strokeWidth="1.6" />
      <path d="M8.5 4v16" stroke="currentColor" strokeWidth="1.6" />
      <path d={opens ? 'M13 8.75 16.25 12 13 15.25' : 'M16.25 8.75 13 12l3.25 3.25'} stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" />
    </svg>
  );
}

export function IconMenu({ closes, ...props }: IconProps & { closes: boolean }) {
  return (
    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" role="presentation" {...props}>
      <path d={closes ? 'M6 6l12 12M18 6 6 18' : 'M4 7h16M4 12h16M4 17h16'} stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" />
    </svg>
  );
}

export function IconNavCollapse({ collapsed, ...props }: IconProps & { collapsed?: boolean }) {
  return (
    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" role="presentation" {...props}>
      <path
        d={collapsed ? 'M10 5l7 7-7 7' : 'M14 5l-7 7 7 7'}
        stroke="currentColor"
        strokeWidth="1.8"
        strokeLinecap="round"
        strokeLinejoin="round"
      />
    </svg>
  );
}

/** Icons that run-time modules choose for their menu paths (see plugins.tsx). */
const pathIcons = new Map<string, (props: IconProps) => ReactNode>();

const namedIcons: Record<string, (props: IconProps) => ReactNode> = {
  apps: IconApps,
  beacon: IconBeacon,
  calendar: IconCalendar,
};

/** A run-time module picks an icon by name for a menu path; unknown names are ignored. */
export function registerPathIcon(path: string, name: string): void {
  const icon = namedIcons[name];
  if (icon) {
    pathIcons.set(path, icon);
  }
}

export function iconForPath(path: string, itemId?: string): (props: IconProps) => ReactNode {
  for (const [prefix, icon] of pathIcons) {
    if (path.startsWith(prefix)) return icon;
  }
  if (
    itemId === 'systemwatch' ||
    path === '/' ||
    path.startsWith('/systemwatch') ||
    path.startsWith('/pulse')
  ) {
    return IconWatch;
  }
  if (path.startsWith('/dashboard')) return IconDashboard;
  if (path.startsWith('/endpointwatch')) return IconDevices;
  if (path.startsWith('/extensions')) return IconExtensions;
  if (path.startsWith('/devices')) return IconDevices;
  if (path.startsWith('/cdr/reports')) return IconReports;
  if (path.startsWith('/ivr-analytics') || path.startsWith('/ivr/reports')) return IconReports;
  if (path.startsWith('/call-analytics') || path.startsWith('/cdr')) return IconCalls;
  if (path.startsWith('/users')) return IconContacts;
  if (path.startsWith('/directory/people')) return IconContacts;
  if (path.startsWith('/directory')) return IconContacts;
  if (path.startsWith('/groups')) return IconGroups;
  if (path.startsWith('/tenants')) return IconTenants;
  if (path.startsWith('/settings')) return IconSettings;
  if (path.startsWith('/captain-system')) return IconCaptain;
  if (path.startsWith('/system/modules')) return IconSettings;
  if (path.startsWith('/certs')) return IconLock;
  if (path.startsWith('/captain-auth') || itemId === 'captain-auth') return IconLock;
  if (path.startsWith('/audit') || path.startsWith('/logs')) return IconAudit;
  if (path.startsWith('/system')) return IconSystem;
  if (path.startsWith('/portal/phone')) return IconHeadset;
  if (path.startsWith('/portal/queues')) return IconGroups;
  if (path.startsWith('/portal/wallboard')) return IconWatch;
  if (path.startsWith('/portal/directory')) return IconContacts;
  if (path.startsWith('/portal/calls')) return IconCalls;
  if (path.startsWith('/portal/voicemail')) return IconVoicemail;
  if (path.startsWith('/portal/conferences')) return IconConference;
  if (path.startsWith('/portal/settings')) return IconSettings;
  if (path.startsWith('/portal')) return IconDashboard;
  if (path.startsWith('/voicemail')) return IconVoicemail;
  if (path.startsWith('/businesshours')) return IconBusinessHours;
  if (path.startsWith('/feature-codes')) return IconIvr;
  if (path.startsWith('/ringgroups')) return IconRingGroup;
  if (path.startsWith('/queues')) return IconRingGroup;
  if (path.startsWith('/queue-analytics') || path.startsWith('/queue-reports')) return IconReports;
  if (path.startsWith('/parking')) return IconCalls;
  if (path.startsWith('/conference-analytics') || path.startsWith('/conferences/report')) return IconReports;
  if (path.startsWith('/conferences')) return IconConference;
  if (path.startsWith('/paging')) return IconHeadset;
  if (path.startsWith('/ivr')) return IconIvr;
  if (path.startsWith('/trunks')) return IconGlobe;
  if (path.startsWith('/recordings')) return IconRecording;
  if (path.startsWith('/moh')) return IconMoh;
  if (path.startsWith('/sounds') || path.startsWith('/prompts')) return IconHeadset;
  if (path.startsWith('/calling-policy-analytics')) return IconReports;
  if (path.startsWith('/reminder-analytics')) return IconReports;
  if (path.startsWith('/captain-remind')) return IconCalendar;
  if (path.startsWith('/captain-code')) return IconBeacon;
  if (path.startsWith('/calling-policy')) return IconCallingPolicy;
  if (path.startsWith('/inbound') || path.startsWith('/outbound') || path.startsWith('/announcements')) return IconCalls;
  if (path.startsWith('/captain-import')) return IconSystem;
  if (path.startsWith('/captain-forge')) return IconForge;
  if (path.startsWith('/captain-ai') || path.startsWith('/captain-ai-tenant')) return IconCaptainAi;
  if (path.startsWith('/captain-shield') || path.startsWith('/asterisk')) return IconShield;
  if (path.startsWith('/webrtc')) return IconHeadset;
  return IconDashboard;
}

export function iconForCategory(id: string): (props: IconProps) => ReactNode {
  if (id === 'home') return IconWatch;
  if (id === 'voice') return IconCalls;
  if (id === 'queues') return IconHeadset;
  if (id === 'audio') return IconAudio;
  if (id === 'media') return IconRecording;
  if (id === 'routes') return IconGlobe;
  if (id === 'people' || id === 'directory') return IconContacts;
  if (id === 'captain-ai') return IconCaptainAi;
  if (id === 'captain-forge') return IconForge;
  if (id === 'apps' || id === 'engage') return IconApps;
  if (id === 'insights') return IconReports;
  if (id === 'platform') return IconSettings;
  if (id === 'system') return IconSystem;
  return IconDashboard;
}
