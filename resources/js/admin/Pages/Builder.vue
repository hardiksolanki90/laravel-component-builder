<script setup>
import { computed, reactive, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import Layout from '../Layout.vue';

const props = defineProps({
    definition: Object, editing: String, preview: Array, sql: String, planHash: String,
    types: Array, typeIcons: Object, formats: Array, resources: Array, previewUrl: String, storeUrl: String, indexUrl: String, newUrl: String, deleteUrl: String, title: String,
});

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

const form = useForm(fromDefinition(props.definition));
const confirm = useForm({ password: '', plan: props.planHash, overwrite: [] });
const removal = useForm({ password: '', drop_table: false });

// A new draft (opened, written or deleted) refills the form; a failed preview keeps what was typed.
watch(() => JSON.stringify(props.definition), () => Object.assign(form, fromDefinition(props.definition)));
watch(() => props.planHash, (hash) => { confirm.plan = hash; confirm.overwrite = []; });

const error = (i, key) => form.errors[`fields.${i}.${key}`];
// Settings start open for types with a setting to fill in, and for rows with a settings error.
const openRows = reactive({});
const isOpen = (f, i) => openRows[f.key] ?? (['select', 'belongsTo', ...relationTypes].includes(f.type) || settingKeys.some((key) => error(i, key)));
const typeChanged = (f) => { if (['select', 'belongsTo', ...relationTypes].includes(f.type)) openRows[f.key] = true; };
const path = computed(() => {
    const names = { model: form.model.trim() || 'Post', table: form.table.trim() || namesFor(form.model).table || 'posts' };
    return (template) => template.replace(/\{(model|table)\}/g, (m, key) => names[key]);
});
// The seeder fills the table through the factory, so it needs one.
watch(() => form.factory, (on) => { if (!on) form.seeder = false; });
const removeRow = (i) => form.fields.length > 1 && form.fields.splice(i, 1);
const preview = () => form.transform((data) => ({ ...data, editing: props.editing ?? '' })).post(props.previewUrl, { preserveScroll: true });
const pickIcon = async () => {
    const name = await window.laPickIcon(form.icon);
    if (name) form.icon = name;
};
const destroy = () => removal.delete(props.deleteUrl, { onFinish: () => removal.reset('password') });
const create = () => confirm.post(props.storeUrl, { preserveScroll: true, onFinish: () => confirm.reset('password') });
</script>

<template>
    <Layout :title="title">
        <div class="la-heading">
            <div>
                <h1>{{ title }}</h1>
                <p class="la-breadcrumb">Developer / <a :href="indexUrl">Resource builder</a> / {{ editing ?? 'New resource' }}</p>
            </div>
            <!-- Full page loads: the form refills from the draft the server opens. -->
            <a v-if="editing" class="la-btn la-btn--soft" :href="newUrl"><i class="ti ti-plus" aria-hidden="true"></i>New resource</a>
        </div>

        <form class="la-builder la-builder-layout" novalidate @submit.prevent="preview">
            <div class="la-builder-main">
                <section class="la-card">
                    <div class="la-card-header">
                        <div>
                            <h2 class="la-card-title">Name and menu</h2>
                            <p class="la-card-subtitle">{{ editing ? 'A table that exists gets a new migration for the change.' : 'Nothing is written until you preview the files and confirm.' }}</p>
                        </div>
                    </div>
                    <div class="la-card-body la-form">
                        <div v-if="!editing" class="la-field la-form-full">
                            <div class="la-float">
                                <input id="b-component" v-model="form.component" class="la-input la-builder-component" placeholder="Blog post" autocomplete="off" aria-describedby="b-component-hint"
                                       @input="Object.assign(form, namesFor(form.component))" />
                                <label for="b-component">Component name</label>
                            </div>
                            <p id="b-component-hint" class="la-hint">Say it the way you would: Blog post. Fills in the model and table names.</p>
                        </div>
                        <div v-for="[key, label, placeholder, hint] in [
                            ['model', 'Model name', 'Post', 'Singular, in StudlyCase: Post, BlogPost.'],
                            ['table', 'Table name', 'Worked out from the model name', 'Leave empty for the usual plural: posts.'],
                            ['icon', 'Menu icon', 'database', 'Click to choose an icon, or type a Tabler icon name.'],
                            ['label', 'Menu label', 'Worked out from the model name', 'Leave empty for the plural: Posts.'],
                        ]" :key="key" class="la-field">
                            <div class="la-float">
                                <input :id="`b-${key}`" v-model="form[key]" class="la-input" :placeholder="placeholder" autocomplete="off" :readonly="!!editing && ['model', 'table'].includes(key)" @click="key === 'icon' && pickIcon()"
                                       :aria-invalid="form.errors[key] ? 'true' : undefined" :aria-describedby="`b-${key}-hint`" />
                                <label :for="`b-${key}`">{{ label }}</label>
                                <i v-if="key === 'icon'" :class="`ti ti-${form.icon.trim() || 'database'} la-icon-preview`" aria-hidden="true" />
                            </div>
                            <p :id="`b-${key}-hint`" class="la-hint">{{ hint }}</p>
                            <p v-if="form.errors[key]" class="la-error">{{ form.errors[key] }}</p>
                        </div>
                    </div>
                </section>

                <section class="la-card">
                    <div class="la-card-header">
                        <div>
                            <h2 class="la-card-title">Columns</h2>
                            <p class="la-card-subtitle">The first column you add names each record in lists and messages. To link another resource, choose Has many or Belongs to many as the type.</p>
                        </div>
                    </div>
                    <div class="la-card-body">
                        <p v-for="key in ['fields', 'has_many', 'belongs_to_many']" v-show="form.errors[key]" :key="key" class="la-error">{{ form.errors[key] }}</p>
                        <div class="la-schema">
                            <div class="la-schema-head" aria-hidden="true"><span></span><span>Column</span><span>Type</span><span>Required</span></div>
                            <div class="la-schema-row is-fixed">
                                <span class="la-schema-icon" aria-hidden="true"><i class="ti ti-key"></i></span>
                                <span class="la-schema-fixed-name">id</span>
                                <span class="la-schema-note">Number, added for you</span>
                            </div>
                            <div class="la-schema-rows">
                                <div v-for="(f, i) in form.fields" :key="f.key" class="la-schema-row">
                                    <span class="la-schema-icon" aria-hidden="true"><i :class="`ti ti-${typeIcons[f.type]}`"></i></span>
                                    <div class="la-schema-name">
                                        <span v-if="relationTypes.includes(f.type)" class="la-schema-note">No column: links records</span>
                                        <input v-else :id="`b-${f.key}-name`" v-model="f.name" class="la-input" placeholder="column_name" autocomplete="off" aria-label="Column name" :aria-invalid="error(i, 'name') ? 'true' : undefined" />
                                        <p v-if="error(i, 'name')" class="la-error">{{ error(i, 'name') }}</p>
                                    </div>
                                    <div class="la-schema-type">
                                        <select :id="`b-${f.key}-type`" v-model="f.type" class="la-input" aria-label="Type" @change="typeChanged(f)">
                                            <option v-for="type in types" :key="type" :value="type">{{ typeLabels[type] }}</option>
                                        </select>
                                        <p v-if="error(i, 'type')" class="la-error">{{ error(i, 'type') }}</p>
                                    </div>
                                    <div class="la-schema-required">
                                        <label v-if="shows.nullable.includes(f.type)" class="la-check"><input :checked="!f.nullable" type="checkbox" @change="f.nullable = !$event.target.checked" /> Required</label>
                                        <span v-else-if="!relationTypes.includes(f.type)" class="la-schema-note">Optional</span>
                                    </div>
                                    <button class="la-icon-btn" type="button" aria-label="Settings for this column" :aria-expanded="isOpen(f, i) ? 'true' : 'false'" :aria-controls="`b-${f.key}-settings`" data-la-settings
                                            @click="openRows[f.key] = !isOpen(f, i)"><i class="ti ti-adjustments-horizontal" aria-hidden="true"></i></button>
                                    <button class="la-icon-btn la-icon-btn--danger" type="button" aria-label="Remove this column" data-la-remove @click="removeRow(i)"><i class="ti ti-trash" aria-hidden="true"></i></button>

                                    <div v-show="isOpen(f, i)" :id="`b-${f.key}-settings`" class="la-schema-settings">
                                        <div class="la-builder-grid">
                                            <div v-if="shows.length.includes(f.type)">
                                                <div class="la-float">
                                                    <input :id="`b-${f.key}-length`" v-model="f.length" class="la-input" type="number" min="1" max="255" placeholder="255" />
                                                    <label :for="`b-${f.key}-length`">Length</label>
                                                </div>
                                                <p v-if="error(i, 'length')" class="la-error">{{ error(i, 'length') }}</p>
                                            </div>
                                            <div v-if="shows.kind.includes(f.type)">
                                                <div class="la-float">
                                                    <select :id="`b-${f.key}-kind`" v-model="f.kind" class="la-input">
                                                        <option value="integer">Int</option>
                                                        <option value="bigInteger">Big int</option>
                                                        <option value="decimal">Decimal, 2 places</option>
                                                    </select>
                                                    <label :for="`b-${f.key}-kind`">Number kind</label>
                                                </div>
                                            </div>
                                            <div v-if="shows.default.includes(f.type)">
                                                <div class="la-float">
                                                    <input :id="`b-${f.key}-default`" v-model="f.default" class="la-input" placeholder="None" :aria-invalid="error(i, 'default') ? 'true' : undefined" />
                                                    <label :for="`b-${f.key}-default`">Default</label>
                                                </div>
                                                <p v-if="f.type === 'boolean'" class="la-hint">1 for yes, 0 for no.</p>
                                                <p v-if="error(i, 'default')" class="la-error">{{ error(i, 'default') }}</p>
                                            </div>
                                            <template v-if="shows.range.includes(f.type)">
                                                <div v-for="[key, label] in [['min', 'Minimum'], ['max', 'Maximum']]" :key="key">
                                                    <div class="la-float">
                                                        <input :id="`b-${f.key}-${key}`" v-model="f[key]" class="la-input" type="number" min="0" placeholder="None" />
                                                        <label :for="`b-${f.key}-${key}`">{{ label }}</label>
                                                    </div>
                                                    <p v-if="error(i, key)" class="la-error">{{ error(i, key) }}</p>
                                                </div>
                                            </template>
                                            <div v-if="shows.format.includes(f.type)">
                                                <div class="la-float">
                                                    <select :id="`b-${f.key}-format`" v-model="f.format" class="la-input">
                                                        <option value="">Any text</option>
                                                        <option v-for="format in formats" :key="format" :value="format">{{ format.replace('_', ' ') }}</option>
                                                    </select>
                                                    <label :for="`b-${f.key}-format`">Format</label>
                                                </div>
                                            </div>
                                            <template v-if="shows.belongsTo.includes(f.type) || relationTypes.includes(f.type)">
                                                <div>
                                                    <div class="la-float">
                                                        <select :id="`b-${f.key}-resource`" v-model="f.resource" class="la-input" :aria-invalid="error(i, 'resource') ? 'true' : undefined">
                                                            <option value="">Choose a resource</option>
                                                            <option v-for="r in resources" :key="r.value" :value="r.value">{{ r.label }}</option>
                                                        </select>
                                                        <label :for="`b-${f.key}-resource`">Related resource</label>
                                                    </div>
                                                    <p v-if="error(i, 'resource')" class="la-error">{{ error(i, 'resource') }}</p>
                                                </div>
                                                <div v-if="shows.belongsTo.includes(f.type)">
                                                    <div class="la-float">
                                                        <select :id="`b-${f.key}-on-delete`" v-model="f.on_delete" class="la-input">
                                                            <option value="null">Clear the link</option>
                                                            <option value="cascade">Delete this record too</option>
                                                            <option value="restrict">Block the delete</option>
                                                        </select>
                                                        <label :for="`b-${f.key}-on-delete`">On delete</label>
                                                    </div>
                                                </div>
                                            </template>
                                            <div v-if="shows.options.includes(f.type)" class="la-builder-wide">
                                                <div class="la-float">
                                                    <textarea :id="`b-${f.key}-options`" v-model="f.options" class="la-input" placeholder="draft=Draft" :aria-invalid="error(i, 'options') ? 'true' : undefined"></textarea>
                                                    <label :for="`b-${f.key}-options`">Options</label>
                                                </div>
                                                <p class="la-hint">One per line, as value=Label: draft=Draft.</p>
                                                <p v-if="error(i, 'options')" class="la-error">{{ error(i, 'options') }}</p>
                                            </div>
                                        </div>
                                        <div class="la-builder-checks">
                                            <label v-if="shows.unique.includes(f.type)" class="la-check"><input v-model="f.unique" type="checkbox" /> Unique</label>
                                            <label v-if="shows.index.includes(f.type)" class="la-check"><input v-model="f.index" type="checkbox" /> Indexed</label>
                                            <template v-if="!relationTypes.includes(f.type)">
                                                <label class="la-check"><input v-model="f.on_index" type="checkbox" /> Show in list</label>
                                                <label class="la-check"><input v-model="f.on_form" type="checkbox" /> Show on form</label>
                                            </template>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <button class="la-schema-add" type="button" @click="form.fields.push(blankRow())"><i class="ti ti-plus" aria-hidden="true"></i>Add column</button>
                            <label class="la-schema-row is-fixed is-optional">
                                <span class="la-schema-icon" aria-hidden="true"><i class="ti ti-clock"></i></span>
                                <span class="la-schema-fixed-name">created_at, updated_at</span>
                                <span class="la-schema-note">When each record was added and last changed</span>
                                <span class="la-check"><input v-model="form.timestamps" type="checkbox" /> Include</span>
                            </label>
                            <label class="la-schema-row is-fixed is-optional">
                                <span class="la-schema-icon" aria-hidden="true"><i class="ti ti-trash-x"></i></span>
                                <span class="la-schema-fixed-name">deleted_at</span>
                                <span class="la-schema-note">Deleted records are kept and can be restored</span>
                                <span class="la-check"><input v-model="form.soft_deletes" type="checkbox" /> Include</span>
                            </label>
                        </div>
                    </div>
                </section>
            </div>

            <aside class="la-card la-builder-aside">
                <div class="la-card-header">
                    <div>
                        <h2 class="la-card-title">Files</h2>
                        <p class="la-card-subtitle">Written when you confirm the preview.</p>
                    </div>
                </div>
                <div class="la-card-body">
                    <ul class="la-builder-files-list">
                        <li v-for="[key, label, template, note] in files" :key="label" :class="['la-builder-file', { 'is-fixed': !key }]">
                            <template v-if="!key">
                                <i class="ti ti-circle-check" aria-hidden="true"></i>
                                <span><strong>{{ label }}</strong><code>{{ path(template) }}</code></span>
                            </template>
                            <template v-else>
                                <input :id="`b-${key}`" v-model="form[key]" type="checkbox" :disabled="key === 'seeder' && !form.factory" />
                                <label :for="`b-${key}`"><strong>{{ label }}</strong><code>{{ path(template) }}</code><span class="la-hint">{{ note }}</span></label>
                            </template>
                        </li>
                    </ul>
                    <button class="la-btn la-builder-submit" type="submit" :disabled="form.processing">{{ editing ? 'Preview changes' : 'Preview files' }}</button>
                </div>
            </aside>
        </form>

        <section v-if="preview.length" id="preview" class="la-card la-builder-section">
            <div class="la-card-header">
                <div>
                    <h2 class="la-card-title">Preview</h2>
                    <p class="la-card-subtitle">Open a file to read it. Files changed by hand, or not made by the builder, are kept unless you tick them.</p>
                </div>
            </div>
            <form class="la-card-body" @submit.prevent="create">
                <ul class="la-builder-files">
                    <li v-for="file in preview" :key="file.path">
                        <details>
                            <summary><span :class="['la-badge', statusLabels[file.status][1]]">{{ statusLabels[file.status][0] }}</span> <code>{{ file.path }}</code></summary>
                            <pre class="la-builder-code"><code>{{ file.diff ?? file.contents }}</code></pre>
                        </details>
                        <label v-if="['edited', 'conflict'].includes(file.status)" class="la-check la-builder-overwrite">
                            <input v-model="confirm.overwrite" type="checkbox" :value="file.path" /> Replace this file
                        </label>
                    </li>
                </ul>
                <template v-if="sql">
                    <h3 class="la-builder-heading">SQL the migration will run</h3>
                    <pre class="la-builder-code"><code>{{ sql }}</code></pre>
                </template>
                <div class="la-builder-confirm">
                    <div class="la-field">
                        <div class="la-float">
                            <input id="b-password" v-model="confirm.password" class="la-input" type="password" placeholder="Your password" autocomplete="current-password" required
                                   :aria-invalid="confirm.errors.password ? 'true' : undefined" />
                            <label for="b-password">Your password</label>
                        </div>
                        <p v-if="confirm.errors.password" class="la-error">{{ confirm.errors.password }}</p>
                    </div>
                    <button class="la-btn" type="submit" :disabled="confirm.processing">Write files</button>
                </div>
            </form>
        </section>

        <section v-if="deleteUrl" class="la-card la-builder-section">
            <div class="la-card-header">
                <div>
                    <h2 class="la-card-title">Delete {{ editing }}</h2>
                    <p class="la-card-subtitle">Takes it out of the menu and removes the files the builder made. Files changed by hand are kept.</p>
                </div>
            </div>
            <form class="la-card-body" @submit.prevent="destroy">
                <label class="la-check"><input v-model="removal.drop_table" type="checkbox" /> Also remove the table and every record in it</label>
                <div class="la-builder-confirm">
                    <div class="la-field">
                        <div class="la-float">
                            <input id="b-delete-password" v-model="removal.password" class="la-input" type="password" placeholder="Your password" autocomplete="current-password" required />
                            <label for="b-delete-password">Your password</label>
                        </div>
                    </div>
                    <button class="la-btn la-btn--danger" type="submit" :disabled="removal.processing">Delete {{ editing }}</button>
                </div>
            </form>
        </section>
    </Layout>
</template>
