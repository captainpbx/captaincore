type Props = {
  open: boolean;
  onClick: () => void;
  label: string;
  className?: string;
};

/**
 * Compact table-row chevron: closed points right (“more data”), open points down.
 */
export function RowExpandButton({ open, onClick, label, className }: Props) {
  const extra = className ? ` ${className}` : '';
  return (
    <button
      type="button"
      className={`ax-row-expand${open ? ' is-open' : ''}${extra}`}
      onClick={onClick}
      aria-expanded={open}
      aria-label={label}
      title={label}
    >
      <svg className="ax-row-expand__icon" viewBox="0 0 16 16" aria-hidden="true">
        <path
          d="M5.5 3.25 11 8 5.5 12.75"
          fill="none"
          stroke="currentColor"
          strokeWidth="1.85"
          strokeLinecap="round"
          strokeLinejoin="round"
        />
      </svg>
    </button>
  );
}
