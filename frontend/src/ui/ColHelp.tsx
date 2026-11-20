import type { ReactNode } from 'react';
import { HelpTip } from './HelpTip';

/** Column or KPI label plus the shared “?” help control. */
export function ColHelp({ label, help }: { label: string; help: string }): ReactNode {
  return (
    <span className="ax-th-help">
      {label}
      <HelpTip float label={label} help={help} />
    </span>
  );
}
