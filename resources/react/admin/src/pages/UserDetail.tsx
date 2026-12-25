import { useState, type ReactNode } from 'react';
import { Link, useParams } from 'react-router-dom';
import { api } from '../api';
import { useAsync } from '../hooks';
import type { AdminUser, ClickRow, Device, FraudEvent, IpRow, Payout, Session, TaskPayouts, Ticket, Transaction } from '../types';
import { dt, money, money4, shortHash, truthy, relAge, parseMysql } from '../format';
import { DataTable, Pagination, type Column } from '../components/Table';
import { Badge, Card, CopyButton, ErrorBox, KV, PageHeader, RoleChip, Spinner, StatusBadge, Toggle } from '../components/ui';
import { Tabs } from '../components/Tabs';
import { Modal } from '../components/Modal';
import { TaskPayoutPanel } from '../components/TaskPayoutPanel';
import { JsonToggle } from '../components/JsonView';
import { useToast } from '../components/Toast';
import { useDialogs } from '../components/Dialogs';
import { EditUserModal, GrantRewardModal, MuteModal, useBlockUser } from './userDialogs';

const TABS = [
  { key: 'overview', label: 'Overview' },
  { key: 'offers-clicked', label: 'Clicked offers' },
  { key: 'earnings', label: 'Earnings' },
  { key: 'payouts', label: 'Payouts' },
  { key: 'devices', label: 'Devices' },
  { key: 'ip-addresses', label: 'IP addresses' },
  { key: 'fraud', label: 'Fraud' },
  { key: 'sessions', label: 'Sessions' },
  { key: 'tickets', label: 'Tickets' },
];

interface TabResponse<T> {
  items: T[];
  total?: number;
  page?: number;
  per_page?: number;
}

/** Generic lazily-loaded tab with optional server pagination. */
function TabTable<T>({ userId, tab, columns, rowKey, paged, expanded, reloadKey }: { userId: number; tab: string; columns: Column<T>[]; rowKey: (r: T) => string | number; paged?: boolean; expanded?: (r: T) => ReactNode | null; reloadKey?: number }) {
  const [page, setPage] = useState(1);
  const perPage = 25;
  const res = useAsync(() => api.get<TabResponse<T>>(`/admin/users/${userId}/tab/${tab}`, paged ? { page, per_page: perPage } : undefined), [userId, tab, page, reloadKey]);
  return (
    <>
      <ErrorBox error={res.error} onRetry={res.reload} />
      <DataTable columns={columns} rows={res.data?.items || []} rowKey={rowKey} loading={res.loading} expanded={expanded} />
      {paged && res.data && (
        <Pagination page={page} perPage={perPage} total={typeof res.data.total === 'number' ? res.data.total : null} hasMore={res.data.items.length >= perPage} onPage={setPage} />
      )}
    </>
  );
}

function Overview({ u }: { u: AdminUser }) {
  return (
    <div className="sow-grid sow-grid--2">
      <Card title="Profile">
        <KV
          items={[
            ['User ID', `#${u.id}`],
            ['Email', u.email],
            ['Display name', u.display_name],
            [
              'External identifier',
              <span className="sow-row sow-row--tight">
                <code>{u.external_identifier}</code>
                <CopyButton text={u.external_identifier} />
              </span>,
            ],
            ['Role', <RoleChip role={u.role || 'user'} />],
            ['Status', <StatusBadge status={u.status} />],
            ['Ban reason', u.ban_reason],
            ['Country', u.country_code],
            ['Signup IP', u.signup_ip ? <code>{u.signup_ip}</code> : null],
            ['Signed up', dt(u.created_at)],
            ['Last login', dt(u.last_login_at)],
            ['Profile completed', dt(u.profile_completed_at)],
            ['Created by admin', u.created_by_admin ? 'Yes' : 'No'],
            ['Shoutbox muted until', u.shoutbox_muted_until],
            ['Internal note', u.admin_note],
          ]}
        />
      </Card>
      <Card title="Balances">
        <KV
          items={[
            ['Balance', <strong>{money4(u.balance)}</strong>],
            ['Pending', money4(u.pending_balance)],
            ['Lifetime earned', money4(u.lifetime_earned)],
            ['Lifetime paid out', money4(u.lifetime_paid_out)],
            ['Payout method', u.payout_method],
            ['Payout address', u.payout_address ? <code>{u.payout_address}</code> : null],
          ]}
        />
      </Card>
    </div>
  );
}

function TaskPayoutsModal({ userId, offer, onClose, onPaid }: { userId: number; offer: ClickRow; onClose: () => void; onPaid: () => void }) {
  const res = useAsync(() => api.get<TaskPayouts>(`/admin/users/${userId}/task-payouts`, { network: offer.network, campaign_id: Number(offer.campaign_id) }), [userId, offer]);
  return (
    <Modal open size="lg" title={`Task payouts · ${offer.name}`} onClose={onClose}>
      <ErrorBox error={res.error} onRetry={res.reload} />
      {res.data ? (
        <TaskPayoutPanel
          userId={userId}
          data={res.data}
          onPaid={(d) => {
            res.setData(d);
            onPaid();
          }}
        />
      ) : (
        res.loading && <Spinner />
      )}
    </Modal>
  );
}

export function UserDetailPage() {
  const { id } = useParams();
  const userId = Number(id);
  const toast = useToast();
  const { confirm } = useDialogs();
  const block = useBlockUser();
  const user = useAsync(() => api.get<AdminUser>(`/admin/users/${userId}`), [userId]);
  const [tab, setTab] = useState('overview');
  const [visited, setVisited] = useState<Set<string>>(new Set(['overview']));
  const [dialog, setDialog] = useState<'grant' | 'mute' | 'edit' | null>(null);
  const [taskOffer, setTaskOffer] = useState<ClickRow | null>(null);
  const [reload, setReload] = useState<Record<string, number>>({});
  const u = user.data;

  const bump = (k: string) => setReload((r) => ({ ...r, [k]: (r[k] || 0) + 1 }));
  const go = (k: string) => {
    setTab(k);
    setVisited((v) => new Set(v).add(k));
  };

  const toggleDevice = async (d: Device) => {
    const banned = !truthy(d.is_banned);
    if (banned && !(await confirm({ title: 'Ban this device?', message: `Postbacks from device #${d.id} will be voided by the "banned device" rule.`, danger: true, confirmLabel: 'Ban device' }))) return;
    try {
      await api.post(`/admin/users/${userId}/devices/${d.id}/ban`, { banned });
      toast.success(banned ? 'Device banned.' : 'Device unbanned.');
      bump('devices');
    } catch (e) {
      toast.error(e);
    }
  };
  const revokeSession = async (s: Session) => {
    if (!(await confirm({ title: 'Revoke session?', message: `The user will be logged out on ${s.user_agent || 'this device'} (${s.ip}).`, danger: true, confirmLabel: 'Revoke' }))) return;
    try {
      await api.post(`/admin/users/${userId}/sessions/${s.id}/revoke`);
      toast.success('Session revoked.');
      bump('sessions');
    } catch (e) {
      toast.error(e);
    }
  };

  const panes: Record<string, ReactNode> = {
    overview: u ? <Overview u={u} /> : null,
    'offers-clicked': (
      <TabTable<ClickRow>
        userId={userId}
        tab="offers-clicked"
        paged
        rowKey={(r) => `${r.campaign_type}-${r.campaign_id}-${r.at}-${r.event}`}
        columns={[
          { key: 'name', header: 'Offer / survey', render: (r) => <span className="sow-strong">{r.name}</span> },
          { key: 'net', header: 'Network', render: (r) => <Badge tone="blue">{r.network}</Badge> },
          { key: 'type', header: 'Type', render: (r) => <Badge>{r.campaign_type}</Badge> },
          { key: 'event', header: 'Event', render: (r) => r.event },
          { key: 'at', header: 'When', render: (r) => dt(r.at) },
          { key: 'dev', header: 'Device', render: (r) => (r.device_id ? `#${r.device_id}` : '—') },
          { key: 'ip', header: 'IP', render: (r) => r.ip || '—' },
          { key: 'conv', header: 'Converted', render: (r) => (r.conversion_status ? <StatusBadge status={r.conversion_status} /> : <span className="sow-muted">no</span>) },
          { key: 'reward', header: 'Reward', align: 'right', render: (r) => money4(r.reward_usd) },
          {
            key: 'link',
            header: '',
            render: (r) => (
              <span className="sow-row">
                {r.campaign_type === 'offer' && (
                  <button type="button" className="sow-btn sow-btn--xs" onClick={() => setTaskOffer(r)}>
                    Pay tasks
                  </button>
                )}
                <Link className="sow-btn sow-btn--xs" to={`/campaigns/${r.network}/${r.campaign_id}`}>
                  Campaign
                </Link>
              </span>
            ),
          },
        ]}
      />
    ),
    earnings: (
      <TabTable<Transaction>
        userId={userId}
        tab="earnings"
        paged
        reloadKey={reload.earnings}
        rowKey={(r) => String(r.id)}
        columns={[
          { key: 'id', header: 'Tx', render: (r) => `#${r.id}` },
          { key: 'net', header: 'Network', render: (r) => <Badge tone="blue">{r.network}</Badge> },
          { key: 'name', header: 'Campaign', render: (r) => r.offer_name || (r.offer_id ? `#${r.offer_id}` : '—') },
          { key: 'type', header: 'Type', render: (r) => <StatusBadge status={r.type} /> },
          { key: 'cb', header: 'Callback', render: (r) => r.callback_type || '—' },
          { key: 'payout', header: 'Payout', align: 'right', render: (r) => money4(r.payout_usd) },
          { key: 'reward', header: 'Reward', align: 'right', render: (r) => money4(r.reward_usd) },
          { key: 'status', header: 'Status', render: (r) => <StatusBadge status={r.status} /> },
          { key: 'at', header: 'Created', render: (r) => dt(r.created_at) },
          { key: 'raw', header: 'Payload', render: (r) => <JsonToggle value={r.raw_payload} /> },
        ]}
      />
    ),
    payouts: (
      <TabTable<Payout>
        userId={userId}
        tab="payouts"
        paged
        rowKey={(r) => r.id}
        columns={[
          { key: 'id', header: 'ID', render: (r) => `#${r.id}` },
          { key: 'method', header: 'Method', render: (r) => r.method },
          { key: 'amount', header: 'Amount', align: 'right', render: (r) => money(r.amount_usd) },
          { key: 'fee', header: 'Fee', align: 'right', render: (r) => money(r.fee_usd) },
          { key: 'dest', header: 'Destination', render: (r) => (r.destination ? <code>{r.destination}</code> : '—') },
          { key: 'status', header: 'Status', render: (r) => <StatusBadge status={r.status} /> },
          {
            key: 'timeline',
            header: 'Timeline',
            render: (r) => (
              <span className="sow-small">
                req {dt(r.requested_at)}
                {r.approved_at && ` → appr ${dt(r.approved_at)}`}
                {r.processed_at && ` → ${r.status} ${dt(r.processed_at)}`}
              </span>
            ),
          },
          { key: 'reason', header: 'Rejection / ext. id', render: (r) => r.rejection_reason || r.external_payout_id || '—' },
        ]}
      />
    ),
    devices: (
      <TabTable<Device>
        userId={userId}
        tab="devices"
        reloadKey={reload.devices}
        rowKey={(r) => String(r.id)}
        columns={[
          { key: 'id', header: 'ID', render: (r) => `#${r.id}${truthy(r.is_first_device) ? ' (first)' : ''}` },
          { key: 'fp', header: 'Fingerprint', render: (r) => <code title={r.fingerprint_hash}>{shortHash(r.fingerprint_hash)}</code> },
          { key: 'ua', header: 'User agent', className: 'sow-wrap', render: (r) => <span className="sow-small">{r.user_agent || '—'}</span> },
          { key: 'hints', header: 'Client hints', render: (r) => <JsonToggle value={r.client_hints} /> },
          { key: 'ip', header: 'IP', render: (r) => <code>{r.ip}</code> },
          { key: 'country', header: 'Country', render: (r) => r.ip_country || '—' },
          { key: 'vpn', header: 'VPN', render: (r) => (truthy(r.ip_is_vpn) ? <Badge tone="red">VPN</Badge> : <span className="sow-muted">no</span>) },
          { key: 'seen', header: 'First / last seen', render: (r) => <span className="sow-small">{dt(r.first_seen_at)} → {dt(r.last_seen_at)}</span> },
          { key: 'ban', header: 'Banned', render: (r) => <Toggle checked={truthy(r.is_banned)} onChange={() => toggleDevice(r)} /> },
        ]}
      />
    ),
    'ip-addresses': (
      <TabTable<IpRow>
        userId={userId}
        tab="ip-addresses"
        rowKey={(r) => r.ip}
        columns={[
          { key: 'ip', header: 'IP', render: (r) => <code>{r.ip}</code> },
          { key: 'src', header: 'Sources', render: (r) => (r.sources || '').split(',').map((s) => <Badge key={s}>{s}</Badge>) },
          { key: 'country', header: 'Country', render: (r) => r.country || '—' },
          { key: 'vpn', header: 'VPN', render: (r) => (r.is_vpn ? <Badge tone="red">VPN</Badge> : <span className="sow-muted">no</span>) },
          { key: 'seen', header: 'First / last seen', render: (r) => <span className="sow-small">{dt(r.first_seen)} → {dt(r.last_seen)}</span> },
          {
            key: 'shared',
            header: 'Shared with',
            render: (r) =>
              r.shared_with > 0 ? (
                <Link to={`/users?search=${encodeURIComponent(r.ip)}`}>
                  <Badge tone="amber">{r.shared_with} other account{r.shared_with === 1 ? '' : 's'}</Badge>
                </Link>
              ) : (
                <span className="sow-muted">none</span>
              ),
          },
        ]}
      />
    ),
    fraud: (
      <TabTable<FraudEvent>
        userId={userId}
        tab="fraud"
        paged
        rowKey={(r) => String(r.id)}
        columns={[
          { key: 'at', header: 'When', render: (r) => dt(r.created_at) },
          { key: 'type', header: 'Event', render: (r) => <code>{r.event_type}</code> },
          { key: 'sev', header: 'Severity', render: (r) => <StatusBadge status={r.severity} /> },
          { key: 'rule', header: 'Rule', render: (r) => (r.rule_id ? `#${r.rule_id}` : '—') },
          { key: 'ip', header: 'IP', render: (r) => r.ip || '—' },
          { key: 'detail', header: 'Detail', render: (r) => <JsonToggle value={r.detail} /> },
        ]}
      />
    ),
    sessions: (
      <TabTable<Session>
        userId={userId}
        tab="sessions"
        reloadKey={reload.sessions}
        rowKey={(r) => String(r.id)}
        columns={[
          { key: 'id', header: 'ID', render: (r) => `#${r.id}` },
          { key: 'dev', header: 'Device', render: (r) => (r.device_id ? `#${r.device_id}` : '—') },
          { key: 'ip', header: 'IP', render: (r) => <code>{r.ip}</code> },
          { key: 'ua', header: 'User agent', className: 'sow-wrap', render: (r) => <span className="sow-small">{r.user_agent || '—'}</span> },
          { key: 'created', header: 'Created', render: (r) => dt(r.created_at) },
          { key: 'used', header: 'Last used', render: (r) => dt(r.last_used_at) },
          { key: 'exp', header: 'Expires', render: (r) => dt(r.expires_at) },
          { key: 'state', header: 'State', render: (r) => (r.active ? <Badge tone="green">active</Badge> : r.revoked_at ? <Badge tone="grey">revoked {dt(r.revoked_at)}</Badge> : <Badge>expired</Badge>) },
          {
            key: 'act',
            header: '',
            render: (r) =>
              r.active ? (
                <button className="sow-btn sow-btn--xs sow-btn--danger-ghost" onClick={() => revokeSession(r)}>
                  Revoke
                </button>
              ) : null,
          },
        ]}
      />
    ),
    tickets: (
      <TabTable<Ticket>
        userId={userId}
        tab="tickets"
        paged
        reloadKey={reload.tickets}
        rowKey={(r) => r.id}
        columns={[
          { key: 'id', header: 'ID', render: (r) => `#${r.id}` },
          { key: 'subject', header: 'Subject', render: (r) => <Link to={`/tickets/${r.id}`}>{r.subject}</Link> },
          { key: 'cat', header: 'Category', render: (r) => <Badge>{r.category}</Badge> },
          { key: 'status', header: 'Status', render: (r) => <StatusBadge status={r.status} /> },
          { key: 'claimed', header: 'Claimed', align: 'right', render: (r) => money(r.amount_claimed_usd) },
          { key: 'granted', header: 'Granted', align: 'right', render: (r) => money(r.granted_reward_usd) },
          { key: 'resp', header: 'Admin response', className: 'sow-wrap', render: (r) => <span className="sow-small">{r.admin_response || '—'}</span> },
          {
            key: 'age',
            header: 'Age',
            render: (r) => {
              const d = parseMysql(r.created_at);
              return d ? relAge(Math.max(0, Math.floor((Date.now() - d.getTime()) / 3600000))) : '—';
            },
          },
          {
            key: 'open',
            header: '',
            render: (r) => (
              <Link className="sow-btn sow-btn--xs" to={`/tickets/${r.id}`}>
                Open ticket
              </Link>
            ),
          },
        ]}
      />
    ),
  };

  return (
    <div className="sow-page">
      <PageHeader
        back={<Link to="/users">← Users</Link>}
        title={u ? (u.display_name ? <>{u.email} <span className="sow-muted sow-title-sub">· {u.display_name}</span></> : u.email) : user.loading ? 'Loading…' : 'User'}
        subtitle={
          u && (
            <span className="sow-row sow-row--wrap">
              <RoleChip role={u.role || 'user'} />
              <StatusBadge status={u.status} />
              <code>{u.external_identifier}</code>
              <CopyButton text={u.external_identifier} />
              <span>
                Balance <strong>{money(u.balance)}</strong> · pending {money(u.pending_balance)} · lifetime {money(u.lifetime_earned)}
              </span>
              {u.shoutbox_muted_until && <Badge tone="amber">muted until {dt(u.shoutbox_muted_until)}</Badge>}
            </span>
          )
        }
        actions={
          u && (
            <>
              <button className="sow-btn" onClick={() => setDialog('edit')}>
                Edit
              </button>
              <button className="sow-btn" onClick={() => setDialog('mute')}>
                Mute shoutbox
              </button>
              <button className="sow-btn sow-btn--primary" onClick={() => setDialog('grant')}>
                Grant reward
              </button>
              <button
                className={`sow-btn ${u.status === 'active' ? 'sow-btn--danger' : ''}`}
                onClick={async () => {
                  const r = await block(u);
                  if (r) {
                    user.setData(r);
                    bump('sessions');
                  }
                }}
              >
                {u.status === 'active' ? 'Block' : 'Unblock'}
              </button>
            </>
          )
        }
      />
      <ErrorBox error={user.error} onRetry={user.reload} />
      {user.loading && !u && <Spinner />}
      {u && (
        <>
          <Tabs tabs={TABS} active={tab} onChange={go} />
          {TABS.filter((t) => visited.has(t.key)).map((t) => (
            <div key={t.key} hidden={t.key !== tab} className="sow-tabpane">
              {panes[t.key]}
            </div>
          ))}
        </>
      )}
      {taskOffer && (
        <TaskPayoutsModal
          userId={userId}
          offer={taskOffer}
          onClose={() => setTaskOffer(null)}
          onPaid={() => {
            user.reload();
            bump('earnings');
            bump('tickets');
          }}
        />
      )}
      <GrantRewardModal
        user={u}
        open={dialog === 'grant'}
        onClose={() => setDialog(null)}
        onDone={(nu) => {
          user.setData(nu);
          bump('earnings');
        }}
      />
      <MuteModal userId={u?.id ?? null} label={u?.email} open={dialog === 'mute'} onClose={() => setDialog(null)} onDone={(nu) => user.setData(nu)} />
      <EditUserModal user={u} open={dialog === 'edit'} onClose={() => setDialog(null)} onDone={(nu) => user.setData(nu)} />
    </div>
  );
}
