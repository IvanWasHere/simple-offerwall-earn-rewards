import { getClientHints } from '../api/client';

export interface Fingerprint {
  ua: string;
  screen: string;
  tz: string;
  language: string;
  canvas: string;
  client_hints: Record<string, unknown> | null;
}

async function sha256Hex(input: string): Promise<string> {
  if (!window.crypto || !window.crypto.subtle) return '';
  const buf = await window.crypto.subtle.digest('SHA-256', new TextEncoder().encode(input));
  return Array.from(new Uint8Array(buf))
    .map((b) => b.toString(16).padStart(2, '0'))
    .join('');
}

function canvasString(): string {
  try {
    const c = document.createElement('canvas');
    c.width = 240;
    c.height = 60;
    const ctx = c.getContext('2d');
    if (!ctx) return '';
    ctx.textBaseline = 'top';
    ctx.font = "16px 'Arial'";
    ctx.fillStyle = '#f60';
    ctx.fillRect(100, 1, 62, 20);
    ctx.fillStyle = '#069';
    ctx.fillText('SimpleOfferwall \u{1F381} fp', 2, 15);
    ctx.fillStyle = 'rgba(102, 204, 0, 0.7)';
    ctx.fillText('SimpleOfferwall \u{1F381} fp', 4, 17);
    ctx.beginPath();
    ctx.arc(50, 30, 20, 0, Math.PI * 2);
    ctx.stroke();
    return c.toDataURL();
  } catch {
    return '';
  }
}

let cached: Promise<Fingerprint> | null = null;

/** §8.1 device fingerprint sent on register/login. */
export function getFingerprint(): Promise<Fingerprint> {
  if (!cached) {
    cached = (async () => {
      let tz = '';
      try {
        tz = Intl.DateTimeFormat().resolvedOptions().timeZone || '';
      } catch {
        tz = '';
      }
      const langs = navigator.languages && navigator.languages.length ? navigator.languages.join(',') : navigator.language || '';
      const canvasData = canvasString();
      return {
        ua: navigator.userAgent,
        screen: `${screen.width}x${screen.height}x${screen.colorDepth}`,
        tz,
        language: langs,
        canvas: canvasData ? await sha256Hex(canvasData) : '',
        client_hints: await getClientHints(),
      };
    })();
  }
  return cached;
}

export async function getRecaptchaToken(siteKey: string, action: string): Promise<string | undefined> {
  const g = window.grecaptcha;
  if (!siteKey || !g) return undefined;
  try {
    return await new Promise<string>((resolve, reject) => {
      g.ready(() => {
        g.execute(siteKey, { action }).then(resolve, reject);
      });
    });
  } catch {
    return undefined;
  }
}
