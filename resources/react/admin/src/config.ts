/** Runtime contract printed by ThemeService::adminConfig() before the bundle. */
export interface SowAdminConfig {
  apiBase: string;
  nonce: string;
  page: string;
  standalone: boolean;
  adminUrl: string;
  adminBaseUrl: string;
  siteUrl: string;
  currencyPlural: string;
  usingFallbackKey: boolean;
  version: string;
  authMode: 'wp' | 'token';
  settingsOnly: boolean;
  portalAdminUrl: string;
}

declare global {
  interface Window {
    OW_EARN_REWARD_ADMIN?: Partial<SowAdminConfig>;
  }
}

const raw: Partial<SowAdminConfig> = (typeof window !== 'undefined' && window.OW_EARN_REWARD_ADMIN) || {};

export const CONFIG: SowAdminConfig = {
  apiBase: raw.apiBase || '/wp-json/simpleofferwall/v1',
  nonce: raw.nonce || '',
  page: raw.page || 'dashboard',
  standalone: !!raw.standalone,
  adminUrl: raw.adminUrl || '/wp-admin/admin.php',
  adminBaseUrl: raw.adminBaseUrl || '/survey/admin',
  siteUrl: raw.siteUrl || '/',
  currencyPlural: raw.currencyPlural || 'Coins',
  usingFallbackKey: !!raw.usingFallbackKey,
  version: raw.version || '',
  authMode: raw.authMode === 'token' ? 'token' : 'wp',
  settingsOnly: !!raw.settingsOnly,
  portalAdminUrl: raw.portalAdminUrl || '',
};

/** Absolute URL of the standalone admin (/survey/admin). */
export function standaloneUrl(): string {
  if (CONFIG.portalAdminUrl) return CONFIG.portalAdminUrl;
  return CONFIG.siteUrl.replace(/\/+$/, '') + '/' + CONFIG.adminBaseUrl.replace(/^\/+/, '').replace(/\/?$/, '/');
}

/** wp-admin page URL for a section slug. */
export function wpAdminPageUrl(slug: string): string {
  return CONFIG.adminUrl + (CONFIG.adminUrl.includes('?') ? '&' : '?') + 'page=' + encodeURIComponent(slug);
}
