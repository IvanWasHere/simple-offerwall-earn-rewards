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
  /** Heading of the admin-defined footer column (Settings → General → Footer links). */
  footerLinksTitle: string;
  /** Admin-defined footer links, already sanitized server-side. */
  footerLinks: FooterLink[];
  theme: string;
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
  footerLinksTitle: raw.footerLinksTitle || 'Legal',
  footerLinks: Array.isArray(raw.footerLinks) ? raw.footerLinks.filter((l) => l && l.label && /^(https?:\/\/|mailto:|tel:|\/(?![\/\\]))/i.test(l.url)) : [],
  theme: raw.theme || 'default',
};
