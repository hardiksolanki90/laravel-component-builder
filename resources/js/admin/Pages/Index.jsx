import { useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import Layout from '../Layout';

const sortIcon = (c) => ({ asc: 'ti-arrow-up', desc: 'ti-arrow-down' })[c.sorted] ?? 'ti-arrows-sort';

export default function Index({ resource, search, sort, direction, columns, filters, actions, actionUrl, exportUrl, exportSelectedUrl, rows, pagination, title }) {
    const { shell, errors } = usePage().props;
    const noun = resource.singular.toLowerCase();
    const nouns = resource.label.toLowerCase();
    const plural = (n) => (n === 1 ? noun : nouns);

    // Search, filters and sort travel together in the URL, so changing one keeps the others.
    const [query, setQuery] = useState(search);
    const current = Object.fromEntries(filters.map((f) => [f.name, f.value]));
    function visit(changes) {
        const params = {
            search: search || undefined,
            sort: sort || undefined,
            direction: sort ? direction : undefined,
            per_page: new URLSearchParams(location.search).get('per_page') || undefined,
            filters: current,
            ...changes,
        };
        params.filters = Object.fromEntries(Object.entries(params.filters).filter(([, v]) => v !== ''));
        router.get(resource.url, params, { preserveState: true, preserveScroll: true, replace: true });
    }
    const filtering = search || filters.some((f) => f.value !== '');

    // Ticked rows and the bulk action bar.
    const [selected, setSelected] = useState([]);
    const [action, setAction] = useState(actions[0]?.key ?? '');
    const ids = rows.map((r) => String(r.id));
    const allSelected = ids.length > 0 && ids.every((id) => selected.includes(id));
    const hasActions = actions.length > 0 && rows.length > 0;
    const exportSelectedHref = `${exportSelectedUrl}?${new URLSearchParams(selected.map((id) => ['ids[]', id]))}`;
    const toggle = (id) => setSelected(selected.includes(id) ? selected.filter((x) => x !== id) : [...selected, id]);
    function runAction() {
        const chosen = actions.find((a) => a.key === action);
        if (chosen?.destructive && ! confirm(`${chosen.name} ${selected.length} ${plural(selected.length)}? This can't be undone.`)) {
            return;
        }
        router.post(actionUrl, { action, ids: selected }, { preserveScroll: true, onSuccess: () => setSelected([]) });
    }

    function destroy(row) {
        if (confirm(`Delete ${row.title}? This can't be undone.`)) {
            router.delete(row.deleteUrl, { preserveScroll: true });
        }
    }

    return (
        <Layout title={title}>
            <div className="la-heading">
                <div>
                    <h1>{resource.label}</h1>
                    <p className="la-breadcrumb">{shell.showDashboard && <><Link href={shell.dashboardUrl}>Overview</Link> / </>}{pagination.total.toLocaleString()} {plural(pagination.total)}{search ? ` matching “${search}”` : ''}</p>
                </div>
                <div className="la-table-tools">
                    {filters.map((f) => (
                        <select key={f.name} className="la-table-search la-filter" value={f.value} aria-label={`Filter by ${f.label.toLowerCase()}`}
                                onChange={(e) => visit({ filters: { ...current, [f.name]: e.target.value } })}>
                            <option value="">{f.label}: All</option>
                            {f.options.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
                        </select>
                    ))}
                    <form role="search" onSubmit={(e) => { e.preventDefault(); visit({ search: query }); }}>
                        <input className="la-table-search" type="search" value={query} onChange={(e) => setQuery(e.target.value)} placeholder={`Search ${nouns}`} aria-label={`Search ${nouns}`} />
                    </form>
                    <a className="la-btn la-btn--tonal" href={exportUrl} download><i className="ti ti-download" aria-hidden="true" />Export</a>
                    {resource.createUrl && <Link className="la-btn" href={resource.createUrl}><i className="ti ti-plus" aria-hidden="true" />New {noun}</Link>}
                </div>
            </div>

            <section className="la-card">
                {hasActions && selected.length > 0 && (
                    <div className="la-bulk">
                        <span><strong>{selected.length}</strong> selected</span>
                        <select className="la-table-search la-filter" value={action} onChange={(e) => setAction(e.target.value)} aria-label="Action">
                            {actions.map((a) => <option key={a.key} value={a.key}>{a.name}</option>)}
                        </select>
                        <button className="la-btn" type="button" onClick={runAction}>Run</button>
                        <a className="la-btn la-btn--tonal" href={exportSelectedHref} download><i className="ti ti-download" aria-hidden="true" />Export selected</a>
                        {errors?.ids && <span className="la-error">{errors.ids}</span>}
                    </div>
                )}

                <div className="la-table-wrap">
                    <table className="la-table">
                        <thead>
                            <tr>
                                {hasActions && (
                                    <th className="la-cell-check" scope="col">
                                        <input type="checkbox" aria-label="Select all on this page" checked={allSelected} onChange={() => setSelected(allSelected ? [] : ids)} />
                                    </th>
                                )}
                                <th className="la-cell-id" scope="col">ID</th>
                                {columns.map((c) => (
                                    <th key={c.name} scope="col" aria-sort={c.sorted ? (c.sorted === 'asc' ? 'ascending' : 'descending') : undefined}>
                                        {c.sortable ? <Link className="la-sort" href={c.sortUrl} preserveScroll>{c.label}<i className={`ti ${sortIcon(c)}`} aria-hidden="true" /></Link> : c.label}
                                    </th>
                                ))}
                                <th className="la-cell-acts" scope="col">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map((row) => (
                                <tr key={row.id}>
                                    {hasActions && (
                                        <td className="la-cell-check">
                                            <input type="checkbox" checked={selected.includes(String(row.id))} onChange={() => toggle(String(row.id))} aria-label={`Select ${row.title}`} />
                                        </td>
                                    )}
                                    <td className="la-cell-id">#{row.id}</td>
                                    {columns.map((c, i) => (
                                        <td key={c.name}>
                                            {i === 0 ? (
                                                <div className="la-cell-main">
                                                    {row.avatar ? <img className="la-avatar la-avatar--sm" src={row.avatar} alt="" /> : <span className="la-avatar la-avatar--sm">{row.initials}</span>}
                                                    {row.showUrl ? <Link href={row.showUrl}><strong>{row.cells[c.name]}</strong></Link> : <strong>{row.cells[c.name]}</strong>}
                                                </div>
                                            ) : row.cells[c.name]}
                                        </td>
                                    ))}
                                    <td className="la-cell-acts">
                                        {row.showUrl && <Link className="la-icon-btn" href={row.showUrl} aria-label={`View ${row.title}`}><i className="ti ti-eye" /></Link>}
                                        {row.editUrl && <Link className="la-icon-btn" href={row.editUrl} aria-label={`Edit ${row.title}`}><i className="ti ti-pencil" /></Link>}
                                        {row.deleteUrl && (
                                            <button className="la-icon-btn la-icon-btn--danger" type="button" aria-label={`Delete ${row.title}`} onClick={() => destroy(row)}><i className="ti ti-trash" /></button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                            {rows.length === 0 && (
                                <tr>
                                    <td className="la-empty" colSpan={columns.length + (hasActions ? 3 : 2)}>
                                        {filtering ? `No ${nouns} match. Try a different search or filter.` : (
                                            <>No {nouns} yet. {resource.createUrl && <><Link href={resource.createUrl}>Add the first one</Link>.</>}</>
                                        )}
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>

                <div className="la-pager">
                    <span>Showing {pagination.from ?? 0} to {pagination.to ?? 0} of {pagination.total.toLocaleString()} entries</span>
                    <div className="la-pager-controls">
                        <label className="la-per-page">Rows per page
                            <select className="la-table-search la-filter" value={pagination.perPage}
                                    onChange={(e) => router.get(pagination.perPageOptions.find((o) => o.value === Number(e.target.value)).url, {}, { preserveScroll: true })}>
                                {pagination.perPageOptions.map((o) => <option key={o.value} value={o.value}>{o.value}</option>)}
                            </select>
                        </label>
                        <nav aria-label="Pages">
                            {pagination.prev
                                ? <Link className="la-page-btn" href={pagination.prev} preserveScroll aria-label="Previous page"><i className="ti ti-chevron-left" /></Link>
                                : <span className="la-page-btn" aria-disabled="true"><i className="ti ti-chevron-left" /></span>}
                            {pagination.links.map((link, i) => (
                                link.page === null ? <span key={i} className="la-page-gap" aria-hidden="true">…</span>
                                    : link.active ? <span key={i} className="la-page-btn la-page-btn--current" aria-current="page">{link.page}</span>
                                        : <Link key={i} className="la-page-btn" href={link.url} preserveScroll aria-label={`Page ${link.page}`}>{link.page}</Link>
                            ))}
                            {pagination.next
                                ? <Link className="la-page-btn" href={pagination.next} preserveScroll aria-label="Next page"><i className="ti ti-chevron-right" /></Link>
                                : <span className="la-page-btn" aria-disabled="true"><i className="ti ti-chevron-right" /></span>}
                        </nav>
                    </div>
                </div>
            </section>
        </Layout>
    );
}
