/* Claiming rewards: shared by the Rewards, Wallet and Home pages. */
import { useState, type FormEvent } from 'react';
import { api, errorMessage } from '../api/client';
import { useAuth } from '../auth/AuthContext';
import { config } from '../config';
import { num } from '../lib/format';
import { useToast } from './Toast';
import { Notice } from './ui';

export function PromoCodeForm({ autoFocus, onDone }: { autoFocus?: boolean; onDone?: () => void }) {
  const { refreshMe } = useAuth();
  const toast = useToast();
  const [code, setCode] = useState('');
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState<string | null>(null);

  const submit = async (e: FormEvent) => {
    e.preventDefault();
    if (!code.trim()) return;
    setBusy(true);
    setErr(null);
    try {
      const res = await api<{ ok: boolean; reward_coins: number }>('/me/bonus-code', { method: 'POST', body: { code: code.trim() } });
      toast(`Code redeemed: +${num(res.reward_coins)} ${config.currencyPlural.toLowerCase()}!`);
      setCode('');
      refreshMe();
      onDone?.();
    } catch (ex) {
      setErr(errorMessage(ex));
    } finally {
      setBusy(false);
    }
  };

  return (
    <>
      <form className="sow-inline-form__row" onSubmit={submit}>
        <input type="text" aria-label="Promo code" placeholder="Enter your code…" autoComplete="off" autoFocus={autoFocus} value={code} onChange={(e) => setCode(e.target.value)} />
        <button type="submit" className="sow-btn sow-btn--primary" disabled={busy || !code.trim()}>
          {busy ? 'Checking…' : 'Redeem'}
        </button>
      </form>
      {err && <Notice tone="error">{err}</Notice>}
    </>
  );
}
