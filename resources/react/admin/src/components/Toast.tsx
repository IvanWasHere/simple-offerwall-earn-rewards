import { createContext, useCallback, useContext, useMemo, useRef, useState, type ReactNode } from 'react';
import { errorMessage } from '../api';

type Kind = 'success' | 'error' | 'info';
interface ToastItem {
  id: number;
  kind: Kind;
  text: string;
}

interface ToastApi {
  push: (text: string, kind?: Kind) => void;
  success: (text: string) => void;
  error: (e: unknown) => void;
  info: (text: string) => void;
}

const Ctx = createContext<ToastApi | null>(null);

export function ToastProvider({ children }: { children: ReactNode }) {
  const [items, setItems] = useState<ToastItem[]>([]);
  const seq = useRef(0);
  const dismiss = useCallback((id: number) => setItems((l) => l.filter((t) => t.id !== id)), []);
  const push = useCallback(
    (text: string, kind: Kind = 'info') => {
      const id = ++seq.current;
      setItems((l) => [...l.slice(-4), { id, kind, text }]);
      setTimeout(() => dismiss(id), kind === 'error' ? 8000 : 4000);
    },
    [dismiss],
  );
  const value = useMemo<ToastApi>(
    () => ({
      push,
      success: (t) => push(t, 'success'),
      error: (e) => push(errorMessage(e), 'error'),
      info: (t) => push(t, 'info'),
    }),
    [push],
  );
  return (
    <Ctx.Provider value={value}>
      {children}
      <div className="sow-toasts" role="status" aria-live="polite">
        {items.map((t) => (
          <div key={t.id} className={`sow-toast sow-toast--${t.kind}`}>
            <span>{t.text}</span>
            <button type="button" className="sow-toast__x" aria-label="Dismiss" onClick={() => dismiss(t.id)}>
              ×
            </button>
          </div>
        ))}
      </div>
    </Ctx.Provider>
  );
}

export function useToast(): ToastApi {
  const v = useContext(Ctx);
  if (!v) throw new Error('useToast outside ToastProvider');
  return v;
}
