import { Link } from '@inertiajs/react';
import Layout from '../Layout';

const plural = (word, n) => (n === 1 ? word : `${word}s`);
const abbreviate = (n) => new Intl.NumberFormat('en', { notation: 'compact', maximumFractionDigits: 1 }).format(n);
const change = (v) => `${v >= 0 ? '+' : ''}${v}%`;
const tones = ['', 'info', 'danger'];
const trackerTones = ['', 'accent', 'danger'];
const tone = (base, t) => (t ? `${base} ${base.split(' ')[0]}--${t}` : base);

export default function Dashboard({ stats: s, title }) {
    const share = (res) => (s.thisWeek ? Math.round((res.week / s.thisWeek) * 100) : 0);

    return (
        <Layout title={title}>
            <div className="la-grid">
                <section className="la-card la-hero la-col-6">
                    <h2 className="la-card-title">Records overview</h2>
                    <p className="la-hero-sub">{s.total.toLocaleString()} {plural('record', s.total)} across {s.resources.length} {plural('resource', s.resources.length)}</p>
                    <h3 className="la-hero-label">Resources</h3>
                    {s.resources.length ? (
                        <ul className="la-hero-list">
                            {s.resources.slice(0, 4).map((res) => (
                                <li key={res.key}><span className="la-hero-chip">{abbreviate(res.count)}</span><Link href={res.url}>{res.label}</Link></li>
                            ))}
                        </ul>
                    ) : (
                        <p>Add a resource class to config/lara-admin.php to see it here.</p>
                    )}
                    <div className="la-hero-art" aria-hidden="true"><i className="ti ti-chart-donut-3" /></div>
                </section>

                <section className="la-card la-col-3">
                    <div className="la-card-body" style={{ paddingBottom: 0 }}>
                        <h2 className="la-card-title">Records added</h2>
                        <p className="la-card-subtitle" style={{ marginTop: 12 }}>Last 14 days</p>
                        <p className="la-figure-sm">{s.fortnight.toLocaleString()}</p>
                    </div>
                    <svg className="la-spark" viewBox="0 0 300 100" preserveAspectRatio="none" role="img" aria-label="Records added per day over the last 14 days">
                        <defs><linearGradient id="la-spark-fill" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stopColor="#98bdff" stopOpacity="0.32" /><stop offset="1" stopColor="#98bdff" stopOpacity="0" /></linearGradient></defs>
                        <path className="area" d={s.spark.area} /><path className="line" d={s.spark.line} />
                    </svg>
                </section>

                <section className="la-card la-col-3">
                    <div className="la-card-body">
                        <div style={{ display: 'flex', justifyContent: 'space-between', gap: 8 }}>
                            <p style={{ color: 'var(--la-body)' }}>Added this week</p>
                            {s.weekChange !== null && <span className={s.weekChange >= 0 ? 'la-up' : 'la-down'}>{change(s.weekChange)}</span>}
                        </div>
                        <p className="la-figure-sm">{s.thisWeek.toLocaleString()}</p>
                        <div className="la-versus">
                            <div className="la-versus-col">
                                <p className="la-versus-label">This week</p>
                                <p className="la-figure-sm" style={{ fontSize: 18, marginTop: 14 }}>{s.weekShare}%</p>
                                <p className="la-small la-muted">{s.thisWeek.toLocaleString()}</p>
                            </div>
                            <div className="la-versus-divider"><span className="la-vs">VS</span></div>
                            <div className="la-versus-col">
                                <p className="la-versus-label">Last week</p>
                                <p className="la-figure-sm" style={{ fontSize: 18, marginTop: 14 }}>{100 - s.weekShare}%</p>
                                <p className="la-small la-muted">{s.lastWeek.toLocaleString()}</p>
                            </div>
                        </div>
                        <div className="la-split" role="img" aria-label={`This week ${s.weekShare} percent, last week ${100 - s.weekShare} percent`}><span style={{ width: `${s.weekShare}%` }} /></div>
                    </div>
                </section>

                <section className="la-card la-col-6">
                    <div className="la-card-header"><div><h2 className="la-card-title">Weekly report</h2><p className="la-card-subtitle">Records added per day</p></div></div>
                    <div className="la-card-body" style={{ paddingTop: 0 }}>
                        <div className="la-report">
                            <div>
                                <div className="la-report-figure">
                                    <span className="la-figure">{s.thisWeek.toLocaleString()}</span>
                                    {s.weekChange !== null && <span className={s.weekChange >= 0 ? 'la-badge--success' : 'la-badge--danger'}>{change(s.weekChange)}</span>}
                                </div>
                                <p className="la-report-note">Added this week, compared with {s.lastWeek.toLocaleString()} last week.</p>
                            </div>
                            <div className="la-bars" role="img" aria-label="Records added each day this week">
                                {s.days.map((day) => (
                                    <div key={day.label} className={day.today ? 'la-bar la-bar--today' : 'la-bar'} title={`${day.count} on ${day.label}`}>
                                        <div className="la-bar-track"><span className="la-bar-fill" style={{ height: `${day.height}%` }} /></div>
                                        <small>{day.label}</small>
                                    </div>
                                ))}
                            </div>
                        </div>
                        {s.resources.length > 0 && (
                            <div className="la-report-split">
                                {s.resources.slice(0, 3).map((res, i) => (
                                    <div key={res.key}>
                                        <h3><span className={tone('la-tile la-tile--sm', tones[i])}><i className={`ti ti-${res.icon}`} /></span><span>{res.label}</span></h3>
                                        <p className="la-figure-sm">{res.week.toLocaleString()}</p>
                                        <div className={tone('la-progress', tones[i])}><span style={{ width: `${share(res)}%` }} /></div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                </section>

                <section className="la-card la-col-6">
                    <div className="la-card-header"><div><h2 className="la-card-title">Records tracker</h2><p className="la-card-subtitle">All resources</p></div></div>
                    <div className="la-card-body" style={{ paddingTop: 0 }}>
                        <div className="la-tracker">
                            <div>
                                <p className="la-figure">{s.total.toLocaleString()}</p>
                                <p>Total records</p>
                                <ul className="la-tracker-list">
                                    {s.resources.slice(0, 3).map((res, i) => (
                                        <li key={res.key}>
                                            <span className={tone('la-tile la-tile--lg', trackerTones[i])}><i className={`ti ti-${res.icon}`} /></span>
                                            <div><Link href={res.url}><strong>{res.label}</strong></Link><small>{res.count.toLocaleString()}</small></div>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                            <div className="la-gauge" role="img" aria-label={`${s.monthShare} percent of records were added this month`}>
                                <svg viewBox="0 0 200 200" aria-hidden="true">
                                    {s.gauge.map((t, i) => <line key={i} x1={t.x1} y1={t.y1} x2={t.x2} y2={t.y2} className={t.on ? 'on' : undefined} />)}
                                </svg>
                                <div className="la-gauge-label"><small>Added this month</small><strong>{s.monthShare}%</strong></div>
                            </div>
                        </div>
                    </div>
                </section>

                <section className="la-card la-col-12">
                    <div className="la-table-header" style={{ paddingBottom: 20 }}><div><h2 className="la-card-title">Latest records</h2><p className="la-card-subtitle">Newest first, across all resources</p></div></div>
                    <div className="la-table-wrap">
                        <table className="la-table">
                            <thead><tr><th scope="col">Record</th><th scope="col">Resource</th><th scope="col">Added</th><th className="la-cell-acts" scope="col"><span className="la-sr">Actions</span></th></tr></thead>
                            <tbody>
                                {s.latest.map((row) => (
                                    <tr key={row.key}>
                                        <td><div className="la-cell-main"><span className="la-tile"><i className={`ti ti-${row.icon}`} /></span><strong>{row.title}</strong></div></td>
                                        <td>{row.resource}</td>
                                        <td>{row.date}</td>
                                        <td className="la-cell-acts">{row.url && <Link className="la-icon-btn" href={row.url} aria-label={`Edit ${row.title}`}><i className="ti ti-pencil" /></Link>}</td>
                                    </tr>
                                ))}
                                {s.latest.length === 0 && <tr><td className="la-empty" colSpan={4}>Nothing has been added yet.</td></tr>}
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        </Layout>
    );
}
