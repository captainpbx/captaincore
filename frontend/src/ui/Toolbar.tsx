import type { ReactNode } from 'react';
import { FilterBar, SearchBox } from './FilterBar';

type Props = {
  value: string;
  onChange: (value: string) => void;
  placeholder?: string;
  label?: string;
  count?: string;
  /** Filters beside the search box. */
  children?: ReactNode;
  action?: ReactNode;
};

/** A live search box with its filters, for lists that filter on every key. */
export function Toolbar({ value, onChange, placeholder, label, count, children, action }: Props) {
  const name = label ?? placeholder ?? '';
  return (
    <FilterBar search={<SearchBox live label={name} placeholder={placeholder ?? name} value={value} onSearch={onChange} />} count={count} action={action}>
      {children}
    </FilterBar>
  );
}
