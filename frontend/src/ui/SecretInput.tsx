import { useState, type InputHTMLAttributes } from 'react';
import { useT } from '../i18n';
import { Button } from './Button';
import { useToast } from './Toast';

type Props = Omit<InputHTMLAttributes<HTMLInputElement>, 'value' | 'onChange' | 'type'> & {
  value: string;
  onChange: (value: string) => void;
  /** Start with the text readable, such as for a password that was just made. */
  shown?: boolean;
  copied: string;
  /** Loads a stored password the first time somebody wants to see or copy it. */
  load?: () => Promise<string>;
  onGenerate?: () => void;
  generating?: boolean;
};

/** A password with show, copy, and generate in one row. */
export function SecretInput({ value, onChange, shown = false, copied, load, onGenerate, generating = false, disabled, ...rest }: Props) {
  const t = useT('captaincore');
  const toast = useToast();
  const [open, setOpen] = useState(shown);

  async function read(): Promise<string> {
    return value === '' && load ? load() : value;
  }

  async function copy(): Promise<void> {
    const text = await read();
    if (text === '') {
      return;
    }
    try {
      await navigator.clipboard.writeText(text);
      toast.success(copied);
    } catch {
      toast.error(t('secret.copy_failed'));
    }
  }

  return (
    <span className="ax-secret">
      <input
        {...rest}
        type={open ? 'text' : 'password'}
        value={value}
        disabled={disabled}
        autoComplete="new-password"
        spellCheck={false}
        onChange={(event) => onChange(event.target.value)}
      />
      <Button
        viewOk
        disabled={disabled || (value === '' && !load)}
        onClick={() => {
          if (!open) {
            void read();
          }
          setOpen(!open);
        }}
      >
        {t(open ? 'secret.hide' : 'secret.show')}
      </Button>
      <Button viewOk disabled={disabled || (value === '' && !load)} onClick={() => void copy()}>
        {t('secret.copy')}
      </Button>
      {onGenerate ? (
        <Button
          disabled={disabled}
          busy={generating}
          onClick={() => {
            onGenerate();
            setOpen(true);
          }}
        >
          {t('secret.generate')}
        </Button>
      ) : null}
    </span>
  );
}
