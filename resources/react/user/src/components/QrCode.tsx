import { useMemo } from 'react';
import qrcode from 'qrcode-generator';

/** QR code rendered as SVG rects (no innerHTML). */
export function QrCode({ text, size = 140, label }: { text: string; size?: number; label?: string }) {
  const cells = useMemo(() => {
    const qr = qrcode(0, 'M');
    qr.addData(text);
    qr.make();
    const n = qr.getModuleCount();
    const rects: string[] = [];
    for (let r = 0; r < n; r++) {
      for (let c = 0; c < n; c++) {
        if (qr.isDark(r, c)) rects.push(`M${c + 2} ${r + 2}h1v1h-1z`);
      }
    }
    return { n, d: rects.join('') };
  }, [text]);
  const view = cells.n + 4;
  return (
    <svg className="sow-qr" width={size} height={size} viewBox={`0 0 ${view} ${view}`} role="img" aria-label={label || `QR code for ${text}`} shapeRendering="crispEdges">
      <rect width={view} height={view} fill="#fff" />
      <path d={cells.d} fill="#000" />
    </svg>
  );
}
