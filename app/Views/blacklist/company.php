<?= view('staffs/_layout_top', ['pageTitle' => $pageTitle, 'activeTab' => '']) ?>
<?php
$input = 'w-full border border-gray-300 dark:border-gray-600 dark:bg-gray-800 rounded-lg px-3 py-2 text-sm focus:ring-primary focus:border-primary';
$label = 'block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1';
?>
<div class="-m-2 space-y-4" x-data="companyBlacklist()">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
            <h1 class="text-xl font-bold uppercase tracking-wide">Company Blacklist</h1>
            <p class="text-sm text-gray-500">A blacklisted company cannot register a vendor account, request vendor passes or apply for a Temporary Work Pass.</p>
        </div>
        <?php if ($canWrite): ?>
            <button type="button" @click="openEntry()" class="px-4 py-2 rounded bg-red-600 text-white text-sm font-semibold flex items-center gap-1"><span class="material-symbols-outlined text-[18px]">block</span> Blacklist Company</button>
        <?php endif; ?>
    </div>

    <?php foreach (['error' => 'bg-red-50 text-red-700 border-red-200', 'success' => 'bg-green-50 text-green-700 border-green-200'] as $k => $cls): if ($m = session()->getFlashdata($k)): ?>
        <div class="px-4 py-3 rounded border text-sm <?= $cls ?>"><?= esc($m) ?></div>
    <?php endif; endforeach; ?>

    <div class="bg-white dark:bg-gray-900 rounded-lg shadow">
        <form method="get" class="p-3 border-b border-gray-200 dark:border-gray-700 flex gap-2">
            <input name="search" value="<?= esc($q) ?>" placeholder="Search company name or registration no" class="<?= $input ?> max-w-sm">
            <button class="px-4 py-2 rounded bg-primary text-white text-sm font-semibold">Search</button>
        </form>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 dark:bg-gray-800 text-xs uppercase text-gray-500">
                <tr><th class="px-4 py-3 text-left">No</th><th class="px-4 py-3 text-left">Blacklist Date</th><th class="px-4 py-3 text-left">Company</th><th class="px-4 py-3 text-left">Registration No</th><th class="px-4 py-3 text-left">Country</th><th class="px-4 py-3 text-left">Business Type</th><th class="px-4 py-3 text-left">Reason</th><?php if ($canWrite): ?><th class="px-4 py-3"></th><?php endif; ?></tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                <?php if (! $rows): ?>
                    <tr><td colspan="8" class="px-4 py-8 text-center text-gray-400">No blacklisted company.</td></tr>
                <?php endif; ?>
                <?php foreach ($rows as $i => $r): ?>
                    <tr>
                        <td class="px-4 py-3"><?= ($page - 1) * 10 + $i + 1 ?></td>
                        <td class="px-4 py-3"><?= $r['blacklist_date'] ? esc(date('d/m/Y', strtotime($r['blacklist_date']))) : '-' ?></td>
                        <td class="px-4 py-3 font-semibold"><?= esc($r['name']) ?></td>
                        <td class="px-4 py-3 font-mono"><?= esc($r['company_reg_no']) ?></td>
                        <td class="px-4 py-3"><?= esc($r['company_country'] ?: '-') ?></td>
                        <td class="px-4 py-3"><?= esc($r['business_type'] ?: '-') ?></td>
                        <td class="px-4 py-3"><?= esc($r['reason']) ?></td>
                        <?php if ($canWrite): ?>
                            <td class="px-4 py-3 text-right"><button type="button" @click="release = <?= esc(json_encode(['id' => (int) $r['id'], 'name' => $r['name']]), 'attr') ?>" class="px-3 py-1 rounded border border-green-600 text-green-700 text-xs font-semibold">Release</button></td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($pages > 1): ?>
            <div class="p-3 flex items-center justify-between text-sm text-gray-500">
                <span><?= (int) $total ?> record(s)</span>
                <div class="flex gap-1">
                    <?php for ($p = 1; $p <= $pages; $p++): ?>
                        <a href="?search=<?= urlencode($q) ?>&page=<?= $p ?>" class="px-3 py-1 rounded <?= $p === $page ? 'bg-primary text-white' : 'border border-gray-300' ?>"><?= $p ?></a>
                    <?php endfor; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($canWrite): ?>
    <!-- Entry (KPK company-entry: search the company, then the blacklist details) -->
    <div x-show="entry" x-cloak class="fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-4" @keydown.escape.window="entry = false">
        <form method="post" action="<?= base_url('blacklist/company/store') ?>" data-limit-table="blacklist" class="bg-white dark:bg-gray-900 rounded-lg shadow-xl w-full max-w-2xl max-h-[90vh] overflow-y-auto p-5 space-y-3" @click.outside="entry = false">
            <?= csrf_field() ?>
            <div class="flex items-center justify-between"><h2 class="text-lg font-bold">Blacklist Company</h2><button type="button" @click="entry = false" class="material-symbols-outlined text-gray-400">close</button></div>
            <div>
                <label class="<?= $label ?>">Search Company (Registration No / Name / Ledger Code)</label>
                <input x-model="term" @input.debounce.400ms="find()" class="<?= $input ?>" placeholder="Type at least 2 characters">
                <div class="mt-1 border border-gray-200 rounded divide-y max-h-40 overflow-y-auto" x-show="hits.length">
                    <template x-for="h in hits" :key="h.registration_no + h.name">
                        <button type="button" @click="pick(h)" :disabled="h.blacklisted" class="w-full text-left px-3 py-2 text-sm hover:bg-gray-50 disabled:opacity-50">
                            <span class="font-semibold" x-text="h.name"></span> <span class="font-mono text-gray-500" x-text="h.registration_no"></span>
                            <span x-show="h.blacklisted" class="ml-1 text-xs text-red-600">(already blacklisted)</span>
                        </button>
                    </template>
                </div>
                <p class="text-xs text-gray-400 mt-1">Not registered here? Fill in the details below.</p>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div><label class="<?= $label ?>">Company Registration No <span class="text-red-500">*</span></label><input name="company_reg_no" x-model="regNo" required class="<?= $input ?> uppercase"></div>
                <div><label class="<?= $label ?>">Company Name <span class="text-red-500">*</span></label><input name="name" x-model="name" required class="<?= $input ?>"></div>
                <div><label class="<?= $label ?>">Country</label>
                    <select name="company_country" class="<?= $input ?>"><option value="">- Select -</option><?php foreach ($countries as $c): ?><option <?= strcasecmp($c, 'Malaysia') === 0 ? 'selected' : '' ?>><?= esc($c) ?></option><?php endforeach; ?></select></div>
                <div><label class="<?= $label ?>">Blacklist Date <span class="text-red-500">*</span></label><input type="date" name="blacklist_date" value="<?= date('Y-m-d') ?>" required class="<?= $input ?>"></div>
                <?php if ($businessTypes): ?>
                <div class="sm:col-span-2"><label class="<?= $label ?>">Business Type</label>
                    <select name="business_type[]" multiple size="4" class="<?= $input ?>"><?php foreach ($businessTypes as $b): ?><option><?= esc($b) ?></option><?php endforeach; ?></select></div>
                <?php endif; ?>
                <div class="sm:col-span-2"><label class="<?= $label ?>">Reason <span class="text-red-500">*</span></label>
                    <?php if ($reasons): ?>
                        <select name="reason" required class="<?= $input ?>"><option value="">- Select -</option><?php foreach ($reasons as $r): ?><option><?= esc($r) ?></option><?php endforeach; ?></select>
                    <?php else: ?>
                        <textarea name="reason" required rows="2" class="<?= $input ?>"></textarea>
                    <?php endif; ?>
                </div>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" @click="entry = false" class="px-4 py-2 rounded border border-gray-300 text-sm font-semibold">Cancel</button>
                <button class="px-4 py-2 rounded bg-red-600 text-white text-sm font-semibold">Blacklist</button>
            </div>
        </form>
    </div>

    <!-- Release -->
    <div x-show="release" x-cloak class="fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-4">
        <form method="post" :action="release ? '<?= base_url('blacklist/company/release') ?>/' + release.id : '#'" class="bg-white dark:bg-gray-900 rounded-lg shadow-xl w-full max-w-md p-5 space-y-3" @click.outside="release = null">
            <?= csrf_field() ?>
            <h2 class="text-lg font-bold">Release <span x-text="release && release.name"></span>?</h2>
            <?php if ($releaseReasons): ?>
                <div><label class="<?= $label ?>">Release Reason <span class="text-red-500">*</span></label>
                    <select name="release_reason" required class="<?= $input ?>"><option value="">- Select -</option><?php foreach ($releaseReasons as $r): ?><option><?= esc($r) ?></option><?php endforeach; ?></select></div>
            <?php endif; ?>
            <div class="flex justify-end gap-2">
                <button type="button" @click="release = null" class="px-4 py-2 rounded border border-gray-300 text-sm font-semibold">Cancel</button>
                <button class="px-4 py-2 rounded bg-green-600 text-white text-sm font-semibold">Release</button>
            </div>
        </form>
    </div>
    <?php endif; ?>
</div>
<style>[x-cloak]{display:none!important}</style>
<script>
function companyBlacklist() {
    return {
        entry: false, release: null, term: '', hits: [], regNo: '', name: '',
        openEntry() { this.entry = true; this.term = ''; this.hits = []; this.regNo = ''; this.name = ''; },
        async find() {
            if (this.term.trim().length < 2) { this.hits = []; return; }
            const r = await fetch('<?= base_url('blacklist/company/search') ?>?q=' + encodeURIComponent(this.term.trim()));
            this.hits = (await r.json()).data || [];
        },
        pick(h) { this.regNo = h.registration_no || ''; this.name = h.name || ''; this.hits = []; },
    };
}
</script>
<?= view('staffs/_layout_bottom') ?>
