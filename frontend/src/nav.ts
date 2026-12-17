import { useEffect, useState } from 'react';

function here(): string {
  return window.location.pathname.replace(/\/+$/, '') || '/';
}

/** Open a page of the app without loading the document again. */
export function openPath(path: string, mode: 'push' | 'replace' = 'push'): void {
  if (`${window.location.pathname}${window.location.search}` === path) {
    return;
  }
  if (mode === 'replace') {
    window.history.replaceState(null, '', path);
  } else {
    window.history.pushState(null, '', path);
  }
  window.dispatchEvent(new PopStateEvent('popstate'));
}

export type RecordPath = { kind: 'list' } | { kind: 'new' } | { kind: 'record'; id: string };

/** Which part of a list page is open: "/extensions", "/extensions/new", or "/extensions/{id}". */
export function useRecordPath(base: string): RecordPath {
  const [path, setPath] = useState(here);
  useEffect(() => {
    const sync = (): void => setPath(here());
    window.addEventListener('popstate', sync);
    return () => window.removeEventListener('popstate', sync);
  }, []);
  const id = path.startsWith(`${base}/`) ? decodeURIComponent(path.slice(base.length + 1).split('/')[0] ?? '') : '';
  return id === '' ? { kind: 'list' } : id === 'new' ? { kind: 'new' } : { kind: 'record', id };
}
