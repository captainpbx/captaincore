import { useEffect, useState, type ComponentType, type ReactNode } from 'react';

type Props = {
  moduleId: string;
  version?: string;
  fallback: ReactNode;
};

/**
 * Production path: load a prebuilt ESM chunk from the active module tree.
 * Dev keeps statically imported pages (fallback). Chunk URL is cache-busted
 * with the package version after a channel apply.
 */
export function ModulePageHost({ moduleId, version = '', fallback }: Props) {
  const [Page, setPage] = useState<ComponentType | null>(null);
  const [failed, setFailed] = useState(false);

  useEffect(() => {
    if (import.meta.env.DEV) {
      return;
    }
    const url = `/modules/${moduleId}/frontend/dist/page.js?v=${encodeURIComponent(version)}`;
    void import(/* @vite-ignore */ url)
      .then((mod: { default?: ComponentType }) => {
        if (mod.default) {
          setPage(() => mod.default as ComponentType);
        } else {
          setFailed(true);
        }
      })
      .catch(() => setFailed(true));
  }, [moduleId, version]);

  if (import.meta.env.DEV || failed || Page === null) {
    return <>{fallback}</>;
  }
  return <Page />;
}
