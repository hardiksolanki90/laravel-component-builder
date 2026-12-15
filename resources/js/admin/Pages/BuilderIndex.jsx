import { useState } from 'react';
import { router } from '@inertiajs/react';
import Layout from '../Layout';

export default function BuilderIndex({ saved, newUrl, title }) {
    const [passwords, setPasswords] = useState({});

    function migrate(e, item) {
        e.preventDefault();
        router.post(item.migrateUrl, { password: passwords[item.model] ?? '' }, { onFinish: () => setPasswords((p) => ({ ...p, [item.model]: '' })) });
    }

    return (
        <Layout title={title}>
            <div className="la-heading">
                <div>
                    <h1>Resource builder</h1>
                    <p className="la-breadcrumb">Developer / Resource builder</p>
                </div>
                <a className="la-btn" href={newUrl}><i className="ti ti-plus" aria-hidden="true" />New resource</a>
            </div>

            {saved.length > 0 ? (
                <section className="la-card la-builder-section">
                    <div className="la-card-header">
                        <div>
                            <h2 className="la-card-title">Built resources</h2>
                            <p className="la-card-subtitle">Saved in database/lara-admin. Run a resource's migration to create its table and add it to the menu.</p>
                        </div>
                    </div>
                    <div className="la-table-wrap">
                        <table className="la-table">
                            <thead><tr><th>Model</th><th>Table</th><th>Status</th><th className="la-cell-acts"><span className="la-sr">Actions</span></th></tr></thead>
                            <tbody>
                                {saved.map((item) => (
                                    <tr key={item.model}>
                                        <td><strong>{item.model}</strong></td>
                                        <td><code>{item.table}</code></td>
                                        <td>
                                            {item.live && item.pending > 0 ? <span className="la-badge la-badge--soft">Changes pending</span>
                                                : item.live ? <span className="la-badge la-badge--success">In the menu</span>
                                                : <span className="la-badge la-badge--soft">{item.migrated ? 'Table ready' : 'Migration pending'}</span>}
                                        </td>
                                        <td className="la-cell-acts">
                                            <div className="la-builder-inline">
                                                <a className="la-btn la-btn--soft" href={item.editUrl}>Edit</a>
                                                {item.pending > 0 && !item.runnable ? (
                                                    <span className="la-hint">Review the new migration, then run php artisan migrate.</span>
                                                ) : item.pending > 0 || !item.live ? (
                                                    <form className="la-builder-inline" onSubmit={(e) => migrate(e, item)}>
                                                        <label className="la-sr" htmlFor={`pw-${item.model}`}>Your password</label>
                                                        <input id={`pw-${item.model}`} className="la-table-search" type="password" placeholder="Your password" autoComplete="current-password" required
                                                               value={passwords[item.model] ?? ''} onChange={(e) => setPasswords({ ...passwords, [item.model]: e.target.value })} />
                                                        <button className="la-btn la-btn--tonal" type="submit">{item.pending > 0 ? 'Run migration' : 'Add to menu'}</button>
                                                    </form>
                                                ) : (
                                                    <a className="la-btn la-btn--tonal" href={item.url}>Open</a>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            ) : (
                <section className="la-card la-empty">
                    <h2 className="la-card-title">No resources built yet</h2>
                    <p>Name a model and list its columns. The builder writes the migration, model and panel files for you.</p>
                    <a className="la-btn" href={newUrl}><i className="ti ti-plus" aria-hidden="true" />New resource</a>
                </section>
            )}
        </Layout>
    );
}
