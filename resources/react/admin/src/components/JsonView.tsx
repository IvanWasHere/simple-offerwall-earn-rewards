import { useState, type ReactNode } from 'react';

/** Read-only JSON viewer. Everything rendered as text nodes (never HTML). */
function tokens(json: string): ReactNode[] {
  const out: ReactNode[] = [];
  const re = /("(?:\\.|[^"\\])*")(\s*:)?|\b(true|false|null)\b|(-?\d+(?:\.\d+)?(?:[eE][+-]?\d+)?)/g;
  let last = 0;
  let m: RegExpExecArray | null;
  let i = 0;
  while ((m = re.exec(json))) {
    if (m.index > last) out.push(json.slice(last, m.index));
    if (m[1]) {
      out.push(
        <span key={i++} className={m[2] ? 'sow-json-key' : 'sow-json-str'}>
          {m[1]}
        </span>,
      );
      if (m[2]) out.push(m[2]);
    } else if (m[3]) {
      out.push(
        <span key={i++} className="sow-json-lit">
          {m[3]}
        </span>,
      );
    } else if (m[4]) {
      out.push(
        <span key={i++} className="sow-json-num">
          {m[4]}
        </span>,
      );
    }
    last = re.lastIndex;
  }
  if (last < json.length) out.push(json.slice(last));
  return out;
}

export function JsonView({ value, maxHeight = 360 }: { value: unknown; maxHeight?: number }) {
  let text: string;
  if (typeof value === 'string') {
    try {
      text = JSON.stringify(JSON.parse(value), null, 2);
    } catch {
      text = value;
    }
  } else {
    text = JSON.stringify(value ?? null, null, 2) ?? 'null';
  }
  return (
    <pre className="sow-json" style={{ maxHeight }}>
      {tokens(text)}
    </pre>
  );
}

export function JsonToggle({ value, label = 'JSON' }: { value: unknown; label?: string }) {
  const [open, setOpen] = useState(false);
  if (value === null || value === undefined) return <span className="sow-muted">—</span>;
  return (
    <span className="sow-jsontoggle">
      <button type="button" className="sow-btn sow-btn--xs" onClick={() => setOpen((o) => !o)}>
        {open ? 'Hide' : label}
      </button>
      {open && <JsonView value={value} maxHeight={240} />}
    </span>
  );
}

/** Parse JSON text; returns [value, error]. */
export function parseJson(text: string): [unknown, string | null] {
  if (text.trim() === '') return [null, 'Empty'];
  try {
    return [JSON.parse(text), null];
  } catch (e) {
    return [null, e instanceof Error ? e.message : 'Invalid JSON'];
  }
}
