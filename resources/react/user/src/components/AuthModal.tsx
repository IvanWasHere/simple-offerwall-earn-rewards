import { useState, type FormEvent } from 'react';
import { errorMessage } from '../api/client';
import { useAuth } from '../auth/AuthContext';
import { config } from '../config';
import { readRef } from '../auth/AuthContext';
import { Modal } from './Modal';
import { Notice } from './ui';

export function AuthModal() {
  const { authModal, closeAuth, openAuth, login, register, sessionExpired } = useAuth();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [displayName, setDisplayName] = useState('');
  const [remember, setRemember] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  if (!authModal) return null;
  const isLogin = authModal === 'login';

  const submit = async (e: FormEvent) => {
    e.preventDefault();
    setError(null);
    if (!/^\S+@\S+\.\S+$/.test(email.trim())) {
      setError('Please enter a valid email address.');
      return;
    }
    if (password.length < 8) {
      setError('Password must be at least 8 characters.');
      return;
    }
    setBusy(true);
    try {
      if (isLogin) await login(email.trim(), password, remember);
      else await register(email.trim(), password, remember, displayName);
      setPassword('');
    } catch (err) {
      setError(errorMessage(err));
    } finally {
      setBusy(false);
    }
  };

  const switchMode = () => {
    setError(null);
    openAuth(isLogin ? 'register' : 'login');
  };

  return (
    <Modal title={isLogin ? 'Log in' : 'Create your free account'} onClose={closeAuth}>
      {isLogin && sessionExpired && <Notice tone="warning">Your session has expired. Please log in again.</Notice>}
      <form className="sow-form" onSubmit={submit} noValidate>
        <div className="sow-field">
          <label htmlFor="sow-auth-email">Email</label>
          <input id="sow-auth-email" type="email" autoComplete="email" value={email} onChange={(e) => setEmail(e.target.value)} required />
        </div>
        {!isLogin && (
          <div className="sow-field">
            <label htmlFor="sow-auth-name">
              Display name <span className="sow-muted">(optional)</span>
            </label>
            <input id="sow-auth-name" type="text" autoComplete="nickname" maxLength={40} value={displayName} onChange={(e) => setDisplayName(e.target.value)} />
          </div>
        )}
        <div className="sow-field">
          <label htmlFor="sow-auth-password">Password</label>
          <input
            id="sow-auth-password"
            type="password"
            autoComplete={isLogin ? 'current-password' : 'new-password'}
            value={password}
            onChange={(e) => setPassword(e.target.value)}
            minLength={8}
            required
          />
          {!isLogin && <small className="sow-muted">At least 8 characters.</small>}
        </div>
        {config.rememberMe && (
          <label className="sow-check">
            <input type="checkbox" checked={remember} onChange={(e) => setRemember(e.target.checked)} />
            <span>Remember me on this device</span>
          </label>
        )}
        {!isLogin && readRef() && <Notice tone="success">You were invited by a friend — you'll get a welcome bonus when you sign up.</Notice>}
        {error && <Notice tone="error">{error}</Notice>}
        <button type="submit" className="sow-btn sow-btn--primary sow-btn--block" disabled={busy}>
          {busy ? 'Please wait…' : isLogin ? 'Log in' : 'Sign up'}
        </button>
        {!isLogin && config.recaptchaSiteKey && (
          <p className="sow-fine">This site is protected by reCAPTCHA and the Google Privacy Policy and Terms of Service apply.</p>
        )}
      </form>
      <p className="sow-auth-switch">
        {isLogin ? "Don't have an account?" : 'Already have an account?'}{' '}
        <button type="button" className="sow-link" onClick={switchMode}>
          {isLogin ? 'Sign up' : 'Log in'}
        </button>
      </p>
    </Modal>
  );
}
