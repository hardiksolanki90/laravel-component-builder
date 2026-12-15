<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import Layout from '../Layout.vue';

const props = defineProps({
    resource: Object, editing: Boolean, heading: String, action: String, method: String, fields: Array, title: String,
});

const noun = props.resource.singular.toLowerCase();
const form = useForm(Object.fromEntries(props.fields.map((f) => [f.name, f.value])));
const inputType = (t) => (['text', 'email', 'number', 'password', 'date'].includes(t) ? t : 'text');
const describedBy = (f) => [f.hint && `f-${f.name}-hint`, form.errors[f.name] && `f-${f.name}-error`].filter(Boolean).join(' ') || undefined;

function submit() {
    // Always POST with _method, so files upload on edits too (PHP only reads multipart bodies on POST).
    form.transform((data) => ({ ...data, _method: props.method })).post(props.action);
}
</script>

<template>
    <Layout :title="title">
        <div class="la-heading">
            <div>
                <h1>{{ heading }}</h1>
                <p class="la-breadcrumb">
                    <template v-if="$page.props.shell.showDashboard"><Link :href="$page.props.shell.dashboardUrl">Overview</Link> / </template><Link :href="resource.url">{{ resource.label }}</Link> / {{ editing ? 'Edit' : 'New' }}
                </p>
            </div>
        </div>

        <section class="la-card">
            <div class="la-card-header">
                <div>
                    <h2 class="la-card-title">{{ editing ? `${resource.singular} details` : `New ${noun}` }}</h2>
                    <p class="la-card-subtitle">{{ editing ? 'Update the fields, then save your changes.' : `Fill in the fields, then create the ${noun}.` }}</p>
                </div>
            </div>
            <form class="la-card-body" novalidate @submit.prevent="submit">
                <div class="la-form">
                    <div v-for="f in fields" :key="f.name" :class="['la-field', { 'la-form-full': ['textarea', 'boolean', 'file', 'image'].includes(f.type) }]">
                        <div v-if="['file', 'image'].includes(f.type)" class="la-upload">
                            <img v-if="f.file && f.type === 'image'" class="la-upload-preview" :src="f.file.url" :alt="`Current ${f.label.toLowerCase()}`" />
                            <a v-else-if="f.file" class="la-upload-preview la-upload-preview--file" :href="f.file.url" target="_blank" rel="noopener"><i class="ti ti-file" aria-hidden="true"></i></a>
                            <div class="la-upload-body">
                                <label class="la-upload-label" :for="`f-${f.name}`">{{ f.label }}</label>
                                <a v-if="f.file && f.type === 'file'" class="la-upload-current" :href="f.file.url" target="_blank" rel="noopener">{{ f.file.name }}</a>
                                <input :id="`f-${f.name}`" class="la-upload-input" type="file" :accept="f.type === 'image' ? 'image/jpeg,image/png,image/gif,image/webp' : undefined"
                                       :aria-invalid="form.errors[f.name] ? 'true' : undefined" :aria-describedby="describedBy(f)"
                                       @input="form[f.name] = $event.target.files[0] ?? null" />
                            </div>
                        </div>
                        <label v-else-if="f.type === 'boolean'" class="la-check" :for="`f-${f.name}`">
                            <input :id="`f-${f.name}`" v-model="form[f.name]" type="checkbox" />
                            {{ f.label }}
                        </label>
                        <div v-else class="la-float">
                            <select v-if="f.type === 'belongsToMany'" :id="`f-${f.name}`" v-model="form[f.name]" class="la-input" multiple
                                    :aria-invalid="form.errors[f.name] ? 'true' : undefined" :aria-describedby="describedBy(f)">
                                <option v-for="o in f.options" :key="o.value" :value="o.value">{{ o.label }}</option>
                            </select>
                            <select v-else-if="['select', 'belongsTo'].includes(f.type)" :id="`f-${f.name}`" v-model="form[f.name]" class="la-input"
                                    :aria-invalid="form.errors[f.name] ? 'true' : undefined" :aria-describedby="describedBy(f)">
                                <option value="">Choose {{ f.label.toLowerCase() }}</option>
                                <option v-for="o in f.options" :key="o.value" :value="o.value">{{ o.label }}</option>
                            </select>
                            <textarea v-else-if="f.type === 'textarea'" :id="`f-${f.name}`" v-model="form[f.name]" class="la-input" :placeholder="f.placeholder"
                                      :aria-invalid="form.errors[f.name] ? 'true' : undefined" :aria-describedby="describedBy(f)"></textarea>
                            <input v-else :id="`f-${f.name}`" v-model="form[f.name]" class="la-input" :type="inputType(f.type)" :placeholder="f.placeholder"
                                   :autocomplete="f.type === 'password' ? 'new-password' : undefined"
                                   :aria-invalid="form.errors[f.name] ? 'true' : undefined" :aria-describedby="describedBy(f)" />
                            <label :for="`f-${f.name}`">{{ f.label }}</label>
                        </div>
                        <p v-if="f.hint" :id="`f-${f.name}-hint`" class="la-hint">{{ f.hint }}</p>
                        <p v-if="form.errors[f.name]" :id="`f-${f.name}-error`" class="la-error">{{ form.errors[f.name] }}</p>
                    </div>
                </div>

                <div class="la-form-acts" style="margin-top: 24px">
                    <button class="la-btn" type="submit" :disabled="form.processing">{{ editing ? 'Save changes' : `Create ${noun}` }}</button>
                    <Link class="la-btn la-btn--soft" :href="resource.url">Cancel</Link>
                </div>
            </form>
        </section>
    </Layout>
</template>
