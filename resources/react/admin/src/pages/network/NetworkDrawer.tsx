import { useEffect, useState } from 'react';
import { api } from '../../api';
import { useAsync } from '../../hooks';
import type { NetworkDetail, PostbackMap } from '../../types';
import { dt, int } from '../../format';
import { Drawer } from '../../components/Modal';
import { Tabs } from '../../components/Tabs';
import { Badge, ErrorBox, Spinner, StatusBadge } from '../../components/ui';
import { useToast } from '../../components/Toast';
import { useDialogs } from '../../components/Dialogs';
import { SettingsTab } from './SettingsTab';
import { PostbackTab } from './PostbackTab';
import { MappingTab, cloneMap } from './MappingTab';
import { TestTab } from './TestTab';
import { MODE_TONES } from '../Networks';

export function NetworkDrawer({ code, onClose, onChanged }: { code: string; onClose: () => void; onChanged: () => void }) {
  const toast = useToast();
  const dialogs = useDialogs();
  const res = useAsync(() => api.get<NetworkDetail>(`/admin/networks/${encodeURIComponent(code)}`), [code]);
  const [tab, setTab] = useState('settings');
  const [draft, setDraft] = useState<PostbackMap | null>(null);
  const [busy, setBusy] = useState('');
  const d = res.data;

  useEffect(() => {
    if (d) setDraft(cloneMap(d.postback_param_map ?? d.default_postback_map));
  }, [d]);

  const applyDetail = (nd: NetworkDetail) => {
    res.setData(nd);
    onChanged();
  };

  const refreshCatalog = async () => {
    setBusy('catalog');
    try {
      const r = await api.post<{ ok: boolean; count: number; expired: number; error: string | null }>(`/admin/networks/${code}/refresh-catalog`);
      if (r.ok) toast.success(`Catalog refreshed: ${int(r.count)} offers cached, ${int(r.expired)} expired.`);
      else toast.error(r.error || 'Catalog refresh failed.');
      res.reload();
      onChanged();
    } catch (e) {
      toast.error(e);
    } finally {
      setBusy('');
    }
  };
  const archive = async () => {
    if (!d) return;
    const ok = await dialogs.confirm({
      title: `Archive ${d.display_name}?`,
      message: 'This network has transactions, so it can\'t be deleted. Archiving disables it, hides it from the networks list, hides its offers from users and turns its postback URL off. Its transactions and statistics are kept. You can restore it later.',
      confirmLabel: 'Archive network',
      danger: true,
    });
    if (!ok) return;
    setBusy('archive');
    try {
      await api.post(`/admin/networks/${encodeURIComponent(code)}/archive`);
      toast.success('Network archived.');
      onChanged();
      onClose();
    } catch (e) {
      toast.error(e);
    } finally {
      setBusy('');
    }
  };
  const unarchive = async () => {
    setBusy('unarchive');
    try {
      await api.post(`/admin/networks/${encodeURIComponent(code)}/unarchive`);
      toast.success('Network restored. It is disabled — enable it when ready.');
      res.reload();
      onChanged();
    } catch (e) {
      toast.error(e);
    } finally {
      setBusy('');
    }
  };
  const remove = async () => {
    if (!d) return;
    const ok = await dialogs.confirm({
      title: `Delete ${d.display_name}?`,
      message: 'The network, its settings, credentials and cached offers are removed. Networks that already have transactions can only be disabled.',
      confirmLabel: 'Delete network',
      danger: true,
    });
    if (!ok) return;
    setBusy('delete');
    try {
      await api.del(`/admin/networks/${encodeURIComponent(code)}`);
      toast.success('Network deleted.');
      onChanged();
      onClose();
    } catch (e) {
      toast.error(e);
    } finally {
      setBusy('');
    }
  };
  const refreshProfilers = async () => {
    setBusy('profilers');
    try {
      const r = await api.post<{ ok: boolean; count: number }>(`/admin/networks/${code}/refresh-profilers`);
      toast.success(`Loaded ${int(r.count)} profiler questions.`);
    } catch (e) {
      toast.error(e);
    } finally {
      setBusy('');
    }
  };

  return (
    <Drawer
      open
      onClose={onClose}
      width={900}
      title={
        d ? (
          <span className="sow-row sow-row--wrap">
            {d.display_name} <Badge tone={MODE_TONES[d.integration_mode] || 'grey'}>{d.integration_mode}</Badge> <StatusBadge status={d.status} />
            {d.adapter_name && <span className="sow-muted sow-small">adapter: {d.adapter_name}</span>}
          </span>
        ) : (
          code
        )
      }
      actions={
        d && (
          <>
            {d.integration_mode === 'static_api' && (
              <button className="sow-btn sow-btn--sm" disabled={!!busy} onClick={refreshCatalog} title={d.last_refresh_at ? `Last refresh ${d.last_refresh_at} (${d.last_refresh_count ?? 0} offers)` : 'Never refreshed'}>
                {busy === 'catalog' ? 'Refreshing…' : 'Force refresh catalog'}
              </button>
            )}
            {d.integration_mode === 'survey_api' && (
              <button className="sow-btn sow-btn--sm" disabled={!!busy} onClick={refreshProfilers}>
                {busy === 'profilers' ? 'Loading…' : 'Refresh profiler questions'}
              </button>
            )}
            {d.archived_at ? (
              <button className="sow-btn sow-btn--sm" disabled={!!busy} onClick={unarchive}>
                {busy === 'unarchive' ? 'Restoring…' : 'Restore from archive'}
              </button>
            ) : d.has_transactions ? (
              <button className="sow-btn sow-btn--sm sow-btn--danger" disabled={!!busy} onClick={archive} title="Networks with transactions can only be archived">
                {busy === 'archive' ? 'Archiving…' : 'Archive'}
              </button>
            ) : (
              <button className="sow-btn sow-btn--sm sow-btn--danger" disabled={!!busy} onClick={remove}>
                {busy === 'delete' ? 'Deleting…' : 'Delete'}
              </button>
            )}
          </>
        )
      }
    >
      <ErrorBox error={res.error} onRetry={res.reload} />
      {!d && res.loading && <Spinner />}
      {d && (
        <>
          {d.archived_at && (
            <div className="sow-alert sow-alert--warning">
              <div className="sow-alert__body">Archived {dt(d.archived_at)}: hidden from users, offers hidden, postback disabled. Restore it to use it again.</div>
            </div>
          )}
          {d.integration_mode === 'static_api' && (
            <p className="sow-muted sow-small">
              Catalog: last refresh {dt(d.last_refresh_at)} · {d.last_refresh_count ?? 0} offers cached · interval {d.catalog_refresh_interval_sec ?? 600}s
            </p>
          )}
          <Tabs
            tabs={[
              { key: 'settings', label: 'Settings' },
              { key: 'postback', label: 'Postback' },
              { key: 'mapping', label: 'Postback mapping' },
              { key: 'test', label: 'Test postback' },
            ]}
            active={tab}
            onChange={setTab}
          />
          <div className="sow-tabpane">
            {tab === 'settings' && <SettingsTab detail={d} onSaved={applyDetail} />}
            {tab === 'postback' && <PostbackTab detail={d} onSaved={applyDetail} reload={res.reload} />}
            {tab === 'mapping' && draft && <MappingTab detail={d} draft={draft} setDraft={setDraft} onSaved={applyDetail} />}
            {tab === 'test' && <TestTab detail={d} draft={draft} />}
          </div>
        </>
      )}
    </Drawer>
  );
}
