<script setup>
import { computed, onMounted, watch } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';

defineProps({ title: { type: String, default: 'Admin' } });

const page = usePage();
const shell = computed(() => page.props.shell);

// The menu toggle lives in the root view's script; close it after each visit on small screens.
onMounted(() => document.body.classList.remove('la-menu-open'));

// Each response brings its own toasts (flash messages, failed validation); the toaster lives in the root view's head.
watch(() => shell.value.toasts, (toasts) => toasts.forEach((t) => window.laToast(t.type, t.message)), { immediate: true });
</script>

<template>
    <Head :title="`${title} – ${shell.app}`" />
    <template v-if="!shell.fullScreen">
    <aside class="la-menu" aria-label="Main menu">
        <div class="la-menu-brand">
            <Link class="la-logo" :href="shell.dashboardUrl">
                <span class="la-logo-mark" aria-hidden="true">{{ shell.app.charAt(0) }}</span>
                <span class="la-logo-text">{{ shell.app }}</span>
            </Link>
            <button class="la-icon-btn la-menu-close" type="button" data-la-menu aria-label="Close menu"><i class="ti ti-x"></i></button>
        </div>
        <nav class="la-menu-inner">
            <Link v-if="shell.showDashboard" class="la-menu-link" :href="shell.dashboardUrl" :aria-current="shell.onDashboard ? 'page' : undefined">
                <i class="ti ti-smart-home" aria-hidden="true"></i><span>Overview</span>
            </Link>
            <template v-if="shell.nav.length">
                <p class="la-menu-header">Resources</p>
                <Link v-for="item in shell.nav" :key="item.key" class="la-menu-link" :href="item.url" :aria-current="item.active ? 'page' : undefined">
                    <i :class="`ti ti-${item.icon}`" aria-hidden="true"></i><span>{{ item.label }}</span>
                </Link>
            </template>
            <template v-if="shell.builder">
                <p class="la-menu-header">Developer</p>
                <Link class="la-menu-link" :href="shell.builder.url" :aria-current="shell.builder.active ? 'page' : undefined">
                    <i class="ti ti-hammer" aria-hidden="true"></i><span>Resource builder</span>
                </Link>
            </template>
        </nav>
    </aside>
    <div class="la-overlay" data-la-menu></div>
    </template>

    <div class="la-page" :class="{ 'la-page--full': shell.fullScreen }">
        <div v-if="!shell.fullScreen" class="la-navbar-wrap">
            <header class="la-navbar">
                <button class="la-icon-btn la-menu-toggle" type="button" data-la-menu aria-label="Open menu"><i class="ti ti-menu-2"></i></button>
                <form v-if="shell.search.url" class="la-search" method="GET" :action="shell.search.url" role="search">
                    <i class="ti ti-search" aria-hidden="true"></i>
                    <input type="search" name="search" :value="shell.search.value" :placeholder="`${shell.search.placeholder} [CTRL + K]`" :aria-label="shell.search.placeholder" />
                </form>
                <div v-else class="la-search"></div>
                <button class="la-icon-btn la-theme-toggle" type="button" data-la-theme aria-label="Switch between light and dark mode"><i class="ti ti-moon" aria-hidden="true"></i><i class="ti ti-sun" aria-hidden="true"></i></button>
                <details v-if="shell.user" class="la-user">
                    <summary aria-label="Account menu"><span class="la-avatar">{{ shell.user.initials }}</span><span class="la-online"></span></summary>
                    <div class="la-dropdown">
                        <div class="la-dropdown-user">
                            <span class="la-avatar">{{ shell.user.initials }}</span>
                            <div style="min-width: 0"><strong>{{ shell.user.name }}</strong><small>{{ shell.user.email }}</small></div>
                        </div>
                        <!-- A real form post: logout ends on the Blade sign-in page, outside Inertia. -->
                        <form method="POST" :action="shell.logoutUrl">
                            <input type="hidden" name="_token" :value="shell.csrf" />
                            <button class="la-dropdown-item" type="submit"><i class="ti ti-logout" aria-hidden="true"></i>Log out</button>
                        </form>
                    </div>
                </details>
            </header>
        </div>

        <main id="main" class="la-content">
            <Link v-if="shell.fullScreen" class="la-full-exit" :href="shell.dashboardUrl"><i class="ti ti-arrow-left" aria-hidden="true"></i>Back to {{ shell.app }}</Link>
            <slot />
        </main>
        <footer v-if="!shell.fullScreen" class="la-footer">© {{ new Date().getFullYear() }} {{ shell.app }}</footer>
    </div>
</template>
