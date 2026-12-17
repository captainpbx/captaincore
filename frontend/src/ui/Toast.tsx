import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useMemo,
  useRef,
  useState,
  type ReactNode,
} from 'react';
import { AskHost } from './ask';
import { useT } from '../i18n';

export type ToastKind = 'info' | 'success' | 'warning' | 'error';

type ToastItem = {
  id: number;
  kind: ToastKind;
  title: string;
  body?: string;
  sticky?: boolean;
};

type ToastOptions = {
  sticky?: boolean;
};

type ToastApi = {
  push: (kind: ToastKind, title: string, body?: string, options?: ToastOptions) => number;
  info: (title: string, body?: string, options?: ToastOptions) => number;
  success: (title: string, body?: string, options?: ToastOptions) => number;
  warning: (title: string, body?: string, options?: ToastOptions) => number;
  error: (title: string, body?: string, options?: ToastOptions) => number;
  dismiss: (id: number) => void;
  clear: () => void;
};

const ToastContext = createContext<ToastApi | null>(null);

const TTL_MS: Record<ToastKind, number> = {
  info: 4500,
  success: 4000,
  warning: 5500,
  error: 7000,
};

function kindLabelKey(kind: ToastKind): string {
  if (kind === 'info') {
    return 'toast.notice';
  }
  if (kind === 'success') {
    return 'toast.success';
  }
  if (kind === 'warning') {
    return 'toast.warning';
  }
  return 'toast.error';
}

let nextId = 1;

export function ToastProvider({ children }: { children: ReactNode }) {
  const t = useT('captaincore');
  const [items, setItems] = useState<ToastItem[]>([]);
  const timers = useRef(new Map<number, number>());

  const dismiss = useCallback((id: number) => {
    const timer = timers.current.get(id);
    if (timer !== undefined) {
      window.clearTimeout(timer);
      timers.current.delete(id);
    }
    setItems((prev) => prev.filter((row) => row.id !== id));
  }, []);

  const clear = useCallback(() => {
    for (const timer of timers.current.values()) {
      window.clearTimeout(timer);
    }
    timers.current.clear();
    setItems([]);
  }, []);

  useEffect(() => {
    return () => {
      for (const timer of timers.current.values()) {
        window.clearTimeout(timer);
      }
      timers.current.clear();
    };
  }, []);

  const push = useCallback(
    (kind: ToastKind, title: string, body?: string, options?: ToastOptions): number => {
      const id = nextId;
      nextId += 1;
      const sticky = options?.sticky === true;
      setItems((prev) => [...prev.slice(-4), { id, kind, title, body, sticky }]);
      if (!sticky) {
        const timer = window.setTimeout(() => dismiss(id), TTL_MS[kind]);
        timers.current.set(id, timer);
      }
      return id;
    },
    [dismiss],
  );

  const api = useMemo<ToastApi>(
    () => ({
      push,
      info: (title, body, options) => push('info', title, body, options),
      success: (title, body, options) => push('success', title, body, options),
      warning: (title, body, options) => push('warning', title, body, options),
      error: (title, body, options) => push('error', title, body, options),
      dismiss,
      clear,
    }),
    [push, dismiss, clear],
  );

  return (
    <ToastContext.Provider value={api}>
      {children}
      <AskHost />
      <div className="ax-toasts" aria-live="polite" aria-relevant="additions text">
        {items.map((row) => (
          <div
            key={row.id}
            className={`ax-toast ax-toast-${row.kind}${row.sticky ? ' is-sticky' : ''}`}
            role={row.kind === 'error' ? 'alert' : 'status'}
          >
            <span className="ax-toast-mark" aria-hidden="true">
              {row.sticky ? '…' : row.kind === 'success' ? '✓' : row.kind === 'error' ? '!' : row.kind === 'warning' ? '!' : 'i'}
            </span>
            <div className="ax-toast-body">
            <span className="ax-toast-kind">{row.sticky ? t('toast.working') : t(kindLabelKey(row.kind))}</span>
              <strong>{row.title}</strong>
              {row.body ? <p>{row.body}</p> : null}
            </div>
            <button
              type="button"
              className="ax-toast-dismiss"
              aria-label={t('toast.dismiss')}
              onClick={() => dismiss(row.id)}
            >
              ×
            </button>
          </div>
        ))}
      </div>
    </ToastContext.Provider>
  );
}

export function useToast(): ToastApi {
  const ctx = useContext(ToastContext);
  if (!ctx) {
    throw new Error('useToast must be used inside ToastProvider');
  }
  return ctx;
}
