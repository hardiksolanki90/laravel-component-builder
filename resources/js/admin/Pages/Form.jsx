import { Link, useForm, usePage } from '@inertiajs/react';
import Layout from '../Layout';

const inputType = (t) => (['text', 'email', 'number', 'password', 'date'].includes(t) ? t : 'text');

export default function Form({ resource, editing, heading, action, method, fields, title }) {
    const { shell } = usePage().props;
    const noun = resource.singular.toLowerCase();
    const form = useForm(Object.fromEntries(fields.map((f) => [f.name, f.value])));
    const describedBy = (f) => [f.hint && `f-${f.name}-hint`, form.errors[f.name] && `f-${f.name}-error`].filter(Boolean).join(' ') || undefined;

    function submit(e) {
        e.preventDefault();
        // Always POST with _method, so files upload on edits too (PHP only reads multipart bodies on POST).
        form.transform((data) => ({ ...data, _method: method }));
        form.post(action);
    }

    return (
        <Layout title={title}>
            <div className="la-heading">
                <div>
                    <h1>{heading}</h1>
                    <p className="la-breadcrumb">
                        {shell.showDashboard && <><Link href={shell.dashboardUrl}>Overview</Link> / </>}<Link href={resource.url}>{resource.label}</Link> / {editing ? 'Edit' : 'New'}
                    </p>
                </div>
            </div>

            <section className="la-card">
                <div className="la-card-header">
                    <div>
                        <h2 className="la-card-title">{editing ? `${resource.singular} details` : `New ${noun}`}</h2>
                        <p className="la-card-subtitle">{editing ? 'Update the fields, then save your changes.' : `Fill in the fields, then create the ${noun}.`}</p>
                    </div>
                </div>
                <form className="la-card-body" noValidate onSubmit={submit}>
                    <div className="la-form">
                        {fields.map((f) => {
                            const id = `f-${f.name}`;
                            const invalid = form.errors[f.name] ? 'true' : undefined;
                            const full = ['textarea', 'boolean', 'file', 'image'].includes(f.type);

                            return (
                                <div key={f.name} className={full ? 'la-field la-form-full' : 'la-field'}>
                                    {['file', 'image'].includes(f.type) ? (
                                        <div className="la-upload">
                                            {f.file && f.type === 'image' && <img className="la-upload-preview" src={f.file.url} alt={`Current ${f.label.toLowerCase()}`} />}
                                            {f.file && f.type === 'file' && <a className="la-upload-preview la-upload-preview--file" href={f.file.url} target="_blank" rel="noopener"><i className="ti ti-file" aria-hidden="true" /></a>}
                                            <div className="la-upload-body">
                                                <label className="la-upload-label" htmlFor={id}>{f.label}</label>
                                                {f.file && f.type === 'file' && <a className="la-upload-current" href={f.file.url} target="_blank" rel="noopener">{f.file.name}</a>}
                                                <input id={id} className="la-upload-input" type="file" accept={f.type === 'image' ? 'image/jpeg,image/png,image/gif,image/webp' : undefined}
                                                       onChange={(e) => form.setData(f.name, e.target.files[0] ?? null)} aria-invalid={invalid} aria-describedby={describedBy(f)} />
                                            </div>
                                        </div>
                                    ) : f.type === 'boolean' ? (
                                        <label className="la-check" htmlFor={id}>
                                            <input id={id} type="checkbox" checked={!!form.data[f.name]} onChange={(e) => form.setData(f.name, e.target.checked)} />
                                            {f.label}
                                        </label>
                                    ) : (
                                        <div className="la-float">
                                            {f.type === 'belongsToMany' ? (
                                                <select id={id} className="la-input" multiple value={form.data[f.name]} aria-invalid={invalid} aria-describedby={describedBy(f)}
                                                        onChange={(e) => form.setData(f.name, Array.from(e.target.selectedOptions, (o) => o.value))}>
                                                    {f.options.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
                                                </select>
                                            ) : ['select', 'belongsTo'].includes(f.type) ? (
                                                <select id={id} className="la-input" value={form.data[f.name]} onChange={(e) => form.setData(f.name, e.target.value)}
                                                        aria-invalid={invalid} aria-describedby={describedBy(f)}>
                                                    <option value="">Choose {f.label.toLowerCase()}</option>
                                                    {f.options.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
                                                </select>
                                            ) : f.type === 'textarea' ? (
                                                <textarea id={id} className="la-input" value={form.data[f.name]} placeholder={f.placeholder}
                                                          onChange={(e) => form.setData(f.name, e.target.value)} aria-invalid={invalid} aria-describedby={describedBy(f)} />
                                            ) : (
                                                <input id={id} className="la-input" type={inputType(f.type)} value={form.data[f.name]} placeholder={f.placeholder}
                                                       onChange={(e) => form.setData(f.name, e.target.value)}
                                                       autoComplete={f.type === 'password' ? 'new-password' : undefined}
                                                       aria-invalid={invalid} aria-describedby={describedBy(f)} />
                                            )}
                                            <label htmlFor={id}>{f.label}</label>
                                        </div>
                                    )}
                                    {f.hint && <p id={`${id}-hint`} className="la-hint">{f.hint}</p>}
                                    {form.errors[f.name] && <p id={`${id}-error`} className="la-error">{form.errors[f.name]}</p>}
                                </div>
                            );
                        })}
                    </div>

                    <div className="la-form-acts" style={{ marginTop: 24 }}>
                        <button className="la-btn" type="submit" disabled={form.processing}>{editing ? 'Save changes' : `Create ${noun}`}</button>
                        <Link className="la-btn la-btn--soft" href={resource.url}>Cancel</Link>
                    </div>
                </form>
            </section>
        </Layout>
    );
}
