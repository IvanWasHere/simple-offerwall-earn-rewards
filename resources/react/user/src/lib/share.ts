import { config } from '../config';

/** Page that opens one offer. It holds no login: the user signs in on the other device. */
export function offerUrl(id: number | string, origin = window.location.origin): string {
  const base = config.userBaseUrl === '/' ? '' : config.userBaseUrl;
  return `${origin}${base}/offers?offer=${encodeURIComponent(String(id))}`;
}

/** ["iphone", "ipad"] → "an iPhone or iPad" */
export function deviceNames(openOn: string[]): string {
  const has = (k: string) => openOn.includes(k);
  const pair = (a: string, b: string, both: string, onlyA: string, onlyB: string) => (has(a) && has(b) ? both : has(a) ? onlyA : has(b) ? onlyB : '');
  const names = [
    pair('android_phone', 'android_tablet', 'an Android device', 'an Android phone', 'an Android tablet'),
    pair('iphone', 'ipad', 'an iPhone or iPad', 'an iPhone', 'an iPad'),
    pair('windows', 'mac', 'a computer', 'a Windows computer', 'a Mac'),
  ].filter(Boolean);
  if (!names.length) return 'another device';
  return names.length === 1 ? names[0] : `${names.slice(0, -1).join(', ')} or ${names[names.length - 1]}`;
}
