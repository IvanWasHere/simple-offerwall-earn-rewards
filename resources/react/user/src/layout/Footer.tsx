import type { CSSProperties } from 'react';
import { Wordmark } from '../components/brand';
import { config } from '../config';

/** Portal footer: brand block (default or the admin's WYSIWYG text), the admin's own links (Settings → General → Footer links) and the copyright bar. */
export function Footer() {
  const links = config.footerLinks;
  return (
    <footer className="sow-footer">
      <div className="sow-footer__inner">
        {config.footerBrandHtml ? (
          // admin-authored HTML from Settings → General → Footer text, sanitized with wp_kses_post on save and on output
          <div className="sow-footer__brand sow-footer__brand--custom" dangerouslySetInnerHTML={{ __html: config.footerBrandHtml }} />
        ) : (
          <div className="sow-footer__brand">
            <Wordmark />
            <p className="sow-footer__tag">Get rewarded for your time: surveys, apps and games that pay out in {config.currencyPlural.toLowerCase()}.</p>
          </div>
        )}
        {links.length > 0 && (
          <nav className="sow-footer__cols" aria-label="Footer" style={{ '--sow-footer-cols': 1 } as CSSProperties}>
            <div>
              {config.footerLinksTitle && <h3>{config.footerLinksTitle}</h3>}
              {links.map((l, i) => (
                <a key={i} href={l.url} {...(l.new_tab ? { target: '_blank', rel: 'noopener noreferrer' } : {})}>
                  {l.label}
                </a>
              ))}
            </div>
          </nav>
        )}
      </div>
      <div className="sow-footer__bar">
        <span>
          &copy; {new Date().getFullYear()} {config.siteName}. All rights reserved.
        </span>
      </div>
    </footer>
  );
}
