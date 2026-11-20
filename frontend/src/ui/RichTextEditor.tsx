import { forwardRef, useEffect, useImperativeHandle, useRef } from 'react';

export type RichTextEditorHandle = {
  insertText: (text: string) => void;
  focus: () => void;
};

type Props = {
  value: string;
  onChange: (html: string) => void;
  placeholder?: string;
  minHeight?: string;
  className?: string;
  'aria-label'?: string;
};

const FONTS = [
  { label: 'Sans', value: 'Arial, Helvetica, sans-serif' },
  { label: 'Serif', value: 'Georgia, Times, serif' },
  { label: 'Mono', value: 'Consolas, monospace' },
];

const SIZES = [
  { label: 'S', value: '2' },
  { label: 'M', value: '3' },
  { label: 'L', value: '5' },
  { label: 'XL', value: '6' },
];

const COLORS = ['#1a1a1a', '#0b6bcb', '#0f7b3c', '#b45309', '#b91c1c', '#6b21a8', '#475569'];

/** Convert stored HTML or plain text into editor HTML. */
export function toEditorHtml(html: string | null | undefined, plain: string): string {
  const h = (html ?? '').trim();
  if (h !== '') return h;
  const p = plain ?? '';
  if (p.trim() === '') return '';
  return p
    .split(/\n{2,}/)
    .map((block) => `<p>${escapeHtml(block).replace(/\n/g, '<br>')}</p>`)
    .join('');
}

/** Strip tags for plain-text email part. */
export function htmlToPlain(html: string): string {
  const doc = new DOMParser().parseFromString(html || '', 'text/html');
  const text = doc.body.textContent ?? '';
  return text.replace(/\u00a0/g, ' ').replace(/[ \t]+\n/g, '\n').trimEnd();
}

function escapeHtml(s: string): string {
  return s
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}

function run(cmd: string, value?: string) {
  document.execCommand(cmd, false, value);
}

/**
 * Lightweight rich-text control for email bodies and notes.
 * No external editor dependency - uses contentEditable + toolbar.
 */
export const RichTextEditor = forwardRef<RichTextEditorHandle, Props>(function RichTextEditor(
  { value, onChange, placeholder, minHeight = '12rem', className, 'aria-label': ariaLabel },
  ref,
) {
  const surface = useRef<HTMLDivElement | null>(null);
  // null = not yet painted; must not start as `value` or the first effect skips and the surface stays empty.
  const lastHtml = useRef<string | null>(null);

  useEffect(() => {
    const el = surface.current;
    if (!el) return;
    if (lastHtml.current === null || (value !== lastHtml.current && el.innerHTML !== value)) {
      el.innerHTML = value || '';
      lastHtml.current = value;
    }
  }, [value]);

  useImperativeHandle(ref, () => ({
    insertText(text: string) {
      const el = surface.current;
      if (!el) return;
      el.focus();
      if (!document.execCommand('insertText', false, text)) {
        document.execCommand('insertHTML', false, escapeHtml(text));
      }
      emit();
    },
    focus() {
      surface.current?.focus();
    },
  }));

  function emit() {
    const el = surface.current;
    if (!el) return;
    const html = el.innerHTML;
    lastHtml.current = html;
    onChange(html);
  }

  function tool(cmd: string, arg?: string) {
    surface.current?.focus();
    run(cmd, arg);
    emit();
  }

  const extra = className ? ` ${className}` : '';

  return (
    <div className={`ax-rte${extra}`}>
      <div className="ax-rte__toolbar" role="toolbar" aria-label="Formatting">
        <button type="button" className="ax-rte__btn" title="Bold" onClick={() => tool('bold')}>
          <strong>B</strong>
        </button>
        <button type="button" className="ax-rte__btn" title="Italic" onClick={() => tool('italic')}>
          <em>I</em>
        </button>
        <button type="button" className="ax-rte__btn" title="Underline" onClick={() => tool('underline')}>
          <span style={{ textDecoration: 'underline' }}>U</span>
        </button>
        <span className="ax-rte__sep" />
        <label className="ax-rte__select">
          <span className="ax-visually-hidden">Font</span>
          <select
            defaultValue=""
            aria-label="Font"
            onChange={(e) => {
              if (e.target.value) tool('fontName', e.target.value);
              e.target.value = '';
            }}
          >
            <option value="" disabled>
              Font
            </option>
            {FONTS.map((f) => (
              <option key={f.value} value={f.value}>
                {f.label}
              </option>
            ))}
          </select>
        </label>
        <label className="ax-rte__select">
          <span className="ax-visually-hidden">Size</span>
          <select
            defaultValue=""
            aria-label="Size"
            onChange={(e) => {
              if (e.target.value) tool('fontSize', e.target.value);
              e.target.value = '';
            }}
          >
            <option value="" disabled>
              Size
            </option>
            {SIZES.map((s) => (
              <option key={s.value} value={s.value}>
                {s.label}
              </option>
            ))}
          </select>
        </label>
        <span className="ax-rte__sep" />
        <div className="ax-rte__colors" aria-label="Text colour">
          {COLORS.map((c) => (
            <button
              key={c}
              type="button"
              className="ax-rte__swatch"
              title={c}
              style={{ background: c }}
              onClick={() => tool('foreColor', c)}
            />
          ))}
        </div>
        <span className="ax-rte__sep" />
        <button type="button" className="ax-rte__btn" title="Bullet list" onClick={() => tool('insertUnorderedList')}>
          • List
        </button>
        <button type="button" className="ax-rte__btn" title="Clear formatting" onClick={() => tool('removeFormat')}>
          Clear
        </button>
      </div>
      <div
        ref={surface}
        className="ax-rte__surface"
        style={{ minHeight }}
        contentEditable
        suppressContentEditableWarning
        role="textbox"
        aria-multiline="true"
        aria-label={ariaLabel ?? 'Rich text'}
        data-placeholder={placeholder ?? ''}
        onInput={emit}
        onBlur={emit}
      />
    </div>
  );
});
