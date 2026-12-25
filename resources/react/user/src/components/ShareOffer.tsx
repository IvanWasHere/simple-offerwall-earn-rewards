import { useState } from 'react';
import type { Offer } from '../api/types';
import { config } from '../config';
import { stripTags } from '../lib/format';
import { deviceNames, offerUrl } from '../lib/share';
import { Icon } from './brand';
import { CopyButton } from './History';
import { QrCode } from './QrCode';

const onPhone = () => /android|iphone|ipad|ipod/i.test(navigator.userAgent);

/** QR code, messengers and email for opening an offer's page on the right device. */
export function ShareOffer({ o }: { o: Pick<Offer, 'id' | 'name' | 'open_on'> }) {
  const [note, setNote] = useState('');
  const url = offerUrl(o.id);
  const text = `${stripTags(o.name)} on ${config.siteName}`;
  const e = encodeURIComponent;
  // Messenger has no web share link without a Facebook app: on a computer, copy the link and open the chats
  const messenger = async () => {
    if (onPhone()) {
      window.location.href = `fb-messenger://share/?link=${e(url)}`;
      return;
    }
    window.open('https://www.messenger.com/', '_blank', 'noopener,noreferrer');
    try {
      await navigator.clipboard.writeText(url);
      setNote('Link copied. Paste it into a Messenger chat.');
    } catch {
      setNote('Copy the link below and paste it into a Messenger chat.');
    }
  };
  const nativeShare = async () => {
    try {
      await navigator.share({ title: text, url });
    } catch {
      /* closed by the user */
    }
  };
  return (
    <div className="sow-share">
      <div className="sow-share__qr">
        <QrCode text={url} size={168} label="QR code that opens this task" />
        <p>
          Scan the code with <strong>{deviceNames(o.open_on)}</strong>, or send yourself the link. Log in there with this account to get the reward.
        </p>
      </div>
      <div className="sow-share__btns">
        <button type="button" className="sow-btn sow-btn--soft" onClick={messenger}>
          Messenger
        </button>
        <a className="sow-btn sow-btn--soft" href={`https://wa.me/?text=${e(`${text}: ${url}`)}`} target="_blank" rel="noopener noreferrer">
          WhatsApp
        </a>
        <a className="sow-btn sow-btn--soft" href={`https://t.me/share/url?url=${e(url)}&text=${e(text)}`} target="_blank" rel="noopener noreferrer">
          Telegram
        </a>
        <a className="sow-btn sow-btn--soft" href={`mailto:?subject=${e(text)}&body=${e(`Open this task on ${deviceNames(o.open_on)}:\n\n${url}`)}`}>
          Email
        </a>
        {typeof navigator.share === 'function' && (
          <button type="button" className="sow-btn sow-btn--soft" onClick={nativeShare}>
            <Icon name="arrow" size={16} /> More
          </button>
        )}
      </div>
      <p className="sow-small" role="status">
        {note}
      </p>
      <div className="sow-share__link">
        <input type="text" readOnly value={url} aria-label="Link to this task" onFocus={(ev) => ev.target.select()} />
        <CopyButton text={url} label="Copy link" />
      </div>
    </div>
  );
}
