import { useCallback, useEffect, useLayoutEffect, useRef, useState, type FormEvent } from 'react';
import { ApiError, api, errorMessage } from '../api/client';
import type { Eligibility, ShoutMessage, ShoutboxFeed } from '../api/types';
import { formatDate, relativeTime, usd } from '../lib/format';
import { ErrorBox, Notice, Spinner } from './ui';

const POLL_MS = 20000;
const PAGE = 50;

interface LocalMessage extends ShoutMessage {
  pending?: boolean;
}

/** "Earn $1.20 more and be a member 3 more days to join the chat" (§5.17). */
export function unlockHint(e: Eligibility | undefined): string {
  if (!e) return 'You cannot post in the chat yet.';
  if (e.reason === 'banned') return 'Your account cannot post in the chat.';
  if (e.reason === 'muted' || e.muted_until) {
    return e.muted_until ? `You are muted until ${formatDate(e.muted_until)}.` : 'You are muted in the chat.';
  }
  const parts: string[] = [];
  if (e.earned_left > 0) parts.push(`earn ${usd(e.earned_left)} more`);
  if (e.days_left > 0) parts.push(`be a member ${e.days_left} more day${e.days_left === 1 ? '' : 's'}`);
  if (!parts.length) return 'You cannot post in the chat yet.';
  const s = parts.join(' and ') + ' to join the chat';
  return s.charAt(0).toUpperCase() + s.slice(1) + '.';
}

function mergeById(a: LocalMessage[], b: LocalMessage[]): LocalMessage[] {
  const map = new Map<number, LocalMessage>();
  [...a, ...b].forEach((m) => map.set(m.id, m));
  return Array.from(map.values()).sort((x, y) => x.id - y.id);
}

function initial(masked: string): string {
  return (masked || '?').charAt(0).toUpperCase();
}

export function Shoutbox({ variant = 'panel' }: { variant?: 'panel' | 'page' | 'drawer' }) {
  const [messages, setMessages] = useState<LocalMessage[]>([]); // oldest first
  const [meta, setMeta] = useState<Omit<ShoutboxFeed, 'messages'> | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [olderLoading, setOlderLoading] = useState(false);
  const [hasOlder, setHasOlder] = useState(true);
  const [text, setText] = useState('');
  const [postError, setPostError] = useState<string | null>(null);
  const [, setNow] = useState(Date.now());
  const listRef = useRef<HTMLDivElement>(null);
  const stickToBottom = useRef(true);
  const preserveFrom = useRef<number | null>(null);
  const tempId = useRef(-1);

  const fetchLatest = useCallback(async (first: boolean) => {
    try {
      const feed = await api<ShoutboxFeed>('/me/shoutbox', { query: { limit: PAGE } });
      const { messages: incoming, ...rest } = feed;
      setMeta(rest);
      setMessages((prev) => {
        const pendings = prev.filter((m) => m.pending);
        const confirmed = prev.filter((m) => !m.pending);
        return [...mergeById(confirmed, incoming.slice().reverse()), ...pendings];
      });
      if (first) setHasOlder(incoming.length >= PAGE);
      setError(null);
    } catch (e) {
      if (first) setError(errorMessage(e));
    } finally {
      if (first) setLoading(false);
    }
  }, []);

  // initial load + poll every 20s while the tab is visible
  useEffect(() => {
    fetchLatest(true);
    let timer: number | undefined;
    const schedule = () => {
      window.clearInterval(timer);
      if (document.visibilityState === 'visible') {
        timer = window.setInterval(() => {
          fetchLatest(false);
          setNow(Date.now());
        }, POLL_MS);
      }
    };
    const onVis = () => {
      if (document.visibilityState === 'visible') fetchLatest(false);
      schedule();
    };
    schedule();
    document.addEventListener('visibilitychange', onVis);
    return () => {
      window.clearInterval(timer);
      document.removeEventListener('visibilitychange', onVis);
    };
  }, [fetchLatest]);

  // keep scroll position: stick to bottom for new messages, preserve offset when prepending older
  useLayoutEffect(() => {
    const el = listRef.current;
    if (!el) return;
    if (preserveFrom.current !== null) {
      el.scrollTop = el.scrollHeight - preserveFrom.current;
      preserveFrom.current = null;
    } else if (stickToBottom.current) {
      el.scrollTop = el.scrollHeight;
    }
  }, [messages]);

  const onScroll = () => {
    const el = listRef.current;
    if (el) stickToBottom.current = el.scrollHeight - el.scrollTop - el.clientHeight < 40;
  };

  const loadOlder = async () => {
    const oldest = messages.find((m) => !m.pending);
    if (!oldest) return;
    setOlderLoading(true);
    try {
      const feed = await api<ShoutboxFeed>('/me/shoutbox', { query: { before: oldest.id, limit: PAGE } });
      if (listRef.current) preserveFrom.current = listRef.current.scrollHeight - listRef.current.scrollTop;
      setMessages((prev) => {
        const pendings = prev.filter((m) => m.pending);
        return [...mergeById(prev.filter((m) => !m.pending), feed.messages.slice().reverse()), ...pendings];
      });
      setHasOlder(feed.messages.length >= PAGE);
    } catch (e) {
      setPostError(errorMessage(e));
    } finally {
      setOlderLoading(false);
    }
  };

  const maxLen = meta?.max_length || 280;
  const trimmed = text.trim();

  const send = async (e: FormEvent) => {
    e.preventDefault();
    if (!trimmed || trimmed.length > maxLen) return;
    setPostError(null);
    const id = tempId.current--;
    const optimistic: LocalMessage = { id, sender_masked: 'You', sender_color: 'var(--sow-primary)', message: trimmed, created_at: new Date().toISOString(), pending: true };
    stickToBottom.current = true;
    setMessages((prev) => [...prev, optimistic]);
    setText('');
    try {
      const res = await api<{ message: ShoutMessage }>('/me/shoutbox', { method: 'POST', body: { message: trimmed } });
      setMessages((prev) => {
        const rest = prev.filter((m) => m.id !== id);
        return res?.message?.id ? [...mergeById(rest.filter((m) => !m.pending), [res.message]), ...rest.filter((m) => m.pending)] : rest;
      });
    } catch (err) {
      setMessages((prev) => prev.filter((m) => m.id !== id));
      setText(trimmed);
      setPostError(errorMessage(err));
      if (err instanceof ApiError && err.status === 403 && err.data.eligibility) {
        const elig = err.data.eligibility as Eligibility;
        setMeta((m) => (m ? { ...m, can_post: false, eligibility: elig } : m));
      }
    }
  };

  if (meta && !meta.enabled) return null;

  return (
    <section className={`sow-shoutbox sow-shoutbox--${variant}`} aria-labelledby="sow-chat-title">
      <div className="sow-shoutbox__head">
        <h2 id="sow-chat-title" className="sow-section__title">
          Community chat
        </h2>
      </div>
      {loading ? (
        <div className="sow-center">
          <Spinner />
        </div>
      ) : error ? (
        <ErrorBox message={error} onRetry={() => fetchLatest(true)} />
      ) : (
        <>
          <div ref={listRef} className="sow-shoutbox__list" onScroll={onScroll} role="log" aria-live="polite" aria-relevant="additions">
            {hasOlder && messages.length > 0 && (
              <div className="sow-shoutbox__older">
                <button type="button" className="sow-btn sow-btn--ghost sow-btn--sm" onClick={loadOlder} disabled={olderLoading}>
                  {olderLoading ? 'Loading…' : 'Load older messages'}
                </button>
              </div>
            )}
            {messages.length === 0 && <p className="sow-muted sow-center">No messages yet. Say hi!</p>}
            {messages.map((m) => (
              <div key={m.id} className={`sow-msg${m.pending ? ' is-pending' : ''}`}>
                <span className="sow-msg__avatar" style={{ background: m.sender_color }} aria-hidden="true">
                  {initial(m.sender_masked)}
                </span>
                <div className="sow-msg__body">
                  <div className="sow-msg__meta">
                    <span className="sow-msg__name">{m.sender_masked}</span>
                    <time className="sow-muted" dateTime={m.created_at} title={formatDate(m.created_at)}>
                      {m.pending ? 'sending…' : relativeTime(m.created_at)}
                    </time>
                  </div>
                  <p className="sow-msg__text">{m.message}</p>
                </div>
              </div>
            ))}
          </div>
          {postError && <Notice tone="error">{postError}</Notice>}
          {meta?.can_post ? (
            <form className="sow-composer" onSubmit={send}>
              <label htmlFor="sow-chat-input" className="sow-sr-only">
                Message
              </label>
              <textarea
                id="sow-chat-input"
                rows={2}
                value={text}
                maxLength={maxLen}
                placeholder="Write a message…"
                onChange={(e) => setText(e.target.value)}
                onKeyDown={(e) => {
                  if (e.key === 'Enter' && !e.shiftKey) {
                    e.preventDefault();
                    e.currentTarget.form?.requestSubmit();
                  }
                }}
              />
              <div className="sow-composer__bar">
                <span className={`sow-small ${text.length > maxLen - 20 ? 'sow-text-warn' : 'sow-muted'}`} aria-live="polite">
                  {text.length}/{maxLen}
                </span>
                <button type="submit" className="sow-btn sow-btn--primary sow-btn--sm" disabled={!trimmed || trimmed.length > maxLen}>
                  Send
                </button>
              </div>
            </form>
          ) : (
            <div className="sow-composer sow-composer--locked" aria-live="polite">
              <span aria-hidden="true">{'\u{1F512}'}</span> <span>{unlockHint(meta?.eligibility)}</span>
            </div>
          )}
        </>
      )}
    </section>
  );
}
