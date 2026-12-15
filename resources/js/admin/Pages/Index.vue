<script setup>
import { computed, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import Layout from '../Layout.vue';

const props = defineProps({
    resource: Object, search: String, sort: String, direction: String, columns: Array, filters: Array,
    actions: Array, actionUrl: String, exportUrl: String, exportSelectedUrl: String, rows: Array, pagination: Object, title: String,
});

const noun = props.resource.singular.toLowerCase();
const nouns = props.resource.label.toLowerCase();
const plural = (n) => (n === 1 ? noun : nouns);

// Search, filters and sort travel together in the URL, so changing one keeps the others.
const query = ref(props.search);
function visit(changes) {
    const filters = Object.fromEntries(props.filters.map((f) => [f.name, f.value]));
    const params = {
        search: props.search || undefined,
        sort: props.sort || undefined,
        direction: props.sort ? props.direction : undefined,
        per_page: new URLSearchParams(location.search).get('per_page') || undefined,
        filters,
        ...changes,
    };
    params.filters = Object.fromEntries(Object.entries(params.filters).filter(([, v]) => v !== ''));
    router.get(props.resource.url, params, { preserveState: true, preserveScroll: true, replace: true });
}
const filtering = computed(() => props.search || props.filters.some((f) => f.value !== ''));

// Ticked rows and the bulk action bar.
const selected = ref([]);
const action = ref(props.actions[0]?.key ?? '');
const allSelected = computed(() => props.rows.length > 0 && props.rows.every((r) => selected.value.includes(String(r.id))));
const hasActions = computed(() => props.actions.length > 0 && props.rows.length > 0);
function toggleAll() {
    selected.value = allSelected.value ? [] : props.rows.map((r) => String(r.id));
}
function runAction() {
    const chosen = props.actions.find((a) => a.key === action.value);
    if (chosen?.destructive && ! confirm(`${chosen.name} ${selected.value.length} ${plural(selected.value.length)}? This can't be undone.`)) {
        return;
    }
    router.post(props.actionUrl, { action: action.value, ids: selected.value }, { preserveScroll: true, onSuccess: () => (selected.value = []) });
}

const exportSelectedHref = computed(() => `${props.exportSelectedUrl}?${new URLSearchParams(selected.value.map((id) => ['ids[]', id]))}`);
const sortIcon = (c) => ({ asc: 'ti-arrow-up', desc: 'ti-arrow-down' })[c.sorted] ?? 'ti-arrows-sort';

function destroy(row) {
    if (confirm(`Delete ${row.title}? This can't be undone.`)) {
        router.delete(row.deleteUrl, { preserveScroll: true });
    }
}
</script>

<template>
    <Layout :title="title">
        <div class="la-heading">
            <div>
                <h1>{{ resource.label }}</h1>
                <p class="la-breadcrumb"><template v-if="$page.props.shell.showDashboard"><Link :href="$page.props.shell.dashboardUrl">Overview</Link> / </template>{{ pagination.total.toLocaleString() }} {{ plural(pagination.total) }}{{ search ? ` matching “${search}”` : '' }}</p>
            </div>
            <div class="la-table-tools">
                <select v-for="f in filters" :key="f.name" class="la-table-search la-filter" :value="f.value" :aria-label="`Filter by ${f.label.toLowerCase()}`"
                        @change="visit({ filters: { ...Object.fromEntries(filters.map((x) => [x.name, x.value])), [f.name]: $event.target.value } })">
                    <option value="">{{ f.label }}: All</option>
                    <option v-for="o in f.options" :key="o.value" :value="o.value">{{ o.label }}</option>
                </select>
                <form role="search" @submit.prevent="visit({ search: query })">
                    <input v-model="query" class="la-table-search" type="search" :placeholder="`Search ${nouns}`" :aria-label="`Search ${nouns}`" />
                </form>
                <a class="la-btn la-btn--tonal" :href="exportUrl" download><i class="ti ti-download" aria-hidden="true"></i>Export</a>
                <Link v-if="resource.createUrl" class="la-btn" :href="resource.createUrl"><i class="ti ti-plus" aria-hidden="true"></i>New {{ noun }}</Link>
            </div>
        </div>

        <section class="la-card">
            <div v-if="hasActions && selected.length" class="la-bulk">
                <span><strong>{{ selected.length }}</strong> selected</span>
                <select v-model="action" class="la-table-search la-filter" aria-label="Action">
                    <option v-for="a in actions" :key="a.key" :value="a.key">{{ a.name }}</option>
                </select>
                <button class="la-btn" type="button" @click="runAction">Run</button>
                <a class="la-btn la-btn--tonal" :href="exportSelectedHref" download><i class="ti ti-download" aria-hidden="true"></i>Export selected</a>
                <span v-if="$page.props.errors?.ids" class="la-error">{{ $page.props.errors.ids }}</span>
            </div>

            <div class="la-table-wrap">
                <table class="la-table">
                    <thead>
                        <tr>
                            <th v-if="hasActions" class="la-cell-check" scope="col">
                                <input type="checkbox" aria-label="Select all on this page" :checked="allSelected" @change="toggleAll" />
                            </th>
                            <th class="la-cell-id" scope="col">ID</th>
                            <th v-for="c in columns" :key="c.name" scope="col" :aria-sort="c.sorted ? (c.sorted === 'asc' ? 'ascending' : 'descending') : undefined">
                                <Link v-if="c.sortable" class="la-sort" :href="c.sortUrl" preserve-scroll>{{ c.label }}<i :class="['ti', sortIcon(c)]" aria-hidden="true"></i></Link>
                                <template v-else>{{ c.label }}</template>
                            </th>
                            <th class="la-cell-acts" scope="col">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in rows" :key="row.id">
                            <td v-if="hasActions" class="la-cell-check">
                                <input v-model="selected" type="checkbox" :value="String(row.id)" :aria-label="`Select ${row.title}`" />
                            </td>
                            <td class="la-cell-id">#{{ row.id }}</td>
                            <td v-for="(c, i) in columns" :key="c.name">
                                <div v-if="i === 0" class="la-cell-main">
                                    <img v-if="row.avatar" class="la-avatar la-avatar--sm" :src="row.avatar" alt="" />
                                    <span v-else class="la-avatar la-avatar--sm">{{ row.initials }}</span>
                                    <Link v-if="row.showUrl" :href="row.showUrl"><strong>{{ row.cells[c.name] }}</strong></Link>
                                    <strong v-else>{{ row.cells[c.name] }}</strong>
                                </div>
                                <template v-else>{{ row.cells[c.name] }}</template>
                            </td>
                            <td class="la-cell-acts">
                                <Link v-if="row.showUrl" class="la-icon-btn" :href="row.showUrl" :aria-label="`View ${row.title}`"><i class="ti ti-eye"></i></Link>
                                <Link v-if="row.editUrl" class="la-icon-btn" :href="row.editUrl" :aria-label="`Edit ${row.title}`"><i class="ti ti-pencil"></i></Link>
                                <button v-if="row.deleteUrl" class="la-icon-btn la-icon-btn--danger" type="button" :aria-label="`Delete ${row.title}`" @click="destroy(row)"><i class="ti ti-trash"></i></button>
                            </td>
                        </tr>
                        <tr v-if="!rows.length">
                            <td class="la-empty" :colspan="columns.length + (hasActions ? 3 : 2)">
                                <template v-if="filtering">No {{ nouns }} match. Try a different search or filter.</template>
                                <template v-else>No {{ nouns }} yet. <Link v-if="resource.createUrl" :href="resource.createUrl">Add the first one</Link>.</template>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="la-pager">
                <span>Showing {{ pagination.from ?? 0 }} to {{ pagination.to ?? 0 }} of {{ pagination.total.toLocaleString() }} entries</span>
                <div class="la-pager-controls">
                    <label class="la-per-page">Rows per page
                        <select class="la-table-search la-filter" :value="pagination.perPage" @change="router.get(pagination.perPageOptions.find((o) => o.value === Number($event.target.value)).url, {}, { preserveScroll: true })">
                            <option v-for="o in pagination.perPageOptions" :key="o.value" :value="o.value">{{ o.value }}</option>
                        </select>
                    </label>
                    <nav aria-label="Pages">
                        <Link v-if="pagination.prev" class="la-page-btn" :href="pagination.prev" preserve-scroll aria-label="Previous page"><i class="ti ti-chevron-left"></i></Link>
                        <span v-else class="la-page-btn" aria-disabled="true"><i class="ti ti-chevron-left"></i></span>
                        <template v-for="(link, i) in pagination.links" :key="i">
                            <span v-if="link.page === null" class="la-page-gap" aria-hidden="true">…</span>
                            <span v-else-if="link.active" class="la-page-btn la-page-btn--current" aria-current="page">{{ link.page }}</span>
                            <Link v-else class="la-page-btn" :href="link.url" preserve-scroll :aria-label="`Page ${link.page}`">{{ link.page }}</Link>
                        </template>
                        <Link v-if="pagination.next" class="la-page-btn" :href="pagination.next" preserve-scroll aria-label="Next page"><i class="ti ti-chevron-right"></i></Link>
                        <span v-else class="la-page-btn" aria-disabled="true"><i class="ti ti-chevron-right"></i></span>
                    </nav>
                </div>
            </div>
        </section>
    </Layout>
</template>
