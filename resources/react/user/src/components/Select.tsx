import { useEffect, useId, useRef, useState, type KeyboardEvent, type ReactNode } from 'react';
import { Chevron, Icon } from './brand';

export interface SelectOption {
  value: string;
  label: string;
}

/**
 * Styled replacement for a native <select> (whose open list the browser draws): ARIA "select-only combobox".
 * Keyboard: Enter / Space / ↑ / ↓ open; ↑ ↓ Home End move; Enter / Space pick; Esc closes; letters jump.
 */
export function Select({ label, icon, value, options, onChange }: { label: string; icon?: ReactNode; value: string; options: SelectOption[]; onChange: (v: string) => void }) {
  const [open, setOpen] = useState(false);
  const [active, setActive] = useState(0);
  const root = useRef<HTMLDivElement>(null);
  const list = useRef<HTMLUListElement>(null);
  const typed = useRef({ text: '', at: 0 });
  const id = useId();
  const selected = Math.max(0, options.findIndex((o) => o.value === value));

  useEffect(() => {
    if (!open) return;
    const onDoc = (e: MouseEvent) => root.current && !root.current.contains(e.target as Node) && setOpen(false);
    document.addEventListener('mousedown', onDoc);
    return () => document.removeEventListener('mousedown', onDoc);
  }, [open]);

  useEffect(() => {
    if (open) list.current?.children[active]?.scrollIntoView?.({ block: 'nearest' });
  }, [open, active]);

  const show = (at = selected) => {
    setActive(at);
    setOpen(true);
  };
  const pick = (i: number) => {
    const o = options[i];
    if (o && o.value !== value) onChange(o.value);
    setOpen(false);
  };

  const onKey = (e: KeyboardEvent<HTMLButtonElement>) => {
    const last = options.length - 1;
    const move = (i: number) => {
      e.preventDefault();
      if (open) setActive(Math.max(0, Math.min(last, i)));
      else show(Math.max(0, Math.min(last, i)));
    };
    switch (e.key) {
      case 'ArrowDown':
        return open ? move(active + 1) : move(selected);
      case 'ArrowUp':
        return open ? move(active - 1) : move(selected);
      case 'Home':
        return move(0);
      case 'End':
        return move(last);
      case 'Enter':
      case ' ':
        e.preventDefault();
        return open ? pick(active) : show();
      case 'Escape':
        if (open) {
          e.preventDefault();
          e.stopPropagation();
          setOpen(false);
        }
        return;
      case 'Tab':
        if (open) pick(active);
        return;
      default:
        if (e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) {
          const now = Date.now();
          typed.current = { text: (now - typed.current.at < 600 ? typed.current.text : '') + e.key.toLowerCase(), at: now };
          const from = open ? active : selected;
          const order = [...options.slice(from + 1), ...options.slice(0, from + 1)];
          const hit = order.find((o) => o.label.toLowerCase().startsWith(typed.current.text));
          if (hit) {
            const i = options.indexOf(hit);
            if (open) setActive(i);
            else onChange(hit.value);
          }
        }
    }
  };

  return (
    <div className={`sow-select${open ? ' is-open' : ''}`} ref={root}>
      <button
        type="button"
        role="combobox"
        className="sow-select__btn"
        aria-label={label}
        aria-haspopup="listbox"
        aria-expanded={open}
        aria-controls={`${id}-list`}
        aria-activedescendant={open ? `${id}-${active}` : undefined}
        onClick={() => (open ? setOpen(false) : show())}
        onKeyDown={onKey}
      >
        {icon}
        <span className="sow-select__value">{options[selected]?.label}</span>
        <Chevron dir={open ? 'up' : 'down'} size={14} />
      </button>
      {open && (
        <ul id={`${id}-list`} ref={list} role="listbox" aria-label={label} className="sow-select__menu" tabIndex={-1}>
          {options.map((o, i) => (
            <li
              key={o.value}
              id={`${id}-${i}`}
              role="option"
              aria-selected={i === selected}
              className={`sow-select__opt${i === active ? ' is-active' : ''}${i === selected ? ' is-selected' : ''}`}
              onMouseEnter={() => setActive(i)}
              onMouseDown={(e) => e.preventDefault()}
              onClick={() => pick(i)}
            >
              <span>{o.label}</span>
              {i === selected && <Icon name="check" size={15} />}
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
