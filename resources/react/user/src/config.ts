/** window.SOW_CONFIG printed by ThemeService::userConfig() before the bundle. */
export interface SowConfig {
  apiBase: string;
  userBaseUrl: string;
  siteName: string;
  currency: string;
  currencySingular: string;
  currencyPlural: string;
  usdToCurrency: number;
  rememberMe: boolean;
  recaptchaSiteKey: string;
  shoutboxEnabled: boolean;
  /** Footer brand block HTML from the admin's WYSIWYG (sanitized server-side); '' = default logo + tagline. */
  footerBrandHtml: string;
  /** Heading of the admin-defined footer column (Settings → General → Footer links). */
  footerLinksTitle: string;
  /** Admin-defined footer links, already sanitized server-side. */
  footerLinks: FooterLink[];
  /** Help center questions; answers are sanitized HTML with {currency} / {rate} placeholders. */
  faq: FaqItem[];
  /** Total leaderboard prize coins per period; 0 = prizes are off. */
  racePrizes: { daily: number; monthly: number };
  theme: string;
}

export interface FaqItem {
  question: string;
  answer: string;
}

export interface FooterLink {
  label: string;
  url: string;
  new_tab: boolean;
}

declare global {
  interface Window {
    SOW_CONFIG?: Partial<SowConfig>;
    grecaptcha?: {
      ready: (cb: () => void) => void;
      execute: (siteKey: string, opts: { action: string }) => Promise<string>;
    };
  }
}

const raw: Partial<SowConfig> = (typeof window !== 'undefined' && window.SOW_CONFIG) || {};

function trimSlash(s: string): string {
  return s.replace(/\/+$/, '');
}

export const config: SowConfig = {
  apiBase: trimSlash(raw.apiBase || '/wp-json/simpleofferwall/v1'),
  userBaseUrl: trimSlash(raw.userBaseUrl || '/surveys') || '/',
  siteName: raw.siteName || 'Rewards',
  currency: raw.currency || 'USD',
  currencySingular: raw.currencySingular || 'Coin',
  currencyPlural: raw.currencyPlural || 'Coins',
  usdToCurrency: Number(raw.usdToCurrency) > 0 ? Number(raw.usdToCurrency) : 100,
  rememberMe: !!raw.rememberMe,
  recaptchaSiteKey: raw.recaptchaSiteKey || '',
  shoutboxEnabled: raw.shoutboxEnabled !== false,
  footerBrandHtml: typeof raw.footerBrandHtml === 'string' ? raw.footerBrandHtml : '',
  footerLinksTitle: typeof raw.footerLinksTitle === 'string' ? raw.footerLinksTitle : 'Legal', // '' = no heading
  footerLinks: Array.isArray(raw.footerLinks) ? raw.footerLinks.filter((l) => l && l.label && /^(https?:\/\/|mailto:|tel:|\/(?![\/\\]))/i.test(l.url)) : [],
  faq: Array.isArray(raw.faq) ? raw.faq.filter((f) => f && typeof f.question === 'string' && typeof f.answer === 'string') : [],
  racePrizes: { daily: Number(raw.racePrizes?.daily) || 0, monthly: Number(raw.racePrizes?.monthly) || 0 },
  theme: raw.theme || 'default',
};
