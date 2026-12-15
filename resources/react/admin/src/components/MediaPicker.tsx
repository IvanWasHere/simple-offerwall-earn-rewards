import { useEffect, useRef, useState } from 'react';
import { api, errorMessage } from '../api';
import type { MediaItem, Paginated } from '../types';
import { useDebounced } from '../hooks';
import { Modal } from './Modal';
import { ErrorBox, Spinner } from './ui';
import { useToast } from './Toast';

const PER_PAGE = 30;
const ACCEPT = 'image/jpeg,image/png,image/gif,image/webp';

/**
 * WordPress media library picker (images only). Lists attachments via GET /admin/media and uploads new
 * images into the library via POST /admin/media, so it works in the standalone admin (token auth) too.
 */
export function MediaPicker({ open, onClose, onSelect, title = 'Choose an image' }: { open: boolean; onClose: () => void; onSelect: (m: MediaItem) => void; title?: string }) {
  const toast = useToast();
  const [search, setSearch] = useState('');
  const q = useDebounced(search);
  const [items, setItems] = useState<MediaItem[]>([]);
  const [total, setTotal] = useState(0);
  const [page, setPage] = useState(1);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [picked, setPicked] = useState<MediaItem | null>(null);
  const [uploading, setUploading] = useState(false);
  const [nonce, setNonce] = useState(0);
  const fileRef = useRef<HTMLInputElement>(null);

  useEffect(() => {
    if (!open) return;
    let alive = true;
    setLoading(true);
    setError(null);
    api
      .get<Paginated<MediaItem>>('/admin/media', { search: q, page, per_page: PER_PAGE })
      .then((r) => {
        if (!alive) return;
        setItems((cur) => (page === 1 ? r.items : [...cur, ...r.items]));
        setTotal(r.total);
      })
      .catch((e) => alive && setError(errorMessage(e)))
      .finally(() => alive && setLoading(false));
    return () => {
      alive = false;
    };
  }, [open, q, page, nonce]);
  useEffect(() => {
    if (!open) setPicked(null);
  }, [open]);

  const upload = async (file: File | undefined) => {
    if (!file) return;
    setUploading(true);
    try {
      const m = await api.upload<MediaItem>('/admin/media', file);
      setItems((cur) => [m, ...cur.filter((x) => x.id !== m.id)]);
      setTotal((t) => t + 1);
      setPicked(m);
      toast.success(`Uploaded “${m.title || m.filename}” to the media library.`);
    } catch (e) {
      toast.error(e);
    } finally {
      setUploading(false);
      if (fileRef.current) fileRef.current.value = '';
    }
  };

  return (
    <Modal
      open={open}
      onClose={onClose}
      title={title}
      size="lg"
      footer={
        <>
          <span className="sow-muted sow-small sow-media__picked">{picked ? `${picked.filename}${picked.width ? ` · ${picked.width}×${picked.height}` : ''}` : 'Click an image to select it.'}</span>
          <button className="sow-btn" onClick={onClose}>
            Cancel
          </button>
          <button className="sow-btn sow-btn--primary" disabled={!picked} onClick={() => picked && onSelect(picked)}>
            Use image
          </button>
        </>
      }
    >
      <div className="sow-toolbar">
        <input type="search" className="sow-search" placeholder="Search the media library…" value={search} onChange={(e) => (setSearch(e.target.value), setPage(1))} />
        <input ref={fileRef} type="file" accept={ACCEPT} hidden onChange={(e) => upload(e.target.files?.[0])} />
        <button className="sow-btn" disabled={uploading} onClick={() => fileRef.current?.click()}>
          {uploading ? 'Uploading…' : 'Upload image'}
        </button>
      </div>
      <ErrorBox error={error} onRetry={() => setNonce((n) => n + 1)} />
      <div
        className="sow-media"
        onDragOver={(e) => e.preventDefault()}
        onDrop={(e) => {
          e.preventDefault();
          upload(e.dataTransfer.files?.[0]);
        }}
      >
        {items.map((m) => (
          <button
            key={m.id}
            type="button"
            className={`sow-media__item${picked?.id === m.id ? ' is-picked' : ''}`}
            title={m.title || m.filename}
            onClick={() => setPicked(m)}
            onDoubleClick={() => onSelect(m)}
          >
            <img src={m.thumb} alt={m.title} loading="lazy" />
          </button>
        ))}
      </div>
      {loading && <Spinner />}
      {!loading && !error && !items.length && <p className="sow-muted">{q ? 'No images match.' : 'The media library has no images yet. Upload one, or drop a file here.'}</p>}
      {!loading && items.length < total && (
        <div className="sow-row sow-row--center">
          <button className="sow-btn sow-btn--sm" onClick={() => setPage((p) => p + 1)}>
            Load more ({total - items.length} left)
          </button>
        </div>
      )}
    </Modal>
  );
}
