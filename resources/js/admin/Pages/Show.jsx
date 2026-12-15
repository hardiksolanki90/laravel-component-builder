import { Link, router, usePage } from '@inertiajs/react';
import Layout from '../Layout';

export default function Show({ resource, heading, fields, editUrl, deleteUrl, title }) {
    const { shell } = usePage().props;

    function destroy() {
        if (confirm(`Delete ${heading}? This can't be undone.`)) {
            router.delete(deleteUrl);
        }
    }

    return (
        <Layout title={title}>
            <div className="la-heading">
                <div>
                    <h1>{heading}</h1>
                    <p className="la-breadcrumb">
                        {shell.showDashboard && <><Link href={shell.dashboardUrl}>Overview</Link> / </>}<Link href={resource.url}>{resource.label}</Link> / {heading}
                    </p>
                </div>
                <div className="la-table-tools">
                    {deleteUrl && <button className="la-btn la-btn--danger" type="button" onClick={destroy}><i className="ti ti-trash" aria-hidden="true" />Delete</button>}
                    {editUrl && <Link className="la-btn" href={editUrl}><i className="ti ti-pencil" aria-hidden="true" />Edit</Link>}
                </div>
            </div>

            <section className="la-card">
                <div className="la-card-header"><div><h2 className="la-card-title">{resource.singular} details</h2></div></div>
                <dl className="la-details">
                    {fields.map((f) => (
                        <div key={f.label}>
                            <dt>{f.label}</dt>
                            <dd>
                                {f.type === 'image' && f.url ? <img className="la-detail-image" src={f.url} alt={f.label} />
                                    : f.type === 'file' && f.url ? <a href={f.url} target="_blank" rel="noopener"><i className="ti ti-download" aria-hidden="true" /> {f.value}</a>
                                        : f.value}
                            </dd>
                        </div>
                    ))}
                </dl>
            </section>
        </Layout>
    );
}
