import { Fragment, type ReactNode } from 'react';
import { Spinner } from './ui';

export interface Column<T> {
  key: string;
  header: ReactNode;
  render: (row: T) => ReactNode;
  className?: string;
  /** Server-side sort key; clicking the header calls onSort(sortKey). */
  sortKey?: string;
  align?: 'right' | 'center';
}

export interface SortState {
  sort: string;
  dir: 'asc' | 'desc';
}

export function DataTable<T>(props: {
  columns: Column<T>[];
  rows: T[];
  rowKey: (row: T) => string | number;
  loading?: boolean;
  empty?: ReactNode;
  onRowClick?: (row: T) => void;
  sort?: SortState;
  onSort?: (key: string) => void;
  selectable?: boolean;
  selected?: Set<string | number>;
  onSelectChange?: (s: Set<string | number>) => void;
  isSelectable?: (row: T) => boolean;
  expanded?: (row: T) => ReactNode | null;
  rowClass?: (row: T) => string;
  /** Fit the container width: cells may wrap, no horizontal scrolling. */
  fit?: boolean;
}) {
  const { columns, rows, rowKey, selected, onSelectChange } = props;
  const selectableRows = props.isSelectable ? rows.filter(props.isSelectable) : rows;
  const allSelected = !!selected && selectableRows.length > 0 && selectableRows.every((r) => selected.has(rowKey(r)));
  const toggleAll = () => {
    if (!onSelectChange) return;
    const s = new Set(selected);
    if (allSelected) selectableRows.forEach((r) => s.delete(rowKey(r)));
    else selectableRows.forEach((r) => s.add(rowKey(r)));
    onSelectChange(s);
  };
  const toggle = (k: string | number) => {
    if (!onSelectChange) return;
    const s = new Set(selected);
    if (s.has(k)) s.delete(k);
    else s.add(k);
    onSelectChange(s);
  };
  const colCount = columns.length + (props.selectable ? 1 : 0);

  return (
    <div className={`sow-table-wrap${props.fit ? ' sow-table-wrap--fit' : ''}${props.loading && rows.length ? ' is-loading' : ''}`}>
      <table className="sow-table">
        <thead>
          <tr>
            {props.selectable && (
              <th className="sow-table__check">
                <input type="checkbox" aria-label="Select all" checked={allSelected} onChange={toggleAll} />
              </th>
            )}
            {columns.map((c) => {
              const active = props.sort && c.sortKey && props.sort.sort === c.sortKey;
              return (
                <th key={c.key} className={`${c.className || ''}${c.align ? ' is-' + c.align : ''}`}>
                  {c.sortKey && props.onSort ? (
                    <button type="button" className={`sow-sort${active ? ' is-active' : ''}`} onClick={() => props.onSort!(c.sortKey!)}>
                      {c.header}
                      <span className="sow-sort__arrow">{active ? (props.sort!.dir === 'asc' ? '▲' : '▼') : '↕'}</span>
                    </button>
                  ) : (
                    c.header
                  )}
                </th>
              );
            })}
          </tr>
        </thead>
        <tbody>
          {rows.length === 0 && (
            <tr>
              <td colSpan={colCount} className="sow-table__empty">
                {props.loading ? <Spinner /> : props.empty || 'No results.'}
              </td>
            </tr>
          )}
          {rows.map((r) => {
            const k = rowKey(r);
            const extra = props.expanded ? props.expanded(r) : null;
            return (
              <Fragment key={k}>
                <tr
                  className={`${props.onRowClick ? 'is-clickable ' : ''}${props.rowClass ? props.rowClass(r) : ''}`}
                  onClick={props.onRowClick ? (e) => {
                    const el = e.target as HTMLElement;
                    if (el.closest('button, a, input, select, textarea, label')) return;
                    props.onRowClick!(r);
                  } : undefined}
                >
                  {props.selectable && (
                    <td className="sow-table__check">
                      {(!props.isSelectable || props.isSelectable(r)) && (
                        <input type="checkbox" aria-label="Select row" checked={!!selected?.has(k)} onChange={() => toggle(k)} />
                      )}
                    </td>
                  )}
                  {columns.map((c) => (
                    <td key={c.key} className={`${c.className || ''}${c.align ? ' is-' + c.align : ''}`}>
                      {c.render(r)}
                    </td>
                  ))}
                </tr>
                {extra && (
                  <tr className="sow-table__expanded">
                    <td colSpan={colCount}>{extra}</td>
                  </tr>
                )}
              </Fragment>
            );
          })}
        </tbody>
      </table>
    </div>
  );
}

export function Pagination(props: {
  page: number;
  perPage: number;
  total?: number | null;
  /** When total is unknown (endpoint has no total) — enables "Next" if the page was full. */
  hasMore?: boolean;
  onPage: (p: number) => void;
  onPerPage?: (n: number) => void;
}) {
  const { page, perPage, total } = props;
  const pages = total !== undefined && total !== null ? Math.max(1, Math.ceil(total / perPage)) : null;
  const hasNext = pages !== null ? page < pages : !!props.hasMore;
  const from = total === 0 ? 0 : (page - 1) * perPage + 1;
  const to = total !== undefined && total !== null ? Math.min(total, page * perPage) : null;
  return (
    <div className="sow-pagination">
      <span className="sow-muted">
        {total !== undefined && total !== null ? `${from.toLocaleString()}–${(to ?? 0).toLocaleString()} of ${total.toLocaleString()}` : `Page ${page}`}
      </span>
      <div className="sow-row">
        {props.onPerPage && (
          <select value={perPage} onChange={(e) => props.onPerPage!(Number(e.target.value))} aria-label="Rows per page">
            {[10, 25, 50, 100, 200].map((n) => (
              <option key={n} value={n}>
                {n} / page
              </option>
            ))}
          </select>
        )}
        <button type="button" className="sow-btn sow-btn--sm" disabled={page <= 1} onClick={() => props.onPage(1)} aria-label="First page">
          «
        </button>
        <button type="button" className="sow-btn sow-btn--sm" disabled={page <= 1} onClick={() => props.onPage(page - 1)}>
          ‹ Prev
        </button>
        {pages !== null && (
          <span className="sow-pagination__pos">
            {page} / {pages}
          </span>
        )}
        <button type="button" className="sow-btn sow-btn--sm" disabled={!hasNext} onClick={() => props.onPage(page + 1)}>
          Next ›
        </button>
        {pages !== null && (
          <button type="button" className="sow-btn sow-btn--sm" disabled={!hasNext} onClick={() => props.onPage(pages)} aria-label="Last page">
            »
          </button>
        )}
      </div>
    </div>
  );
}
