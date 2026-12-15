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
  theme: string;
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
  theme: raw.theme || 'default',
};
