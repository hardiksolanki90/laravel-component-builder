<script setup>
import { Link } from '@inertiajs/vue3';
import Layout from '../Layout.vue';

const props = defineProps({ stats: Object, today: String, title: String });

const s = props.stats;
const plural = (word, n) => (n === 1 ? word : `${word}s`);
const abbreviate = (n) => new Intl.NumberFormat('en', { notation: 'compact', maximumFractionDigits: 1 }).format(n);
const change = (v) => `${v >= 0 ? '+' : ''}${v}%`;
const tones = ['', 'info', 'danger'];
const trackerTones = ['', 'accent', 'danger'];
const share = (res) => (s.thisWeek ? Math.round((res.week / s.thisWeek) * 100) : 0);
</script>

<template>
    <Layout :title="title">
        <div class="la-grid">
            <section class="la-card la-hero la-col-6">
                <h2 class="la-card-title">Records overview</h2>
                <p class="la-hero-sub">{{ s.total.toLocaleString() }} {{ plural('record', s.total) }} across {{ s.resources.length }} {{ plural('resource', s.resources.length) }}</p>
                <h3 class="la-hero-label">Resources</h3>
                <ul v-if="s.resources.length" class="la-hero-list">
                    <li v-for="res in s.resources.slice(0, 4)" :key="res.key"><span class="la-hero-chip">{{ abbreviate(res.count) }}</span><Link :href="res.url">{{ res.label }}</Link></li>
                </ul>
                <p v-else>Add a resource class to config/lara-admin.php to see it here.</p>
                <div class="la-hero-art" aria-hidden="true"><i class="ti ti-chart-donut-3"></i></div>
            </section>

            <section class="la-card la-col-3">
                <div class="la-card-body" style="padding-bottom: 0">
                    <h2 class="la-card-title">Records added</h2>
                    <p class="la-card-subtitle" style="margin-top: 12px">Last 14 days</p>
                    <p class="la-figure-sm">{{ s.fortnight.toLocaleString() }}</p>
                </div>
                <svg class="la-spark" viewBox="0 0 300 100" preserveAspectRatio="none" role="img" aria-label="Records added per day over the last 14 days">
                    <defs><linearGradient id="la-spark-fill" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#98bdff" stop-opacity="0.32" /><stop offset="1" stop-color="#98bdff" stop-opacity="0" /></linearGradient></defs>
                    <path class="area" :d="s.spark.area" /><path class="line" :d="s.spark.line" />
                </svg>
            </section>

            <section class="la-card la-col-3">
                <div class="la-card-body">
                    <div style="display: flex; justify-content: space-between; gap: 8px">
                        <p style="color: var(--la-body)">Added this week</p>
                        <span v-if="s.weekChange !== null" :class="s.weekChange >= 0 ? 'la-up' : 'la-down'">{{ change(s.weekChange) }}</span>
                    </div>
                    <p class="la-figure-sm">{{ s.thisWeek.toLocaleString() }}</p>
                    <div class="la-versus">
                        <div class="la-versus-col">
                            <p class="la-versus-label">This week</p>
                            <p class="la-figure-sm" style="font-size: 18px; margin-top: 14px">{{ s.weekShare }}%</p>
                            <p class="la-small la-muted">{{ s.thisWeek.toLocaleString() }}</p>
                        </div>
                        <div class="la-versus-divider"><span class="la-vs">VS</span></div>
                        <div class="la-versus-col">
                            <p class="la-versus-label">Last week</p>
                            <p class="la-figure-sm" style="font-size: 18px; margin-top: 14px">{{ 100 - s.weekShare }}%</p>
                            <p class="la-small la-muted">{{ s.lastWeek.toLocaleString() }}</p>
                        </div>
                    </div>
                    <div class="la-split" role="img" :aria-label="`This week ${s.weekShare} percent, last week ${100 - s.weekShare} percent`"><span :style="{ width: `${s.weekShare}%` }"></span></div>
                </div>
            </section>

            <section class="la-card la-col-6">
                <div class="la-card-header"><div><h2 class="la-card-title">Weekly report</h2><p class="la-card-subtitle">Records added per day</p></div></div>
                <div class="la-card-body" style="padding-top: 0">
                    <div class="la-report">
                        <div>
                            <div class="la-report-figure">
                                <span class="la-figure">{{ s.thisWeek.toLocaleString() }}</span>
                                <span v-if="s.weekChange !== null" :class="s.weekChange >= 0 ? 'la-badge--success' : 'la-badge--danger'">{{ change(s.weekChange) }}</span>
                            </div>
                            <p class="la-report-note">Added this week, compared with {{ s.lastWeek.toLocaleString() }} last week.</p>
                        </div>
                        <div class="la-bars" role="img" aria-label="Records added each day this week">
                            <div v-for="day in s.days" :key="day.label" :class="['la-bar', { 'la-bar--today': day.today }]" :title="`${day.count} on ${day.label}`">
                                <div class="la-bar-track"><span class="la-bar-fill" :style="{ height: `${day.height}%` }"></span></div>
                                <small>{{ day.label }}</small>
                            </div>
                        </div>
                    </div>
                    <div v-if="s.resources.length" class="la-report-split">
                        <div v-for="(res, i) in s.resources.slice(0, 3)" :key="res.key">
                            <h3><span :class="['la-tile la-tile--sm', tones[i] && `la-tile--${tones[i]}`]"><i :class="`ti ti-${res.icon}`"></i></span><span>{{ res.label }}</span></h3>
                            <p class="la-figure-sm">{{ res.week.toLocaleString() }}</p>
                            <div :class="['la-progress', tones[i] && `la-progress--${tones[i]}`]"><span :style="{ width: `${share(res)}%` }"></span></div>
                        </div>
                    </div>
                </div>
            </section>

            <section class="la-card la-col-6">
                <div class="la-card-header"><div><h2 class="la-card-title">Records tracker</h2><p class="la-card-subtitle">All resources</p></div></div>
                <div class="la-card-body" style="padding-top: 0">
                    <div class="la-tracker">
                        <div>
                            <p class="la-figure">{{ s.total.toLocaleString() }}</p>
                            <p>Total records</p>
                            <ul class="la-tracker-list">
                                <li v-for="(res, i) in s.resources.slice(0, 3)" :key="res.key">
                                    <span :class="['la-tile la-tile--lg', trackerTones[i] && `la-tile--${trackerTones[i]}`]"><i :class="`ti ti-${res.icon}`"></i></span>
                                    <div><Link :href="res.url"><strong>{{ res.label }}</strong></Link><small>{{ res.count.toLocaleString() }}</small></div>
                                </li>
                            </ul>
                        </div>
                        <div class="la-gauge" role="img" :aria-label="`${s.monthShare} percent of records were added this month`">
                            <svg viewBox="0 0 200 200" aria-hidden="true">
                                <line v-for="(t, i) in s.gauge" :key="i" :x1="t.x1" :y1="t.y1" :x2="t.x2" :y2="t.y2" :class="{ on: t.on }" />
                            </svg>
                            <div class="la-gauge-label"><small>Added this month</small><strong>{{ s.monthShare }}%</strong></div>
                        </div>
                    </div>
                </div>
            </section>

            <section class="la-card la-col-12">
                <div class="la-table-header" style="padding-bottom: 20px"><div><h2 class="la-card-title">Latest records</h2><p class="la-card-subtitle">Newest first, across all resources</p></div></div>
                <div class="la-table-wrap">
                    <table class="la-table">
                        <thead><tr><th scope="col">Record</th><th scope="col">Resource</th><th scope="col">Added</th><th class="la-cell-acts" scope="col"><span class="la-sr">Actions</span></th></tr></thead>
                        <tbody>
                            <tr v-for="row in s.latest" :key="row.key">
                                <td><div class="la-cell-main"><span class="la-tile"><i :class="`ti ti-${row.icon}`"></i></span><strong>{{ row.title }}</strong></div></td>
                                <td>{{ row.resource }}</td>
                                <td>{{ row.date }}</td>
                                <td class="la-cell-acts"><Link v-if="row.url" class="la-icon-btn" :href="row.url" :aria-label="`Edit ${row.title}`"><i class="ti ti-pencil"></i></Link></td>
                            </tr>
                            <tr v-if="!s.latest.length"><td class="la-empty" colspan="4">Nothing has been added yet.</td></tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </Layout>
</template>
