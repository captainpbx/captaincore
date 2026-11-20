import type { ReactNode } from 'react';

type Props = {
  /** When set, deep-link one module; omit for the full catalog (`/api/docs`). */
  moduleId?: string;
  label?: string;
  children?: ReactNode;
};

/**
 * Opens interactive OpenAPI docs (full page → PHP /api/docs, not SPA).
 * In-app entry belongs on the API tokens page only - do not scatter on product pages.
 */
export function ApiDocsLink({ moduleId, label = 'API reference', children }: Props) {
  const href = moduleId ? `/api/docs/${encodeURIComponent(moduleId)}` : '/api/docs';
  return (
    <a
      className="ax-api-docs-link"
      href={href}
      target="_blank"
      rel="noopener noreferrer"
      onClick={(e) => {
        // Always leave the SPA shell - never client-route into /api/*.
        e.stopPropagation();
      }}
    >
      {children ?? label}
    </a>
  );
}
