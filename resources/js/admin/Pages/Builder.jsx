import { useEffect, useMemo, useRef, useState } from 'react';
import { useForm } from '@inertiajs/react';
import Layout from '../Layout';

const typeLabels = { text: 'Text', email: 'Email', number: 'Number', boolean: 'Yes / no', textarea: 'Long text', password: 'Password', select: 'Choice list', date: 'Date', image: 'Image', file: 'File', belongsTo: 'Belongs to', hasMany: 'Has many', belongsToMany: 'Belongs to many' };
const statusLabels = {
    create: ['New', 'la-badge--success'], unchanged: ['Unchanged', 'la-badge--soft'], overwrite: ['Will be updated', 'la-badge--success'],
    edited: ['Changed by hand', 'la-badge--danger'], conflict: ['Already exists', 'la-badge--danger'],
};
// Which inputs apply to which field types; the rest are hidden.
const shows = {
    length: ['text', 'email', 'select'], kind: ['number'], default: ['text', 'email', 'number', 'boolean', 'select'],
    range: ['text', 'textarea', 'number'], format: ['text'], belongsTo: ['belongsTo'], options: ['select'],
    nullable: ['text', 'email', 'number', 'boolean', 'textarea', 'password', 'select', 'date', 'belongsTo'],
    unique: ['text', 'email', 'number'], index: ['text', 'email', 'number', 'select', 'date', 'boolean'],
};
const resourceInputs = [
    ['model', 'Model name', 'Post', 'Singular, in StudlyCase: Post, BlogPost.'],
    ['table', 'Table name', 'Worked out from the model name', 'Leave empty for the usual plural: posts.'],
    ['icon', 'Menu icon', 'database', 'Click to choose an icon, or type a Tabler icon name.'],
    ['label', 'Menu label', 'Worked out from the model name', 'Leave empty for the plural: Posts.'],
];

// What the Files list shows: the option that adds the file (none: always written), its label, path and a note.
const files = [
    [null, 'Migration', 'database/migrations/…_{table}_table.php'],
    [null, 'Model', 'app/Models/{model}.php'],
    [null, 'Panel resource', 'app/Http/Resources/Admin/{model}Resource.php'],
    ['factory', 'Factory', 'database/factories/{model}Factory.php', 'Fake records for tests.'],
    ['seeder', 'Seeder', 'database/seeders/{model}Seeder.php', 'Adds 10 sample records. Needs the factory.'],
    ['policy', 'Policy', 'app/Policies/{model}Policy.php', 'Allows everything until you tighten it.'],
    ['api', 'JSON API', 'app/Http/Controllers/{model}Controller.php', 'With two form requests and an API resource.'],
    ['test', 'Feature test', 'tests/Feature/{model}ResourceTest.php', 'Opens the panel pages for this resource.'],
];
const settingKeys = ['length', 'default', 'min', 'max', 'options', 'resource'];

let nextKey = 0;
// "Blog posts" → { model: 'BlogPost', table: 'blog_posts' }. ponytail: English plurals by rule; irregular ones (person, child) need fixing by hand.
const namesFor = (component) => {
    const words = component.replace(/([a-z0-9])([A-Z])/g, '$1 $2').toLowerCase().split(/[^a-z0-9]+/).filter(Boolean);
    if (!words.length) return { model: '', table: '' };
    const last = words.pop();
    const one = /(ss|us|is)$/.test(last) ? last : /ies$/.test(last) ? last.slice(0, -3) + 'y' : /(ch|sh|x|ss)es$/.test(last) ? last.slice(0, -2) : last.replace(/s$/, '');
    const many = one.replace(/([^aeiou])y$/, '$1ie').replace(/(s|x|z|ch|sh)$/, '$1e') + 's';
    return { model: [...words, one].map((w) => w[0].toUpperCase() + w.slice(1)).join(''), table: [...words, many].join('_') };
};

const blankRow = () => ({
    key: nextKey++, id: Math.random().toString(36).slice(2, 10), name: '', type: 'text', length: '', kind: 'integer', nullable: false, default: '', unique: false, index: false,
    min: '', max: '', format: '', options: '', resource: '', on_delete: 'null', on_index: true, on_form: true,
});
// The saved definition uses null for "not set"; inputs want empty strings.
const filled = (row) => ({ ...blankRow(), ...Object.fromEntries(Object.entries(row).filter(([, v]) => v !== null)) });
// Has many and belongs to many rows add a relationship, not a column; the server sorts them out of the fields.
const relationTypes = ['hasMany', 'belongsToMany'];
const opensSettings = ['select', 'belongsTo', ...relationTypes];
const fromDefinition = (definition) => {
    const start = definition ?? { timestamps: true, fields: [{}] };

    return {
        component: '',
        model: start.model ?? '', table: start.table ?? '', icon: start.icon && start.icon !== 'database' ? start.icon : '', label: start.label ?? '',
        timestamps: !!start.timestamps, soft_deletes: !!start.soft_deletes, factory: !!start.factory, seeder: !!start.seeder,
        policy: !!start.policy, api: !!start.api, test: !!start.test,
        fields: start.fields.map(filled),
    };
};

function Float({ id, label, error, children }) {
    return (
        <>
            <div className="la-float">{children}<label htmlFor={id}>{label}</label></div>
            {error && <p className="la-error">{error}</p>}
        </>
    );
}

export default function Builder({ definition, editing, preview, sql, planHash, types, typeIcons, formats, resources, previewUrl, storeUrl, indexUrl, newUrl, deleteUrl, title }) {
    const form = useForm(fromDefinition(definition));
    const confirm = useForm({ password: '', plan: planHash, overwrite: [] });
    const removal = useForm({ password: '', drop_table: false });
    const draft = JSON.stringify(definition);
    const firstDraft = useRef(draft);

    // A new draft (opened, written or deleted) refills the form; a failed preview keeps what was typed.
    useEffect(() => {
        if (draft !== firstDraft.current) {
            firstDraft.current = draft;
            form.setData(fromDefinition(definition));
        }
    }, [draft]);

    useEffect(() => {
        confirm.setData({ ...confirm.data, plan: planHash, overwrite: [] });
    }, [planHash]);

    const error = (i, key) => form.errors[`fields.${i}.${key}`];
    const setField = (i, key, value) => form.setData('fields', form.data.fields.map((f, j) => (j === i ? { ...f, [key]: value } : f)));
    // Settings start open for types with a setting to fill in, and for rows with a settings error.
    const [openRows, setOpenRows] = useState({});
    const isOpen = (f, i) => openRows[f.key] ?? (opensSettings.includes(f.type) || settingKeys.some((key) => error(i, key)));
    const path = useMemo(() => {
        const names = { model: form.data.model.trim() || 'Post', table: form.data.table.trim() || namesFor(form.data.model).table || 'posts' };
        return (template) => template.replace(/\{(model|table)\}/g, (m, key) => names[key]);
    }, [form.data.model, form.data.table]);
    // The seeder fills the table through the factory, so it needs one.
    const setOption = (key, on) => form.setData({ ...form.data, [key]: on, ...(key === 'factory' && !on ? { seeder: false } : {}) });
    const toggleOverwrite = (path, on) => confirm.setData('overwrite', on ? [...confirm.data.overwrite, path] : confirm.data.overwrite.filter((p) => p !== path));

    function submitPreview(e) {
        e.preventDefault();
        form.transform((data) => ({ ...data, editing: editing ?? '' }));
        form.post(previewUrl, { preserveScroll: true });
    }

    async function pickIcon() {
        const name = await window.laPickIcon(form.data.icon);
        if (name) form.setData('icon', name);
    }

    function submitDelete(e) {
        e.preventDefault();
        removal.delete(deleteUrl, { onFinish: () => removal.reset('password') });
    }

    function submitCreate(e) {
        e.preventDefault();
        confirm.post(storeUrl, { preserveScroll: true, onFinish: () => confirm.reset('password') });
    }

    return (
        <Layout title={title}>
            <div className="la-heading">
                <div>
                    <h1>{title}</h1>
                    <p className="la-breadcrumb">Developer / <a href={indexUrl}>Resource builder</a> / {editing ?? 'New resource'}</p>
                </div>
                {/* Full page loads: the form refills from the draft the server opens. */}
                {editing && <a className="la-btn la-btn--soft" href={newUrl}><i className="ti ti-plus" aria-hidden="true" />New resource</a>}
            </div>

            <form className="la-builder la-builder-layout" noValidate onSubmit={submitPreview}>
                <div className="la-builder-main">
                    <section className="la-card">
                        <div className="la-card-header">
                            <div>
                                <h2 className="la-card-title">Name and menu</h2>
                                <p className="la-card-subtitle">{editing ? 'A table that exists gets a new migration for the change.' : 'Nothing is written until you preview the files and confirm.'}</p>
                            </div>
                        </div>
                        <div className="la-card-body la-form">
                            {!editing && (
                                <div className="la-field la-form-full">
                                    <div className="la-float">
                                        <input id="b-component" className="la-input la-builder-component" value={form.data.component} placeholder="Blog post" autoComplete="off" aria-describedby="b-component-hint"
                                               onChange={(e) => form.setData({ ...form.data, component: e.target.value, ...namesFor(e.target.value) })} />
                                        <label htmlFor="b-component">Component name</label>
                                    </div>
                                    <p id="b-component-hint" className="la-hint">Say it the way you would: Blog post. Fills in the model and table names.</p>
                                </div>
                            )}
                            {resourceInputs.map(([key, label, placeholder, hint]) => (
                                <div key={key} className="la-field">
                                    <div className="la-float">
                                        <input id={`b-${key}`} className="la-input" value={form.data[key]} placeholder={placeholder} autoComplete="off" readOnly={!!editing && ['model', 'table'].includes(key)} onClick={key === 'icon' ? pickIcon : undefined}
                                               onChange={(e) => form.setData(key, e.target.value)} aria-invalid={form.errors[key] ? 'true' : undefined} aria-describedby={`b-${key}-hint`} />
                                        <label htmlFor={`b-${key}`}>{label}</label>
                                        {key === 'icon' && <i className={`ti ti-${form.data.icon.trim() || 'database'} la-icon-preview`} aria-hidden="true" />}
                                    </div>
                                    <p id={`b-${key}-hint`} className="la-hint">{hint}</p>
                                    {form.errors[key] && <p className="la-error">{form.errors[key]}</p>}
                                </div>
                            ))}
                        </div>
                    </section>

                    <section className="la-card">
                        <div className="la-card-header">
                            <div>
                                <h2 className="la-card-title">Columns</h2>
                                <p className="la-card-subtitle">The first column you add names each record in lists and messages. To link another resource, choose Has many or Belongs to many as the type.</p>
                            </div>
                        </div>
                        <div className="la-card-body">
                            {['fields', 'has_many', 'belongs_to_many'].map((key) => form.errors[key] && <p key={key} className="la-error">{form.errors[key]}</p>)}
                            <div className="la-schema">
                                <div className="la-schema-head" aria-hidden="true"><span /><span>Column</span><span>Type</span><span>Required</span></div>
                                <div className="la-schema-row is-fixed">
                                    <span className="la-schema-icon" aria-hidden="true"><i className="ti ti-key" /></span>
                                    <span className="la-schema-fixed-name">id</span>
                                    <span className="la-schema-note">Number, added for you</span>
                                </div>
                                <div className="la-schema-rows">
                                    {form.data.fields.map((f, i) => {
                                        const id = (key) => `b-${f.key}-${key}`;
                                        const input = (key, extra = {}) => (
                                            <input id={id(key)} className="la-input" value={f[key]} onChange={(e) => setField(i, key, e.target.value)}
                                                   aria-invalid={error(i, key) ? 'true' : undefined} {...extra} />
                                        );
                                        const check = (key, label) => (
                                            <label className="la-check"><input type="checkbox" checked={!!f[key]} onChange={(e) => setField(i, key, e.target.checked)} /> {label}</label>
                                        );
                                        const open = isOpen(f, i);

                                        return (
                                            <div key={f.key} className="la-schema-row">
                                                <span className="la-schema-icon" aria-hidden="true"><i className={`ti ti-${typeIcons[f.type]}`} /></span>
                                                <div className="la-schema-name">
                                                    {relationTypes.includes(f.type)
                                                        ? <span className="la-schema-note">No column: links records</span>
                                                        : input('name', { placeholder: 'column_name', autoComplete: 'off', 'aria-label': 'Column name' })}
                                                    {error(i, 'name') && <p className="la-error">{error(i, 'name')}</p>}
                                                </div>
                                                <div className="la-schema-type">
                                                    <select id={id('type')} className="la-input" value={f.type} aria-label="Type" onChange={(e) => {
                                                        setField(i, 'type', e.target.value);
                                                        if (opensSettings.includes(e.target.value)) setOpenRows({ ...openRows, [f.key]: true });
                                                    }}>
                                                        {types.map((type) => <option key={type} value={type}>{typeLabels[type]}</option>)}
                                                    </select>
                                                    {error(i, 'type') && <p className="la-error">{error(i, 'type')}</p>}
                                                </div>
                                                <div className="la-schema-required">
                                                    {shows.nullable.includes(f.type)
                                                        ? <label className="la-check"><input type="checkbox" checked={!f.nullable} onChange={(e) => setField(i, 'nullable', !e.target.checked)} /> Required</label>
                                                        : !relationTypes.includes(f.type) && <span className="la-schema-note">Optional</span>}
                                                </div>
                                                <button className="la-icon-btn" type="button" aria-label="Settings for this column" aria-expanded={open ? 'true' : 'false'} aria-controls={id('settings')} data-la-settings
                                                        onClick={() => setOpenRows({ ...openRows, [f.key]: !open })}>
                                                    <i className="ti ti-adjustments-horizontal" aria-hidden="true" />
                                                </button>
                                                <button className="la-icon-btn la-icon-btn--danger" type="button" aria-label="Remove this column" data-la-remove
                                                        onClick={() => form.data.fields.length > 1 && form.setData('fields', form.data.fields.filter((_, j) => j !== i))}>
                                                    <i className="ti ti-trash" aria-hidden="true" />
                                                </button>

                                                <div id={id('settings')} className="la-schema-settings" hidden={!open}>
                                            <div className="la-builder-grid">
                                                {shows.length.includes(f.type) && (
                                                    <div><Float id={id('length')} label="Length" error={error(i, 'length')}>{input('length', { type: 'number', min: 1, max: 255, placeholder: '255' })}</Float></div>
                                                )}
                                                {shows.kind.includes(f.type) && (
                                                    <div>
                                                        <Float id={id('kind')} label="Number kind">
                                                            <select id={id('kind')} className="la-input" value={f.kind} onChange={(e) => setField(i, 'kind', e.target.value)}>
                                                                <option value="integer">Int</option>
                                                                <option value="bigInteger">Big int</option>
                                                                <option value="decimal">Decimal, 2 places</option>
                                                            </select>
                                                        </Float>
                                                    </div>
                                                )}
                                                {shows.default.includes(f.type) && (
                                                    <div>
                                                        <Float id={id('default')} label="Default" error={error(i, 'default')}>{input('default', { placeholder: 'None' })}</Float>
                                                        {f.type === 'boolean' && <p className="la-hint">1 for yes, 0 for no.</p>}
                                                    </div>
                                                )}
                                                {shows.range.includes(f.type) && [['min', 'Minimum'], ['max', 'Maximum']].map(([key, label]) => (
                                                    <div key={key}><Float id={id(key)} label={label} error={error(i, key)}>{input(key, { type: 'number', min: 0, placeholder: 'None' })}</Float></div>
                                                ))}
                                                {shows.format.includes(f.type) && (
                                                    <div>
                                                        <Float id={id('format')} label="Format">
                                                            <select id={id('format')} className="la-input" value={f.format} onChange={(e) => setField(i, 'format', e.target.value)}>
                                                                <option value="">Any text</option>
                                                                {formats.map((format) => <option key={format} value={format}>{format.replace('_', ' ')}</option>)}
                                                            </select>
                                                        </Float>
                                                    </div>
                                                )}
                                                {(shows.belongsTo.includes(f.type) || relationTypes.includes(f.type)) && (
                                                    <>
                                                        <div>
                                                            <Float id={id('resource')} label="Related resource" error={error(i, 'resource')}>
                                                                <select id={id('resource')} className="la-input" value={f.resource} onChange={(e) => setField(i, 'resource', e.target.value)}
                                                                        aria-invalid={error(i, 'resource') ? 'true' : undefined}>
                                                                    <option value="">Choose a resource</option>
                                                                    {resources.map((r) => <option key={r.value} value={r.value}>{r.label}</option>)}
                                                                </select>
                                                            </Float>
                                                        </div>
                                                        {shows.belongsTo.includes(f.type) && <div>
                                                            <Float id={id('on_delete')} label="On delete">
                                                                <select id={id('on_delete')} className="la-input" value={f.on_delete} onChange={(e) => setField(i, 'on_delete', e.target.value)}>
                                                                    <option value="null">Clear the link</option>
                                                                    <option value="cascade">Delete this record too</option>
                                                                    <option value="restrict">Block the delete</option>
                                                                </select>
                                                            </Float>
                                                        </div>}
                                                    </>
                                                )}
                                                {shows.options.includes(f.type) && (
                                                    <div className="la-builder-wide">
                                                        <Float id={id('options')} label="Options" error={error(i, 'options')}>
                                                            <textarea id={id('options')} className="la-input" value={f.options} placeholder="draft=Draft" onChange={(e) => setField(i, 'options', e.target.value)}
                                                                      aria-invalid={error(i, 'options') ? 'true' : undefined} />
                                                        </Float>
                                                        <p className="la-hint">One per line, as value=Label: draft=Draft.</p>
                                                    </div>
                                                )}
                                            </div>
                                                    <div className="la-builder-checks">
                                                        {shows.unique.includes(f.type) && check('unique', 'Unique')}
                                                        {shows.index.includes(f.type) && check('index', 'Indexed')}
                                                        {!relationTypes.includes(f.type) && check('on_index', 'Show in list')}
                                                        {!relationTypes.includes(f.type) && check('on_form', 'Show on form')}
                                                    </div>
                                                </div>
                                            </div>
                                        );
                                    })}
                                </div>
                                <button className="la-schema-add" type="button" onClick={() => form.setData('fields', [...form.data.fields, blankRow()])}>
                                    <i className="ti ti-plus" aria-hidden="true" />Add column
                                </button>
                                {[
                                    ['timestamps', 'clock', 'created_at, updated_at', 'When each record was added and last changed'],
                                    ['soft_deletes', 'trash-x', 'deleted_at', 'Deleted records are kept and can be restored'],
                                ].map(([key, icon, columns, note]) => (
                                    <label key={key} className="la-schema-row is-fixed is-optional">
                                        <span className="la-schema-icon" aria-hidden="true"><i className={`ti ti-${icon}`} /></span>
                                        <span className="la-schema-fixed-name">{columns}</span>
                                        <span className="la-schema-note">{note}</span>
                                        <span className="la-check"><input type="checkbox" checked={form.data[key]} onChange={(e) => form.setData(key, e.target.checked)} /> Include</span>
                                    </label>
                                ))}
                            </div>
                        </div>
                    </section>
                </div>

                <aside className="la-card la-builder-aside">
                    <div className="la-card-header">
                        <div>
                            <h2 className="la-card-title">Files</h2>
                            <p className="la-card-subtitle">Written when you confirm the preview.</p>
                        </div>
                    </div>
                    <div className="la-card-body">
                        <ul className="la-builder-files-list">
                            {files.map(([key, label, template, note]) => (key ? (
                                <li key={label} className="la-builder-file">
                                    <input id={`b-${key}`} type="checkbox" checked={form.data[key]} disabled={key === 'seeder' && !form.data.factory} onChange={(e) => setOption(key, e.target.checked)} />
                                    <label htmlFor={`b-${key}`}><strong>{label}</strong><code>{path(template)}</code><span className="la-hint">{note}</span></label>
                                </li>
                            ) : (
                                <li key={label} className="la-builder-file is-fixed">
                                    <i className="ti ti-circle-check" aria-hidden="true" />
                                    <span><strong>{label}</strong><code>{path(template)}</code></span>
                                </li>
                            )))}
                        </ul>
                        <button className="la-btn la-builder-submit" type="submit" disabled={form.processing}>{editing ? 'Preview changes' : 'Preview files'}</button>
                    </div>
                </aside>
            </form>

            {preview.length > 0 && (
                <section id="preview" className="la-card la-builder-section">
                    <div className="la-card-header">
                        <div>
                            <h2 className="la-card-title">Preview</h2>
                            <p className="la-card-subtitle">Open a file to read it. Files changed by hand, or not made by the builder, are kept unless you tick them.</p>
                        </div>
                    </div>
                    <form className="la-card-body" onSubmit={submitCreate}>
                        <ul className="la-builder-files">
                            {preview.map((file) => (
                                <li key={file.path}>
                                    <details>
                                        <summary><span className={`la-badge ${statusLabels[file.status][1]}`}>{statusLabels[file.status][0]}</span> <code>{file.path}</code></summary>
                                        <pre className="la-builder-code"><code>{file.diff ?? file.contents}</code></pre>
                                    </details>
                                    {['edited', 'conflict'].includes(file.status) && (
                                        <label className="la-check la-builder-overwrite">
                                            <input type="checkbox" checked={confirm.data.overwrite.includes(file.path)} onChange={(e) => toggleOverwrite(file.path, e.target.checked)} /> Replace this file
                                        </label>
                                    )}
                                </li>
                            ))}
                        </ul>
                        {sql && (
                            <>
                                <h3 className="la-builder-heading">SQL the migration will run</h3>
                                <pre className="la-builder-code"><code>{sql}</code></pre>
                            </>
                        )}
                        <div className="la-builder-confirm">
                            <div className="la-field">
                                <Float id="b-password" label="Your password" error={confirm.errors.password}>
                                    <input id="b-password" className="la-input" type="password" placeholder="Your password" autoComplete="current-password" required
                                           value={confirm.data.password} onChange={(e) => confirm.setData('password', e.target.value)}
                                           aria-invalid={confirm.errors.password ? 'true' : undefined} />
                                </Float>
                            </div>
                            <button className="la-btn" type="submit" disabled={confirm.processing}>Write files</button>
                        </div>
                    </form>
                </section>
            )}

            {deleteUrl && (
                <section className="la-card la-builder-section">
                    <div className="la-card-header">
                        <div>
                            <h2 className="la-card-title">Delete {editing}</h2>
                            <p className="la-card-subtitle">Takes it out of the menu and removes the files the builder made. Files changed by hand are kept.</p>
                        </div>
                    </div>
                    <form className="la-card-body" onSubmit={submitDelete}>
                        <label className="la-check">
                            <input type="checkbox" checked={removal.data.drop_table} onChange={(e) => removal.setData('drop_table', e.target.checked)} /> Also remove the table and every record in it
                        </label>
                        <div className="la-builder-confirm">
                            <div className="la-field">
                                <Float id="b-delete-password" label="Your password">
                                    <input id="b-delete-password" className="la-input" type="password" placeholder="Your password" autoComplete="current-password" required
                                           value={removal.data.password} onChange={(e) => removal.setData('password', e.target.value)} />
                                </Float>
                            </div>
                            <button className="la-btn la-btn--danger" type="submit" disabled={removal.processing}>Delete {editing}</button>
                        </div>
                    </form>
                </section>
            )}
        </Layout>
    );
}
