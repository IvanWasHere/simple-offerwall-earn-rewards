import { createContext, useCallback, useContext, useRef, useState, type ReactNode } from 'react';
import { Modal } from './Modal';

interface ConfirmOpts {
  title: string;
  message?: ReactNode;
  confirmLabel?: string;
  danger?: boolean;
}

interface PromptOpts extends ConfirmOpts {
  label: string;
  defaultValue?: string;
  required?: boolean;
  multiline?: boolean;
  placeholder?: string;
  /** Require the user to type exactly this text. */
  mustEqual?: string;
}

interface DialogApi {
  confirm: (o: ConfirmOpts) => Promise<boolean>;
  prompt: (o: PromptOpts) => Promise<string | null>;
}

type State = { kind: 'confirm'; opts: ConfirmOpts } | { kind: 'prompt'; opts: PromptOpts } | null;

const Ctx = createContext<DialogApi | null>(null);

export function DialogProvider({ children }: { children: ReactNode }) {
  const [state, setState] = useState<State>(null);
  const [value, setValue] = useState('');
  const resolver = useRef<((v: string | boolean | null) => void) | null>(null);

  const close = useCallback((result: string | boolean | null) => {
    resolver.current?.(result);
    resolver.current = null;
    setState(null);
  }, []);

  const confirm = useCallback(
    (opts: ConfirmOpts) =>
      new Promise<boolean>((resolve) => {
        resolver.current = (v) => resolve(v === true);
        setState({ kind: 'confirm', opts });
      }),
    [],
  );
  const prompt = useCallback(
    (opts: PromptOpts) =>
      new Promise<string | null>((resolve) => {
        resolver.current = (v) => resolve(typeof v === 'string' ? v : null);
        setValue(opts.defaultValue || '');
        setState({ kind: 'prompt', opts });
      }),
    [],
  );

  const p = state?.kind === 'prompt' ? state.opts : null;
  const invalid = !!p && ((p.required && value.trim() === '') || (p.mustEqual !== undefined && value !== p.mustEqual));
  const submit = () => {
    if (!state) return;
    if (state.kind === 'confirm') close(true);
    else if (!invalid) close(value);
  };

  return (
    <Ctx.Provider value={{ confirm, prompt }}>
      {children}
      <Modal
        open={!!state}
        size="sm"
        title={state?.opts.title || ''}
        onClose={() => close(state?.kind === 'confirm' ? false : null)}
        footer={
          <>
            <button type="button" className="sow-btn" onClick={() => close(state?.kind === 'confirm' ? false : null)}>
              Cancel
            </button>
            <button type="button" className={`sow-btn ${state?.opts.danger ? 'sow-btn--danger' : 'sow-btn--primary'}`} disabled={invalid} onClick={submit}>
              {state?.opts.confirmLabel || 'Confirm'}
            </button>
          </>
        }
      >
        {state?.opts.message && <div className="sow-dialog-msg">{state.opts.message}</div>}
        {p && (
          <form
            onSubmit={(e) => {
              e.preventDefault();
              submit();
            }}
          >
            <label className="sow-field">
              <span className="sow-field__label">
                {p.label}
                {p.required && <em className="sow-req">*</em>}
              </span>
              {p.multiline ? (
                <textarea autoFocus rows={4} value={value} placeholder={p.placeholder} onChange={(e) => setValue(e.target.value)} />
              ) : (
                <input autoFocus type="text" value={value} placeholder={p.placeholder} onChange={(e) => setValue(e.target.value)} />
              )}
            </label>
          </form>
        )}
      </Modal>
    </Ctx.Provider>
  );
}

export function useDialogs(): DialogApi {
  const v = useContext(Ctx);
  if (!v) throw new Error('useDialogs outside DialogProvider');
  return v;
}
