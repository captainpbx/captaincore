import { useEffect, useMemo, useState } from 'react';
import { api } from '@captaincore/api';
import { useT } from '../i18n';
import { Field } from './Field';

export type DestinationValue = { type: string; id: string | null; arg?: string | null };
export type DestinationTarget = { id: string; label: string; meta?: Record<string, unknown> };
export type DestinationCategory = {
  type: string;
  label: string;
  order: number;
  requires_target: boolean;
  targets: DestinationTarget[];
};

type Props = {
  value: DestinationValue;
  onChange: (value: DestinationValue) => void;
  catalogUrl?: string;
  disabled?: boolean;
  /** When set, hide the category list and only offer targets of this type. */
  lockType?: string;
  categoryLabel?: string;
  categoryHelp?: string;
  targetLabel?: string;
  targetHelp?: string;
};

export function DestinationPicker({
  value,
  onChange,
  catalogUrl = '/api/v1/destinations/catalog',
  disabled = false,
  lockType,
  categoryLabel,
  categoryHelp,
  targetLabel,
  targetHelp,
}: Props) {
  const t = useT('captaincore');
  const [categories, setCategories] = useState<DestinationCategory[]>([]);
  const [error, setError] = useState('');

  useEffect(() => {
    let active = true;
    void (async () => {
      const res = await api('GET', catalogUrl);
      if (!active) {
        return;
      }
      if (!res.ok) {
        if (res.status === 401) {
          setError('Sign in again to load destinations');
        } else if (res.status === 409 || res.status === 400) {
          setError('Select a tenant to load destinations');
        } else {
          setError('Unable to load destination catalog');
        }
        setCategories([]);
        return;
      }
      const list = Array.isArray(res.data.categories) ? (res.data.categories as DestinationCategory[]) : [];
      setCategories(list);
      setError(list.length === 0 ? 'No destination categories available' : '');
    })();
    return () => {
      active = false;
    };
  }, [catalogUrl]);

  const selected = useMemo(() => {
    if (lockType) {
      return categories.find((category) => category.type === lockType);
    }
    return categories.find((category) => category.type === value.type) ?? categories[0];
  }, [categories, lockType, value.type]);

  useEffect(() => {
    if (lockType && value.type !== lockType) {
      onChange({ type: lockType, id: null, arg: null });
      return;
    }
    if (value.type === '' && selected) {
      onChange({ type: selected.type, id: selected.requires_target ? selected.targets[0]?.id ?? null : null });
    }
  }, [lockType, onChange, selected, value.type]);

  return (
    <div className="ax-destination-picker">
      {!lockType ? (
        <Field
          name="dest-category"
          label={categoryLabel ?? t('dest.category')}
          help={categoryHelp ?? t('dest.help.category')}
        >
          <select
            disabled={disabled || categories.length === 0}
            value={selected?.type ?? ''}
            onChange={(event) => {
              const next = categories.find((category) => category.type === event.target.value);
              if (next) onChange({ type: next.type, id: next.requires_target ? next.targets[0]?.id ?? null : null });
            }}
          >
            {categories.map((category) => (
              <option key={category.type} value={category.type}>{category.label}</option>
            ))}
          </select>
        </Field>
      ) : null}
      {selected?.requires_target ? (
        <Field
          name="dest-target"
          label={targetLabel ?? t('dest.target')}
          help={targetHelp ?? t('dest.help.target')}
        >
          <select
            disabled={disabled || selected.targets.length === 0}
            value={value.id ?? ''}
            onChange={(event) => onChange({ ...value, type: selected.type, id: event.target.value || null })}
          >
            {lockType ? <option value="">Choose…</option> : null}
            {selected.targets.length === 0 ? <option value="">No targets available</option> : null}
            {selected.targets.map((target) => (
              <option key={target.id} value={target.id}>{target.label}</option>
            ))}
          </select>
        </Field>
      ) : null}
      {lockType && !selected && categories.length > 0 ? (
        <small className="ax-destination-error">Nothing to pick yet. Create one first.</small>
      ) : null}
      {error ? <small className="ax-destination-error">{error}</small> : null}
    </div>
  );
}
