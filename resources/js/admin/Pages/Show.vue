<script setup>
import { Link, router } from '@inertiajs/vue3';
import Layout from '../Layout.vue';

const props = defineProps({ resource: Object, heading: String, fields: Array, editUrl: String, deleteUrl: String, title: String });

function destroy() {
    if (confirm(`Delete ${props.heading}? This can't be undone.`)) {
        router.delete(props.deleteUrl);
    }
}
</script>

<template>
    <Layout :title="title">
        <div class="la-heading">
            <div>
                <h1>{{ heading }}</h1>
                <p class="la-breadcrumb">
                    <template v-if="$page.props.shell.showDashboard"><Link :href="$page.props.shell.dashboardUrl">Overview</Link> / </template><Link :href="resource.url">{{ resource.label }}</Link> / {{ heading }}
                </p>
            </div>
            <div class="la-table-tools">
                <button v-if="deleteUrl" class="la-btn la-btn--danger" type="button" @click="destroy"><i class="ti ti-trash" aria-hidden="true"></i>Delete</button>
                <Link v-if="editUrl" class="la-btn" :href="editUrl"><i class="ti ti-pencil" aria-hidden="true"></i>Edit</Link>
            </div>
        </div>

        <section class="la-card">
            <div class="la-card-header"><div><h2 class="la-card-title">{{ resource.singular }} details</h2></div></div>
            <dl class="la-details">
                <div v-for="f in fields" :key="f.label">
                    <dt>{{ f.label }}</dt>
                    <dd>
                        <img v-if="f.type === 'image' && f.url" class="la-detail-image" :src="f.url" :alt="f.label" />
                        <a v-else-if="f.type === 'file' && f.url" :href="f.url" target="_blank" rel="noopener"><i class="ti ti-download" aria-hidden="true"></i> {{ f.value }}</a>
                        <template v-else>{{ f.value }}</template>
                    </dd>
                </div>
            </dl>
        </section>
    </Layout>
</template>
