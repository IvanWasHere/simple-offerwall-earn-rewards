import { useEffect, useRef, useState } from 'react';
import { MediaPicker } from './MediaPicker';

/* Minimal typings for WordPress's editor API (wp_enqueue_editor() in ThemeService::enqueueAdmin). */
interface TinyEditor {
  getContent(): string;
  setContent(html: string): void;
  insertContent(html: string): void;
  isHidden(): boolean;
  on(events: string, cb: () => void): void;
}
interface WpEditorApi {
  initialize(id: string, settings: Record<string, unknown>): void;
  remove(id: string): void;
}
declare global {
  interface Window {
    wp?: { editor?: WpEditorApi };
    tinymce?: { get(id: string): TinyEditor | null };
  }
}

const TOOLBAR = 'formatselect,bold,italic,underline,forecolor,link,unlink,bullist,numlist,alignleft,aligncenter,alignright,removeformat,undo,redo';
const escAttr = (s: string) => s.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');

/**
 * WYSIWYG field on WordPress's own editor (TinyMCE with a Visual/Text switch). Falls back to a plain HTML
 * textarea if the editor scripts are not available. The server sanitizes the HTML (wp_kses_post).
 */
export function Wysiwyg({ id, value, onChange, rows = 8 }: { id: string; value: string; onChange: (html: string) => void; rows?: number }) {
  const [ready, setReady] = useState(() => !!window.wp?.editor);
  const [picking, setPicking] = useState(false);
  const emitRef = useRef(onChange);
  emitRef.current = onChange;
  const lastRef = useRef(value); // last HTML we emitted or loaded, to tell our own edits from outside changes (Discard)
  const areaRef = useRef<HTMLTextAreaElement>(null);

  // the editor scripts print in the page footer; wait for them briefly
  useEffect(() => {
    if (ready) return;
    let tries = 0;
    const t = window.setInterval(() => {
      if (window.wp?.editor) {
        setReady(true);
        window.clearInterval(t);
      } else if (++tries > 40) {
        window.clearInterval(t);
      }
    }, 250);
    return () => window.clearInterval(t);
  }, [ready]);

  const emit = (html: string) => {
    lastRef.current = html;
    emitRef.current(html);
  };

  useEffect(() => {
    const api = window.wp?.editor;
    if (!ready || !api) return;
    api.initialize(id, {
      tinymce: {
        wpautop: true,
        toolbar1: TOOLBAR,
        toolbar2: '',
        setup(ed: TinyEditor) {
          ed.on('input keyup change undo redo ExecCommand', () => {
            const html = ed.getContent();
            if (html !== lastRef.current) emit(html);
          });
        },
      },
      quicktags: true,
      mediaButtons: false,
    });
    const area = areaRef.current;
    const onText = () => area && area.value !== lastRef.current && emit(area.value); // Text (HTML) tab
    area?.addEventListener('input', onText);
    return () => {
      area?.removeEventListener('input', onText);
      api.remove(id);
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [ready, id]);

  // outside change (e.g. Discard): push it into the editor
  useEffect(() => {
    if (value === lastRef.current) return;
    lastRef.current = value;
    const ed = window.tinymce?.get(id);
    if (ed) ed.setContent(value);
    if (areaRef.current) areaRef.current.value = value;
  }, [value, id]);

  const insertImage = (url: string, alt: string) => {
    const html = `<img src="${escAttr(url)}" alt="${escAttr(alt)}" />`;
    const ed = window.tinymce?.get(id);
    if (ed && !ed.isHidden()) {
      ed.insertContent(html);
      emit(ed.getContent());
    } else if (areaRef.current) {
      const a = areaRef.current;
      const pos = a.selectionStart ?? a.value.length;
      a.value = a.value.slice(0, pos) + html + a.value.slice(pos);
      emit(a.value);
    }
  };

  return (
    <div className="sow-wysiwyg">
      <div className="sow-row sow-row--tight">
        <button type="button" className="sow-btn sow-btn--xs" onClick={() => setPicking(true)}>
          Add image
        </button>
      </div>
      {ready ? (
        <textarea key="wp" id={id} ref={areaRef} rows={rows} defaultValue={value} className="wp-editor-area" />
      ) : (
        <textarea key="plain" id={id} ref={areaRef} rows={rows} className="sow-mono" value={value} placeholder="HTML" onChange={(e) => emit(e.target.value)} />
      )}
      <MediaPicker
        open={picking}
        onClose={() => setPicking(false)}
        onSelect={(m) => {
          setPicking(false);
          insertImage(m.url, m.title || '');
        }}
        title="Insert an image"
      />
    </div>
  );
}
