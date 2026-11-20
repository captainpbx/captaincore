import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { App } from './App';
import { I18nProvider } from './i18n';
import { applyTheme, readThemePreference } from './theme';
import '@xyflow/react/dist/style.css';
import './styles.css';

applyTheme(readThemePreference());

const el = document.getElementById('root');
if (!el) {
  throw new Error('CaptainPBX admin shell missing #root');
}

createRoot(el).render(
  <StrictMode>
    <I18nProvider>
      <App />
    </I18nProvider>
  </StrictMode>,
);
