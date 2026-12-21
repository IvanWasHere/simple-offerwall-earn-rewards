import { useState } from 'react';
import { safeUrl } from '../format';

const EMPTY = 'M4 5h16v14H4zM4 15l4-4 4 4 3-3 5 5M15.500 9.500h.01';
const BROKEN = 'M12 9v4M12 16.500h.01M10.300 3.900 2.400 18a2 2 0 0 0 1.700 3h15.800a2 2 0 0 0 1.700-3L13.700 3.900a2 2 0 0 0-3.400 0z';

function Glyph({ d }: { d: string }) {
  return (
    <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">
      <path d={d} fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" />
    </svg>
  );
}

function Loaded({ src, alt }: { src: string; alt: string }) {
  const [failed, setFailed] = useState(false);
  if (failed) {
    return (
      <span className="sow-imgpreview is-broken" role="img" aria-label="Image could not be loaded" title="Image could not be loaded: check the URL (the file must exist and allow embedding)">
        <Glyph d={BROKEN} />
      </span>
    );
  }
  return (
    <span className="sow-imgpreview">
      <img src={src} alt={alt} onError={() => setFailed(true)} />
    </span>
  );
}

/** Small preview next to an image URL field: the image, a placeholder when empty, a warning when it fails to load. */
export function ImagePreview({ url, alt = '' }: { url: string; alt?: string }) {
  const src = safeUrl(url.trim());
  if (!src) {
    return (
      <span className="sow-imgpreview is-empty" title={url.trim() ? 'Not a valid image URL' : 'No image'}>
        <Glyph d={url.trim() ? BROKEN : EMPTY} />
      </span>
    );
  }
  // key: a new URL gets a fresh load attempt
  return <Loaded key={src} src={src} alt={alt} />;
}
