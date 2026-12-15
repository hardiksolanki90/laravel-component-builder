<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Fraunces:ital,opsz,wght@0,9..144,100..900;1,9..144,100..900&display=swap">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@3/dist/tabler-icons.min.css">
<link rel="stylesheet" href="{{ \LaraAdmin\Panel::cssUrl() }}">
<script>
    {{-- Theme first, before the page paints: the saved choice, else the system setting. --}}
    document.documentElement.dataset.theme = localStorage.getItem('la-theme')
        || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
    {{-- Menu toggle and Ctrl/Cmd+K search, by event delegation so it works for every frontend. --}}
    document.addEventListener('click', function (e) {
        {{-- "Export selected" on Blade lists: download the CSV of the ticked rows. --}}
        var exportBtn = e.target.closest('[data-la-export]');
        if (exportBtn) {
            var ids = Array.from(document.querySelectorAll('[data-la-select]:checked'), function (c) { return 'ids[]=' + encodeURIComponent(c.value); });
            location.href = exportBtn.dataset.laExport + '?' + ids.join('&');
        }
        if (e.target.closest('[data-la-menu]')) { document.body.classList.toggle('la-menu-open'); }
        if (e.target.closest('[data-la-theme]')) {
            var theme = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
            document.documentElement.dataset.theme = theme;
            localStorage.setItem('la-theme', theme);
        }
    });
    {{-- Row checkboxes on Blade lists: "select all" ticks the page, and the action bar shows the count. --}}
    document.addEventListener('change', function (e) {
        var all = e.target.closest('[data-la-select-all]');
        if (! all && ! e.target.matches('[data-la-select]')) { return; }
        var table = e.target.closest('table');
        if (all) { table.querySelectorAll('[data-la-select]').forEach(function (c) { c.checked = all.checked; }); }
        var count = table.querySelectorAll('[data-la-select]:checked').length;
        var bar = document.querySelector('[data-la-bulk]');
        if (bar) { bar.hidden = count === 0; bar.querySelector('[data-la-count]').textContent = count; }
    });
    {{-- The toaster, shared by every frontend: laToast('success' | 'warning' | 'error', message), or a "la-toast" window event (Livewire's dispatch). --}}
    window.laToast = function (type, message) {
        var icons = { success: 'circle-check', warning: 'alert-triangle', error: 'alert-circle' };
        var box = document.querySelector('.la-toasts');
        if (! box) { box = document.createElement('div'); box.className = 'la-toasts'; document.body.appendChild(box); }
        var toast = document.createElement('div');
        toast.className = 'la-toast la-toast--' + (icons[type] ? type : 'success');
        toast.setAttribute('role', type === 'error' ? 'alert' : 'status');
        toast.innerHTML = '<span class="la-toast-icon"><i class="ti ti-' + (icons[type] || icons.success) + '" aria-hidden="true"></i></span>'
            + '<p></p><button class="la-toast-close" type="button" aria-label="Dismiss"><i class="ti ti-x" aria-hidden="true"></i></button>';
        toast.querySelector('p').textContent = message;
        var close = function () { toast.remove(); };
        toast.querySelector('button').addEventListener('click', close);
        box.appendChild(toast);
        setTimeout(close, type === 'error' ? 8000 : 5000);
    };
    window.addEventListener('la-toast', function (e) { laToast(e.detail.type, e.detail.message); });
    document.addEventListener('keydown', function (e) {
        var search = document.querySelector('.la-search input');
        if (search && (e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); search.focus(); }
        if (e.key === 'Escape') { document.body.classList.remove('la-menu-open'); }
    });
    {{-- The icon picker, shared by every frontend: laPickIcon(current) resolves with the chosen Tabler icon name, or null when closed.
         The names come from the icon font's own stylesheet, so the list always matches the icons the panel can show. --}}
    window.laPickIcon = function (current) {
        var dialog = document.querySelector('.la-icon-picker');
        if (! dialog) {
            dialog = document.createElement('dialog');
            dialog.className = 'la-icon-picker';
            dialog.setAttribute('aria-label', 'Choose an icon');
            dialog.innerHTML = '<div class="la-icon-picker-head"><input class="la-input" type="search" placeholder="Search icons, like user or chart" aria-label="Search icons">'
                + '<button class="la-icon-btn" type="button" aria-label="Close" data-close><i class="ti ti-x" aria-hidden="true"></i></button></div>'
                + '<div class="la-icon-picker-grid"></div><p class="la-hint" aria-live="polite"></p>';
            document.body.appendChild(dialog);
            var search = dialog.querySelector('input');
            dialog.render = function () {
                var terms = search.value.toLowerCase().split(/\s+/).filter(Boolean);
                window.laIconNames.then(function (names) {
                    var found = names.filter(function (n) { return terms.every(function (t) { return n.indexOf(t) >= 0; }); });
                    {{-- ponytail: shows the first 200 matches; there are about 6,000 icons, so searching narrows it. --}}
                    dialog.querySelector('.la-icon-picker-grid').innerHTML = found.slice(0, 200).map(function (n) {
                        return '<button type="button" class="la-icon-choice' + (n === dialog.current ? ' is-current' : '') + '" value="' + n + '" title="' + n + '"><i class="ti ti-' + n + '" aria-hidden="true"></i><span>' + n + '</span></button>';
                    }).join('');
                    dialog.querySelector('.la-hint').textContent = found.length > 200 ? 'Showing 200 of ' + found.length + '. Search to narrow it down.' : (found.length ? found.length + ' icons' : 'No icons match that search.');
                }, function () {
                    dialog.querySelector('.la-hint').textContent = 'The icon list could not be loaded. Close this and type the icon name instead.';
                });
            };
            search.addEventListener('input', dialog.render);
            dialog.addEventListener('click', function (e) {
                var choice = e.target.closest('.la-icon-choice');
                if (choice) { dialog.chosen = choice.value; dialog.close(); }
                if (e.target.closest('[data-close]') || e.target === dialog) { dialog.close(); }
            });
            dialog.addEventListener('close', function () { dialog.resolve(dialog.chosen || null); });
        }
        if (! window.laIconNames) {
            window.laIconNames = fetch(document.querySelector('link[href*="tabler-icons"]').href).then(function (r) { return r.text(); }).then(function (css) {
                return Array.from(new Set((css.match(/\.ti-[a-z0-9-]+(?=:before)/g) || []).map(function (s) { return s.slice(4); })));
            });
            window.laIconNames.catch(function () { window.laIconNames = null; });
        }
        dialog.current = current;
        dialog.chosen = null;
        dialog.querySelector('input').value = '';
        dialog.render();
        dialog.showModal();
        return new Promise(function (resolve) { dialog.resolve = resolve; });
    };
</script>
