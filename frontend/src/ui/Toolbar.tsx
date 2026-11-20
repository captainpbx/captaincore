type Props = {
  value: string;
  onChange: (value: string) => void;
  placeholder?: string;
  label?: string;
  count?: string;
};

export function Toolbar({ value, onChange, placeholder, label = 'Filter', count }: Props) {
  return (
    <div className="ax-toolbar">
      <label className="ax-search">
        <span>{label}</span>
        <input type="search" value={value} placeholder={placeholder} onChange={(e) => onChange(e.target.value)} />
      </label>
      {count ? <p className="ax-toolbar-count">{count}</p> : null}
    </div>
  );
}
