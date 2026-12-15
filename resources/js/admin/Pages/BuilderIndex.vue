<script setup>
import { reactive } from 'vue';
import { router } from '@inertiajs/vue3';
import Layout from '../Layout.vue';

defineProps({ saved: Array, newUrl: String, title: String });

const passwords = reactive({});
const migrate = (item) => router.post(item.migrateUrl, { password: passwords[item.model] ?? '' }, { onFinish: () => { passwords[item.model] = ''; } });
</script>

<template>
    <Layout :title="title">
        <div class="la-heading">
            <div>
                <h1>Resource builder</h1>
                <p class="la-breadcrumb">Developer / Resource builder</p>
            </div>
            <a class="la-btn" :href="newUrl"><i class="ti ti-plus" aria-hidden="true"></i>New resource</a>
        </div>

        <section v-if="saved.length" class="la-card la-builder-section">
            <div class="la-card-header">
                <div>
                    <h2 class="la-card-title">Built resources</h2>
                    <p class="la-card-subtitle">Saved in database/lara-admin. Run a resource's migration to create its table and add it to the menu.</p>
                </div>
            </div>
            <div class="la-table-wrap">
                <table class="la-table">
                    <thead><tr><th>Model</th><th>Table</th><th>Status</th><th class="la-cell-acts"><span class="la-sr">Actions</span></th></tr></thead>
                    <tbody>
                        <tr v-for="item in saved" :key="item.model">
                            <td><strong>{{ item.model }}</strong></td>
                            <td><code>{{ item.table }}</code></td>
                            <td>
                                <span v-if="item.live && item.pending" class="la-badge la-badge--soft">Changes pending</span>
                                <span v-else-if="item.live" class="la-badge la-badge--success">In the menu</span>
                                <span v-else class="la-badge la-badge--soft">{{ item.migrated ? 'Table ready' : 'Migration pending' }}</span>
                            </td>
                            <td class="la-cell-acts">
                                <div class="la-builder-inline">
                                    <a class="la-btn la-btn--soft" :href="item.editUrl">Edit</a>
                                    <span v-if="item.pending && !item.runnable" class="la-hint">Review the new migration, then run php artisan migrate.</span>
                                    <form v-else-if="item.pending || !item.live" class="la-builder-inline" @submit.prevent="migrate(item)">
                                        <label class="la-sr" :for="`pw-${item.model}`">Your password</label>
                                        <input :id="`pw-${item.model}`" v-model="passwords[item.model]" class="la-table-search" type="password" placeholder="Your password" autocomplete="current-password" required />
                                        <button class="la-btn la-btn--tonal" type="submit">{{ item.pending ? 'Run migration' : 'Add to menu' }}</button>
                                    </form>
                                    <a v-else class="la-btn la-btn--tonal" :href="item.url">Open</a>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
        <section v-else class="la-card la-empty">
            <h2 class="la-card-title">No resources built yet</h2>
            <p>Name a model and list its columns. The builder writes the migration, model and panel files for you.</p>
            <a class="la-btn" :href="newUrl"><i class="ti ti-plus" aria-hidden="true"></i>New resource</a>
        </section>
    </Layout>
</template>
