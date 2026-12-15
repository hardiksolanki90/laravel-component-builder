import { useEffect } from 'react';
import { Head, Link, usePage } from '@inertiajs/react';

export default function Layout({ title = 'Admin', children }) {
    const { shell } = usePage().props;

    // The menu toggle lives in the root view's script; close it after each visit on small screens.
    useEffect(() => document.body.classList.remove('la-menu-open'), []);

    // Each response brings its own toasts (flash messages, failed validation); the toaster lives in the root view's head.
    useEffect(() => shell.toasts.forEach((t) => window.laToast(t.type, t.message)), [shell.toasts]);

    return (
        <>
            <Head title={`${title} – ${shell.app}`} />
            {!shell.fullScreen && (<>
            <aside className="la-menu" aria-label="Main menu">
                <div className="la-menu-brand">
                    <Link className="la-logo" href={shell.dashboardUrl}>
                        <span className="la-logo-mark" aria-hidden="true">{shell.app.charAt(0)}</span>
                        <span className="la-logo-text">{shell.app}</span>
                    </Link>
                    <button className="la-icon-btn la-menu-close" type="button" data-la-menu aria-label="Close menu"><i className="ti ti-x" /></button>
                </div>
                <nav className="la-menu-inner">
                    {shell.showDashboard && (
                        <Link className="la-menu-link" href={shell.dashboardUrl} aria-current={shell.onDashboard ? 'page' : undefined}>
                            <i className="ti ti-smart-home" aria-hidden="true" /><span>Overview</span>
                        </Link>
                    )}
                    {shell.nav.length > 0 && (
                        <>
                            <p className="la-menu-header">Resources</p>
                            {shell.nav.map((item) => (
                                <Link key={item.key} className="la-menu-link" href={item.url} aria-current={item.active ? 'page' : undefined}>
                                    <i className={`ti ti-${item.icon}`} aria-hidden="true" /><span>{item.label}</span>
                                </Link>
                            ))}
                        </>
                    )}
                    {shell.builder && (
                        <>
                            <p className="la-menu-header">Developer</p>
                            <Link className="la-menu-link" href={shell.builder.url} aria-current={shell.builder.active ? 'page' : undefined}>
                                <i className="ti ti-hammer" aria-hidden="true" /><span>Resource builder</span>
                            </Link>
                        </>
                    )}
                </nav>
            </aside>
            <div className="la-overlay" data-la-menu />
            </>)}

            <div className={shell.fullScreen ? 'la-page la-page--full' : 'la-page'}>
                {!shell.fullScreen && (
                <div className="la-navbar-wrap">
                    <header className="la-navbar">
                        <button className="la-icon-btn la-menu-toggle" type="button" data-la-menu aria-label="Open menu"><i className="ti ti-menu-2" /></button>
                        {shell.search.url ? (
                            <form className="la-search" method="GET" action={shell.search.url} role="search">
                                <i className="ti ti-search" aria-hidden="true" />
                                <input type="search" name="search" defaultValue={shell.search.value} placeholder={`${shell.search.placeholder} [CTRL + K]`} aria-label={shell.search.placeholder} />
                            </form>
                        ) : (
                            <div className="la-search" />
                        )}
                        <button className="la-icon-btn la-theme-toggle" type="button" data-la-theme aria-label="Switch between light and dark mode"><i className="ti ti-moon" aria-hidden="true" /><i className="ti ti-sun" aria-hidden="true" /></button>
                        {shell.user && (
                            <details className="la-user">
                                <summary aria-label="Account menu"><span className="la-avatar">{shell.user.initials}</span><span className="la-online" /></summary>
                                <div className="la-dropdown">
                                    <div className="la-dropdown-user">
                                        <span className="la-avatar">{shell.user.initials}</span>
                                        <div style={{ minWidth: 0 }}><strong>{shell.user.name}</strong><small>{shell.user.email}</small></div>
                                    </div>
                                    {/* A real form post: logout ends on the Blade sign-in page, outside Inertia. */}
                                    <form method="POST" action={shell.logoutUrl}>
                                        <input type="hidden" name="_token" value={shell.csrf} />
                                        <button className="la-dropdown-item" type="submit"><i className="ti ti-logout" aria-hidden="true" />Log out</button>
                                    </form>
                                </div>
                            </details>
                        )}
                    </header>
                </div>
                )}

                <main id="main" className="la-content">
                    {shell.fullScreen && <Link className="la-full-exit" href={shell.dashboardUrl}><i className="ti ti-arrow-left" aria-hidden="true" />Back to {shell.app}</Link>}
                    {children}
                </main>
                {!shell.fullScreen && <footer className="la-footer">© {new Date().getFullYear()} {shell.app}</footer>}
            </div>
        </>
    );
}
