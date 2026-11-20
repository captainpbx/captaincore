<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Http;

use CaptainPbx\CaptainCore\OpenApi\OpenApiAggregator;
use CaptainPbx\CaptainCore\Security\AuthSession;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class ApiDocsController
{
    public function __construct(
        private readonly OpenApiAggregator $openapi,
        private readonly AuthSession $session,
    ) {
    }

    #[Route('/api/docs', name: 'captain_api_docs_index', methods: ['GET'], priority: 40)]
    public function index(): Response
    {
        $this->session->requireIdentity();

        return $this->html(null);
    }

    #[Route('/api/docs/openapi.json', name: 'captain_api_docs_bundle', methods: ['GET'], priority: 50)]
    public function bundle(): JsonResponse
    {
        $this->session->requireIdentity();

        return new JsonResponse($this->openapi->bundle());
    }

    #[Route('/api/docs/modules', name: 'captain_api_docs_modules', methods: ['GET'], priority: 50)]
    public function modules(): JsonResponse
    {
        $this->session->requireIdentity();

        return new JsonResponse(['modules' => $this->openapi->catalog()]);
    }

    #[Route('/api/docs/{moduleId}/openapi.json', name: 'captain_api_docs_module_json', methods: ['GET'], priority: 45)]
    public function moduleJson(string $moduleId): JsonResponse
    {
        $this->session->requireIdentity();

        return new JsonResponse($this->openapi->bundle($moduleId));
    }

    #[Route('/api/docs/{moduleId}', name: 'captain_api_docs_module', methods: ['GET'], priority: 40)]
    public function module(string $moduleId): Response
    {
        $this->session->requireIdentity();

        return $this->html($moduleId);
    }

    private function html(?string $moduleId): Response
    {
        $specUrl = $moduleId === null || $moduleId === ''
            ? '/api/docs/openapi.json'
            : '/api/docs/' . rawurlencode($moduleId) . '/openapi.json';
        $modules = $this->openapi->catalog();
        $activeTitle = 'All modules';
        $activeId = '';
        foreach ($modules as $row) {
            if ($moduleId === $row['id']) {
                $activeTitle = (string) $row['name'];
                $activeId = (string) $row['id'];
                break;
            }
        }
        $pageTitle = $moduleId
            ? 'CaptainPBX API · ' . htmlspecialchars($activeTitle, ENT_QUOTES)
            : 'CaptainPBX Developer API';

        $navItems = '';
        $allActive = $moduleId === null || $moduleId === '' ? ' is-active' : '';
        $navItems .= '<a class="ax-docs-item' . $allActive . '" href="/api/docs"><span class="ax-docs-item-label">All modules</span><span class="ax-docs-item-meta">bundle</span></a>';
        foreach ($modules as $row) {
            $id = htmlspecialchars((string) $row['id'], ENT_QUOTES);
            $name = htmlspecialchars((string) $row['name'], ENT_QUOTES);
            $active = $moduleId === $row['id'] ? ' is-active' : '';
            $navItems .= '<a class="ax-docs-item' . $active . '" href="/api/docs/' . $id . '">'
                . '<span class="ax-docs-item-label">' . $name . '</span>'
                . '<span class="ax-docs-item-meta">' . $id . '</span>'
                . '</a>';
        }

        $specUrlJs = json_encode($specUrl, JSON_THROW_ON_ERROR);
        $heading = htmlspecialchars($activeTitle, ENT_QUOTES);
        $sub = $activeId !== ''
            ? htmlspecialchars($activeId, ENT_QUOTES)
            : 'Installed modules · Bearer JWT';

        $html = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1"/>
  <title>{$pageTitle}</title>
  <style>
    :root {
      --bg: #f4f6f8;
      --panel: #ffffff;
      --ink: #15202b;
      --muted: #5b6b7c;
      --line: #d7dee7;
      --accent: #0b6bcb;
      --accent-soft: #e8f1fb;
      --sidebar: #101820;
      --sidebar-ink: #dbe5f0;
      --sidebar-muted: #8fa0b3;
      --sidebar-active: #1a2a3a;
      --radius: 12px;
      --font: "Source Sans 3", "Segoe UI", "Helvetica Neue", sans-serif;
      --mono: "IBM Plex Mono", ui-monospace, Menlo, Consolas, monospace;
    }
    * { box-sizing: border-box; }
    html, body { height: 100%; }
    body {
      margin: 0;
      font-family: var(--font);
      color: var(--ink);
      background:
        radial-gradient(1200px 500px at 10% -10%, #d9e8f8 0%, transparent 55%),
        radial-gradient(900px 400px at 100% 0%, #e7eef5 0%, transparent 50%),
        var(--bg);
    }
    .ax-docs-shell {
      display: grid;
      grid-template-columns: 280px 1fr;
      min-height: 100vh;
    }
    .ax-docs-sidebar {
      background: linear-gradient(180deg, #14202c 0%, var(--sidebar) 40%);
      color: var(--sidebar-ink);
      border-right: 1px solid #0a1016;
      display: flex;
      flex-direction: column;
      min-height: 100vh;
      position: sticky;
      top: 0;
      max-height: 100vh;
    }
    .ax-docs-brand {
      padding: 1.25rem 1.15rem 1rem;
      border-bottom: 1px solid rgba(255,255,255,0.08);
    }
    .ax-docs-brand-mark {
      display: inline-flex;
      align-items: center;
      gap: 0.55rem;
      font-weight: 700;
      letter-spacing: -0.02em;
      font-size: 1.05rem;
      color: #fff;
      text-decoration: none;
    }
    .ax-docs-brand-mark::before {
      content: "";
      width: 0.55rem;
      height: 1.15rem;
      border-radius: 2px;
      background: var(--accent);
      box-shadow: 0 0 0 3px rgba(11,107,203,0.25);
    }
    .ax-docs-brand p {
      margin: 0.45rem 0 0;
      color: var(--sidebar-muted);
      font-size: 0.82rem;
      line-height: 1.35;
    }
    .ax-docs-side-nav {
      overflow: auto;
      padding: 0.75rem 0.65rem 1.25rem;
      display: flex;
      flex-direction: column;
      gap: 0.2rem;
      flex: 1;
    }
    .ax-docs-item {
      display: flex;
      align-items: baseline;
      justify-content: space-between;
      gap: 0.5rem;
      padding: 0.55rem 0.7rem;
      border-radius: 8px;
      color: var(--sidebar-ink);
      text-decoration: none;
      border: 1px solid transparent;
    }
    .ax-docs-item:hover { background: rgba(255,255,255,0.04); }
    .ax-docs-item.is-active {
      background: var(--sidebar-active);
      border-color: rgba(11,107,203,0.45);
      box-shadow: inset 3px 0 0 var(--accent);
    }
    .ax-docs-item-label { font-size: 0.9rem; font-weight: 600; }
    .ax-docs-item-meta {
      font-family: var(--mono);
      font-size: 0.68rem;
      color: var(--sidebar-muted);
      white-space: nowrap;
    }
    .ax-docs-side-foot {
      padding: 0.9rem 1.1rem 1.15rem;
      border-top: 1px solid rgba(255,255,255,0.08);
      display: flex;
      flex-direction: column;
      gap: 0.45rem;
    }
    .ax-docs-side-foot a {
      color: #9ec5f0;
      text-decoration: none;
      font-size: 0.84rem;
      font-weight: 600;
    }
    .ax-docs-side-foot a:hover { text-decoration: underline; }
    .ax-docs-main {
      display: flex;
      flex-direction: column;
      min-width: 0;
      min-height: 100vh;
    }
    .ax-docs-top {
      display: flex;
      flex-wrap: wrap;
      align-items: flex-end;
      justify-content: space-between;
      gap: 0.85rem 1.25rem;
      padding: 1.15rem 1.4rem 1rem;
      background: color-mix(in srgb, var(--panel) 88%, transparent);
      backdrop-filter: blur(8px);
      border-bottom: 1px solid var(--line);
      position: sticky;
      top: 0;
      z-index: 5;
    }
    .ax-docs-top h1 {
      margin: 0;
      font-size: 1.45rem;
      letter-spacing: -0.03em;
      font-weight: 700;
    }
    .ax-docs-top p {
      margin: 0.3rem 0 0;
      color: var(--muted);
      font-size: 0.92rem;
    }
    .ax-docs-actions {
      display: flex;
      flex-wrap: wrap;
      gap: 0.5rem;
    }
    .ax-docs-actions a {
      display: inline-flex;
      align-items: center;
      padding: 0.45rem 0.8rem;
      border-radius: 8px;
      border: 1px solid var(--line);
      background: var(--panel);
      color: var(--ink);
      text-decoration: none;
      font-size: 0.85rem;
      font-weight: 600;
    }
    .ax-docs-actions a.primary {
      background: var(--accent);
      border-color: var(--accent);
      color: #fff;
    }
    .ax-docs-actions a:hover { filter: brightness(0.97); }
    .ax-docs-hint {
      margin: 0;
      padding: 0.75rem 1.4rem;
      background: var(--accent-soft);
      color: #163a5f;
      border-bottom: 1px solid #c9daf0;
      font-size: 0.88rem;
      line-height: 1.45;
    }
    .ax-docs-hint code {
      font-family: var(--mono);
      font-size: 0.8em;
      background: rgba(255,255,255,0.65);
      padding: 0.08rem 0.28rem;
      border-radius: 4px;
    }
    #api-reference {
      flex: 1;
      min-height: 0;
      background: var(--panel);
    }
    .ax-docs-loading {
      padding: 2.5rem 1.5rem;
      color: var(--muted);
      font-size: 0.95rem;
    }
    .ax-docs-error {
      margin: 1.25rem;
      padding: 1rem 1.1rem;
      border-radius: var(--radius);
      border: 1px solid #f0c2c2;
      background: #fff5f5;
      color: #8a1f1f;
    }
    @media (max-width: 920px) {
      .ax-docs-shell { grid-template-columns: 1fr; }
      .ax-docs-sidebar {
        position: relative;
        max-height: none;
        min-height: 0;
      }
      .ax-docs-side-nav {
        max-height: 220px;
      }
    }
  </style>
</head>
<body>
  <div class="ax-docs-shell">
    <aside class="ax-docs-sidebar">
      <div class="ax-docs-brand">
        <a class="ax-docs-brand-mark" href="/api/docs">CaptainPBX API</a>
        <p>Per-module OpenAPI for integrators. Authenticated session required.</p>
      </div>
      <nav class="ax-docs-side-nav" aria-label="Modules">{$navItems}</nav>
      <div class="ax-docs-side-foot">
        <a href="/settings/api">Manage API tokens</a>
        <a href="/">Back to admin</a>
      </div>
    </aside>
    <main class="ax-docs-main">
      <header class="ax-docs-top">
        <div>
          <h1>{$heading}</h1>
          <p>{$sub}</p>
        </div>
        <div class="ax-docs-actions">
          <a href="{$specUrl}" download>Download OpenAPI JSON</a>
          <a class="primary" href="/settings/api">Create token</a>
        </div>
      </header>
      <p class="ax-docs-hint">
        Call endpoints with <code>Authorization: Bearer &lt;access_jwt&gt;</code>.
        Refresh via <code>POST /api/v1/auth/token/refresh</code>. SPA session cookies are not required for machine clients.
      </p>
      <div id="api-reference"><p class="ax-docs-loading">Loading API reference…</p></div>
    </main>
  </div>
  <script src="https://cdn.jsdelivr.net/npm/@scalar/api-reference"></script>
  <script>
    (function () {
      var host = document.getElementById('api-reference');
      function fail(msg) {
        host.innerHTML = '<div class="ax-docs-error">' + msg + '</div>';
      }
      if (!window.Scalar || typeof Scalar.createApiReference !== 'function') {
        fail('Could not load the API reference viewer. Check network access to cdn.jsdelivr.net.');
        return;
      }
      try {
        Scalar.createApiReference('#api-reference', {
          url: {$specUrlJs},
          theme: 'default',
          layout: 'modern',
          hideModels: false,
          darkMode: false,
          forceDarkModeState: 'light',
          withDefaultFonts: true,
          authentication: { preferredSecurityScheme: 'bearerAuth' }
        });
      } catch (e) {
        fail('Failed to render API reference: ' + (e && e.message ? e.message : String(e)));
      }
    })();
  </script>
</body>
</html>
HTML;

        return new Response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-store',
            'X-Frame-Options' => 'DENY',
        ]);
    }
}
