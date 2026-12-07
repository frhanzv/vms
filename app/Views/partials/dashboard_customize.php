<?php
/**
 * "Customize" for the Staff / Vendor / Vehicle dashboards: works like the Visitor dashboard -
 * edit mode puts a drag bar + hide button on each card (data-dc="key"), and a side drawer
 * (collapse tab, arrows, eye) with Reset and Done.
 *
 *   - everyone arranges THEIR OWN view, from the cards the client allows
 *   - a client superadmin can switch to "Whole client" to set the default for
 *     everybody in that client (and which cards exist for them at all)
 *   - the platform superadmin gets a link to pick a client
 *
 * Usage: <?= view('partials/dashboard_customize', ['dash' => 'staff']) ?>
 */
helper(['dashboard_cards', 'role', 'feature']);

$reg = dash_card_registry()[$dash] ?? null;
if (! $reg) {
    return;
}

$userId   = (int) session()->get('user_id');
$clientId = (int) current_client_id();
$isClientAdmin = is_client_superadmin() && $clientId > 0;
$isPlatform    = is_platform_superadmin();

$build = static function (string $scopeType, int $scopeId, bool $onlyAllowed) use ($dash, $reg, $clientId, $userId) {
    $rows  = dash_card_rows($scopeType, $scopeId, $dash);
    $order = dash_card_order($dash, $clientId, $scopeType === 'client' ? 0 : $userId);
    $items = [];
    foreach ($order as $key) {
        if ($onlyAllowed && ! dash_card_allowed($dash, $key)) {
            continue;
        }
        $items[] = [
            'key'    => $key,
            'label'  => $reg['cards'][$key]['label'],
            'group'  => $reg['cards'][$key]['group'],
            'hidden' => isset($rows[$key]) ? ! $rows[$key]['visible'] : ($scopeType === 'user' && ! dash_card_default_on($dash, $key)),
        ];
    }

    return $items;
};

$data = [
    'dash'   => $dash,
    'me'     => $build('user', $userId, true),
    'client' => $isClientAdmin ? $build('client', $clientId, false) : [],
    'canClient' => $isClientAdmin,
    'url'    => base_url('dashboard/cards/mine'),
    'csrf'   => csrf_hash(),
    'csrfHeader' => csrf_header(),
];
if (! $data['me'] && ! $data['canClient']) {
    return;
}
?>
<style>
    /* same edit mode as the Visitor dashboard: a drag bar with a hide button on every card */
    .dc-bar { display: none; }
    body.dc-edit-mode .dc-bar { display: flex; }
    body.dc-edit-mode [data-dc] > :not(.dc-bar) { pointer-events: none; }
    body.dc-edit-mode [data-dc] { outline: 2px dashed rgb(19 127 236 / .35); outline-offset: 2px; border-radius: .75rem; }
    #dc-drawer { transform: translateX(100%); transition: transform .3s cubic-bezier(.4,0,.2,1); }
    #dc-drawer.open { transform: translateX(0); }
    .dc-ghost { opacity: .35; }
</style>

<button type="button" id="dc-open" class="flex items-center gap-1.5 h-10 px-4 bg-surface-light dark:bg-surface-dark border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800 text-sm font-medium rounded-lg shadow-sm transition-colors">
    <span class="material-symbols-outlined text-[20px]">dashboard_customize</span>
    <span class="hidden sm:inline">Customize</span>
</button>

<!-- Drawer tab: stays at screen right edge; moves left when drawer is open -->
<button type="button" id="dc-tab" class="fixed top-1/2 -translate-y-1/2 z-[98] hidden flex-col items-center justify-center w-9 h-16 bg-primary hover:bg-primary-dark text-white rounded-l-xl shadow-lg" style="right:0; transition: right .3s cubic-bezier(.4,0,.2,1);" title="Toggle panel">
    <span id="dc-tab-icon" class="material-symbols-outlined text-[22px]">chevron_left</span>
</button>

<aside id="dc-drawer" class="fixed top-0 right-0 h-full w-80 bg-surface-light dark:bg-surface-dark border-l border-slate-200 dark:border-slate-700 shadow-2xl z-[97] flex flex-col" aria-label="Customize dashboard">
    <div class="flex items-center justify-between px-5 py-4 border-b border-slate-200 dark:border-slate-700 flex-shrink-0">
        <div class="flex items-center gap-2">
            <span class="material-symbols-outlined text-primary">dashboard_customize</span>
            <h2 class="text-base font-bold text-slate-900 dark:text-white">Customize Dashboard</h2>
        </div>
        <button type="button" id="dc-reset" class="flex items-center gap-1 px-2 py-1 rounded-lg text-xs font-medium text-slate-400 hover:text-red-600 hover:bg-red-50 dark:hover:bg-red-900/20 transition-colors mr-1" title="Reset to default">
            <span class="material-symbols-outlined text-[16px]">restart_alt</span>Reset
        </button>
    </div>
    <div class="px-5 py-3 bg-primary/5 border-b border-primary/20 flex-shrink-0 space-y-2">
        <div class="flex items-center gap-2 text-primary text-xs font-medium"><span class="material-symbols-outlined text-[16px]">drag_indicator</span>Drag the handle on each widget to reorder</div>
        <div class="flex items-center gap-2 text-slate-500 dark:text-slate-400 text-xs"><span class="material-symbols-outlined text-[16px]">visibility_off</span>Click the eye button on a widget to hide it</div>
        <?php if ($isClientAdmin): ?>
        <div class="inline-flex rounded-lg border border-slate-200 bg-surface-light p-0.5 text-xs font-semibold dark:border-slate-600 dark:bg-slate-800" role="group" aria-label="Apply changes to">
            <button type="button" data-scope="me" class="dc-scope rounded-md px-3 py-1.5">Just me</button>
            <button type="button" data-scope="client" class="dc-scope rounded-md px-3 py-1.5">Whole client</button>
        </div>
        <p id="dc-scope-note" class="text-xs text-slate-500"></p>
        <?php endif; ?>
        <?php if ($isPlatform): ?>
        <a href="<?= base_url('config/dashboard-cards') ?>" class="inline-flex items-center gap-1 text-xs font-semibold text-primary hover:underline"><span class="material-symbols-outlined text-[16px]">tune</span>Set the cards for a whole client</a>
        <?php endif; ?>
    </div>
    <div id="dc-list" class="flex-1 overflow-y-auto px-4 py-3 space-y-2"></div>
    <div class="px-5 py-4 border-t border-slate-200 dark:border-slate-700 flex-shrink-0 space-y-2">
        <p id="dc-error" class="hidden text-center text-xs text-red-600"></p>
        <button type="button" id="dc-done" class="w-full flex items-center justify-center gap-2 h-10 bg-primary hover:bg-primary-dark text-white text-sm font-bold rounded-lg transition-colors">
            <span class="material-symbols-outlined text-[18px]">check</span>Done
        </button>
        <p id="dc-saved" class="text-center text-xs text-green-600 hidden">Layout saved!</p>
    </div>
</aside>

<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js"></script>
<script>
(function () {
    var CFG = <?= json_encode($data, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
    var scope = 'me', collapsed = false, sortables = [];
    var state = { me: CFG.me.slice(), client: CFG.client.slice() };
    var drawer = document.getElementById('dc-drawer'), tab = document.getElementById('dc-tab'), list = document.getElementById('dc-list');
    var launcher = function () { return document.getElementById('analytics-assistant-launcher'); };
    function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
    function card(key) { return document.querySelector('[data-dc="' + key + '"]'); }
    function item(key) { return state[scope].find(function (i) { return i.key === key; }); }

    // ---- edit mode on the page (like the Visitor dashboard) ----
    function addBars() {
        document.querySelectorAll('[data-dc]').forEach(function (el) {
            if (el.querySelector(':scope > .dc-bar')) return;
            var it = item(el.dataset.dc) || CFG.me.find(function (i) { return i.key === el.dataset.dc; });
            var bar = document.createElement('div');
            bar.className = 'dc-bar col-span-full basis-full w-full items-center justify-between bg-slate-100 dark:bg-slate-800 rounded-t-xl px-3 py-1.5 border border-b-0 border-slate-200 dark:border-slate-700 select-none cursor-grab';
            bar.innerHTML = '<div class="flex items-center gap-2 text-slate-500 dark:text-slate-400"><span class="material-symbols-outlined text-[18px]">drag_indicator</span><span class="text-xs font-medium">' + esc(it ? it.label : el.dataset.dc) + '</span></div>'
                + '<button type="button" class="dc-bar-hide flex items-center text-xs text-red-500 hover:text-red-700 px-2 py-0.5 rounded hover:bg-red-50 dark:hover:bg-red-900/20" title="Hide"><span class="material-symbols-outlined text-[16px]">visibility_off</span></button>';
            bar.querySelector('.dc-bar-hide').addEventListener('click', function (e) { e.stopPropagation(); setHidden(el.dataset.dc, true); });
            el.insertBefore(bar, el.firstChild);
        });
    }
    // Cards are placed with CSS `order`; put them in that order in the DOM so dragging matches what is seen.
    function prepareParents() {
        var parents = [];
        document.querySelectorAll('[data-dc]').forEach(function (el) { if (parents.indexOf(el.parentNode) < 0) parents.push(el.parentNode); });
        parents.forEach(function (p) {
            var kids = Array.prototype.slice.call(p.children);
            kids.sort(function (a, b) { return (parseInt(getComputedStyle(a).order, 10) || 0) - (parseInt(getComputedStyle(b).order, 10) || 0); });
            kids.forEach(function (k, i) { p.appendChild(k); k.style.order = i; });
            if (window.Sortable && kids.filter(function (k) { return k.hasAttribute('data-dc'); }).length > 1) {
                sortables.push(Sortable.create(p, { handle: '.dc-bar', draggable: '[data-dc]', animation: 150, ghostClass: 'dc-ghost', onEnd: syncFromPage }));
            }
        });
    }
    // after a drag on the page: re-number the CSS order and follow it in the list
    function syncFromPage() {
        document.querySelectorAll('[data-dc]').forEach(function (el) { Array.prototype.forEach.call(el.parentNode.children, function (k, i) { k.style.order = i; }); });
        var pos = {}; var n = 0;
        document.querySelectorAll('[data-dc]').forEach(function (el) { pos[el.dataset.dc] = n++; });
        var arr = state[scope];
        // keep each group's slots, re-sort the rendered cards inside them by their page position
        var groups = {};
        arr.forEach(function (it, i) { (groups[it.group] = groups[it.group] || []).push(i); });
        Object.keys(groups).forEach(function (g) {
            var idx = groups[g], onPage = idx.filter(function (i) { return arr[i].key in pos; });
            var sorted = onPage.map(function (i) { return arr[i]; }).sort(function (a, b) { return pos[a.key] - pos[b.key]; });
            onPage.forEach(function (slot, j) { arr[slot] = sorted[j]; });
        });
        renderList();
    }

    function setHidden(key, hidden) {
        var it = item(key); if (it) it.hidden = hidden;
        var el = card(key); if (el) el.classList.toggle('hidden', hidden);
        renderList();
    }
    function move(key, dir) {
        var arr = state[scope], i = arr.findIndex(function (it) { return it.key === key; }), j = i + dir;
        while (j >= 0 && j < arr.length && arr[j].group !== arr[i].group) j += dir;
        if (i < 0 || j < 0 || j >= arr.length) return;
        var t = arr[i]; arr[i] = arr[j]; arr[j] = t;
        var a = card(arr[j].key), b = card(arr[i].key);
        if (a && b && a.parentNode === b.parentNode) {
            a.style.opacity = '0.4'; a.style.transition = 'opacity .12s';
            setTimeout(function () { var oa = a.style.order; a.style.order = b.style.order; b.style.order = oa; a.style.opacity = '1'; }, 120);
        }
        renderList();
    }

    // ---- drawer list (same look as the Visitor dashboard) ----
    function renderList() {
        list.innerHTML = '';
        var arr = state[scope], lastGroup = null;
        arr.forEach(function (it, idx) {
            if (it.group !== lastGroup) { lastGroup = it.group; var h = document.createElement('p'); h.className = 'pt-2 text-[11px] font-bold uppercase tracking-wide text-slate-400'; h.textContent = it.group; list.appendChild(h); }
            var first = idx === 0 || arr[idx - 1].group !== it.group, last = idx === arr.length - 1 || arr[idx + 1].group !== it.group;
            var off = 'text-slate-300 dark:text-slate-600 cursor-not-allowed', on = 'text-slate-500 hover:bg-slate-200 dark:hover:bg-slate-700 hover:text-primary';
            var row = document.createElement('div');
            row.className = 'flex items-center gap-2 p-2 rounded-lg bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700';
            row.innerHTML = '<div class="flex flex-col gap-0.5 flex-shrink-0">'
                + '<button type="button" data-up ' + (first ? 'disabled' : '') + ' class="flex items-center justify-center size-6 rounded transition-colors ' + (first ? off : on) + '"><span class="material-symbols-outlined text-[16px]">keyboard_arrow_up</span></button>'
                + '<button type="button" data-down ' + (last ? 'disabled' : '') + ' class="flex items-center justify-center size-6 rounded transition-colors ' + (last ? off : on) + '"><span class="material-symbols-outlined text-[16px]">keyboard_arrow_down</span></button></div>'
                + '<span class="text-sm font-medium text-slate-700 dark:text-slate-300 flex-1 truncate">' + esc(it.label) + '</span>'
                + '<button type="button" data-eye title="' + (it.hidden ? 'Show' : 'Hide') + '" class="flex items-center justify-center size-7 rounded-md transition-colors flex-shrink-0 ' + (it.hidden ? 'text-slate-400 hover:bg-slate-200 dark:hover:bg-slate-700' : 'text-primary hover:bg-primary/10') + '"><span class="material-symbols-outlined text-[18px]">' + (it.hidden ? 'visibility_off' : 'visibility') + '</span></button>';
            row.querySelector('[data-up]').onclick = function () { move(it.key, -1); };
            row.querySelector('[data-down]').onclick = function () { move(it.key, 1); };
            row.querySelector('[data-eye]').onclick = function () { setHidden(it.key, !it.hidden); };
            list.appendChild(row);
        });
        var note = document.getElementById('dc-scope-note');
        if (note) note.textContent = scope === 'client' ? 'Applies to everyone in this client, and removes hidden cards from their dashboards.' : 'Only changes your own dashboard.';
        document.querySelectorAll('.dc-scope').forEach(function (b) { var s = b.dataset.scope === scope; b.classList.toggle('bg-primary', s); b.classList.toggle('text-white', s); b.classList.toggle('text-slate-500', !s); });
    }

    // ---- open / collapse / close (same as the Visitor dashboard) ----
    function openDrawer() {
        collapsed = false;
        drawer.style.transform = ''; drawer.classList.add('open');
        tab.style.display = 'flex'; tab.style.right = '320px'; document.getElementById('dc-tab-icon').textContent = 'chevron_right';
        if (launcher()) launcher().style.display = 'none';
        document.body.classList.add('dc-edit-mode');
        if (!sortables.length) { addBars(); prepareParents(); }
        state[scope].forEach(function (it) { var el = card(it.key); if (el) el.classList.toggle('hidden', !!it.hidden); });
        renderList();
    }
    function toggleCollapse() {
        collapsed = !collapsed;
        drawer.style.transform = collapsed ? 'translateX(100%)' : 'translateX(0)';
        tab.style.right = collapsed ? '0px' : '320px';
        document.getElementById('dc-tab-icon').textContent = collapsed ? 'chevron_left' : 'chevron_right';
    }
    document.getElementById('dc-open').addEventListener('click', openDrawer);
    tab.addEventListener('click', toggleCollapse);
    document.querySelectorAll('.dc-scope').forEach(function (b) { b.addEventListener('click', function () { scope = b.dataset.scope; renderList(); }); });

    function post(payload) {
        var headers = { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
        headers[CFG.csrfHeader] = CFG.csrf;
        return fetch(CFG.url, { method: 'POST', headers: headers, body: JSON.stringify(payload) }).then(function (r) { return r.json(); });
    }
    function fail(msg) { var e = document.getElementById('dc-error'); e.textContent = msg || 'Could not save. Please try again.'; e.classList.remove('hidden'); }

    document.getElementById('dc-done').addEventListener('click', function () {
        var arr = state[scope];
        post({ dashboard: CFG.dash, scope: scope, order: arr.map(function (i) { return i.key; }), hidden: arr.filter(function (i) { return i.hidden; }).map(function (i) { return i.key; }) })
            .then(function (d) {
                if (!(d && d.success)) { fail(d && d.message); return; }
                document.getElementById('dc-saved').classList.remove('hidden');
                setTimeout(function () { window.location.reload(); }, 400); // cards are drawn on the server: reload to show newly switched-on ones
            })
            .catch(function () { fail(); });
    });
    document.getElementById('dc-reset').addEventListener('click', function () {
        if (!confirm(scope === 'client' ? 'Reset the order and hidden cards for everyone in this client?' : 'Reset dashboard to default layout?')) return;
        post({ dashboard: CFG.dash, scope: scope, reset: 1 }).then(function (d) { d && d.success ? window.location.reload() : fail(d && d.message); }).catch(function () { fail(); });
    });
})();
</script>
