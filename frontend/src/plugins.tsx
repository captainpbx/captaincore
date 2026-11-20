import * as React from 'react';
import * as ReactDOM from 'react-dom';
import * as jsxRuntime from 'react/jsx-runtime';
import { useEffect, useState, type ComponentType } from 'react';
import * as api from './api';
import * as i18n from './i18n';
import * as icons from './icons';
import * as theme from './theme';
import * as ui from './ui';

/*
 * Run-time screens for modules that are not built into this app (for example add-on modules kept in a separate folder).
 * A module builds frontend/dist/plugin.js with React, the UI kit, api, i18n, icons and theme left out;
 * the bundle reads them from window.CaptainHost and calls CaptainHost.register(). Sharing one copy keeps
 * one React, one theme and one translation catalog.
 */

export type PluginPage = { path: string; component: ComponentType };
export type PortalWidget = { id: string; component: ComponentType };
export type PluginRegistration = { id: string; pages?: PluginPage[]; portalWidgets?: PortalWidget[]; icons?: Record<string, string> };

type FrontendRow = { id: string; version: string; script: string; style: string | null };

const pages = new Map<string, ComponentType>();
const widgets = new Map<string, ComponentType>();
const listeners = new Set<() => void>();
let state: 'idle' | 'loading' | 'ready' = 'idle';
let loading: Promise<void> | null = null;

function changed(): void {
  listeners.forEach((l) => l());
}

function register(reg: PluginRegistration): void {
  for (const p of reg.pages ?? []) {
    pages.set(p.path, p.component);
  }
  for (const [path, name] of Object.entries(reg.icons ?? {})) {
    icons.registerPathIcon(path, name);
  }
  for (const w of reg.portalWidgets ?? []) {
    widgets.set(`${reg.id}:${w.id}`, w.component);
  }
  changed();
}

declare global {
  interface Window {
    CaptainHost?: Record<string, unknown>;
  }
}

if (typeof window !== 'undefined' && !window.CaptainHost) {
  window.CaptainHost = { React, ReactDOM, jsxRuntime, api, i18n, icons, theme, ui, register };
}

function addScript(src: string): Promise<void> {
  return new Promise((resolve) => {
    const el = document.createElement('script');
    el.src = src;
    el.async = false;
    el.onload = () => resolve();
    el.onerror = () => {
      console.error('Module screens failed to load:', src);
      resolve();
    };
    document.head.appendChild(el);
  });
}

function addStyle(href: string): void {
  if (document.querySelector(`link[data-captain-plugin="${href}"]`)) {
    return;
  }
  const el = document.createElement('link');
  el.rel = 'stylesheet';
  el.href = href;
  el.dataset.captainPlugin = href;
  document.head.appendChild(el);
}

/** Loads every enabled module's run-time screens once per page load. A failure never blocks the app. */
export function loadPlugins(): Promise<void> {
  if (loading) {
    return loading;
  }
  state = 'loading';
  changed();
  loading = (async () => {
    try {
      const res = await api.axFetch('/api/v1/captaincore/module-frontends');
      if (res.ok) {
        const body = (await res.json()) as { modules?: FrontendRow[] };
        const rows = body.modules ?? [];
        rows.forEach((r) => r.style && addStyle(r.style));
        await Promise.all(rows.map((r) => addScript(r.script)));
      }
    } catch (e) {
      console.error('Module screens could not be listed', e);
    } finally {
      state = 'ready';
      changed();
    }
  })();
  return loading;
}

function usePluginState(): number {
  const [tick, setTick] = useState(0);
  useEffect(() => {
    const l = () => setTick((n) => n + 1);
    listeners.add(l);
    return () => {
      listeners.delete(l);
    };
  }, []);
  return tick;
}

/** The registered screen for a path, plus whether screens are still loading. */
export function usePluginPage(path: string): { Page: ComponentType | null; pending: boolean } {
  usePluginState();
  const Page = pages.get(path) ?? null;
  return { Page, pending: Page === null && state !== 'ready' };
}

/** Widgets modules add to the user portal (for example an active-emergency banner). */
export function PortalPluginWidgets() {
  usePluginState();
  useEffect(() => {
    void loadPlugins();
  }, []);
  return (
    <>
      {[...widgets.entries()].map(([key, W]) => (
        <W key={key} />
      ))}
    </>
  );
}
