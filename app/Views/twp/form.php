<?php $public = $public ?? false; // KPK login page "Temporary Work Pass": the no-login form ?>
<?= $public ? view('twp/_public_top', ['pageTitle' => $pageTitle]) : view('staffs/_layout_top', ['pageTitle' => $pageTitle, 'activeTab' => '']) ?>

<?php
// Same layout as KPK new-work-permit-request: Application Info, Applicant Info, Worker Info, Payment Info.
$o     = static fn($k, $d = '') => esc((string) ($old[$k] ?? $d));
$input = 'w-full border border-gray-300 dark:border-gray-600 dark:bg-gray-800 rounded-lg px-3 py-2 text-sm focus:ring-primary focus:border-primary';
$ro    = 'w-full border border-gray-200 dark:border-gray-700 bg-slate-100 dark:bg-gray-800 rounded-lg px-3 py-2 text-sm text-slate-600 uppercase';
$label = 'block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1';
$req   = '(<span class="text-red-500">*</span>)';
$head  = 'font-bold uppercase text-slate-800 dark:text-white pb-2 mb-4 border-b-2 border-slate-700 dark:border-slate-400';
$workers = array_values($old['workers'] ?? [['resident' => 'LOCAL']]);
$chosen  = (array) ($old['locations'] ?? []);
$editing = $editing ?? null; // the request being edited (Pending only), or null for a new one
$back    = base_url($public ? 'login' : ($editing ? 'twp/requests/' . $editing['id'] : 'twp/requests'));
?>
<form method="post" action="<?= base_url($public ? 'twp-request' : ($editing ? 'twp/requests/' . $editing['id'] . '/update' : 'twp/requests/save')) ?>" data-limit-table="twp_requests,twp_workers"
      class="-m-2 bg-white dark:bg-gray-900 rounded-lg shadow p-6 lg:p-10 space-y-8"
      x-data="{ resident: '<?= $o('resident', 'LOCAL') ?>', workers: <?= esc(json_encode($workers), 'attr') ?>, rate: <?= (float) $rates['worker'] ?>, vrate: <?= (float) $rates['vehicle'] ?>,
                locs: <?= esc(json_encode(array_values($chosen)), 'attr') ?>, all: <?= esc(json_encode(array_values($locations)), 'attr') ?>,
                get vehicles() { return this.workers.filter(w => (w.vehicle_no || '').trim()).length },
                get total() { return this.workers.length * this.rate + this.vehicles * this.vrate } }">
    <?= csrf_field() ?>
    <input type="hidden" name="type_of_work" value="TEMPORARY WORK PERMIT">
    <input type="hidden" name="company_reg_id" value="<?= $o('company_reg_id') ?>">
    <input type="hidden" name="email" value="<?= $o('email') ?>">

    <h1 class="text-xl font-bold uppercase text-slate-800 dark:text-white"><?= $editing ? 'Edit Work Pass Request ' . esc($editing['app_no']) : 'Work Pass Request' ?></h1>

    <?php if ($errors): ?>
        <div class="px-4 py-3 rounded border bg-red-50 text-red-700 border-red-200 text-sm"><ul class="list-disc ml-5"><?php foreach ($errors as $e): ?><li><?= esc($e) ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>

    <!-- Application Info -->
    <section>
        <h2 class="<?= $head ?>">Application Info</h2>
<?php if ($public && count($clients) > 1): ?>
        <div class="mb-4 max-w-sm"><label class="<?= $label ?>">Applying To <?= $req ?></label>
            <select name="client" required class="<?= $input ?>" onchange="location.href='<?= base_url('twp-request') ?>?client=' + this.value">
                <option value="">- Select -</option>
                <?php foreach ($clients as $cl): ?><option value="<?= (int) $cl['id'] ?>" <?= (int) $cl['id'] === $client ? 'selected' : '' ?>><?= esc($cl['name']) ?></option><?php endforeach; ?>
            </select></div>
<?php elseif ($public): ?><input type="hidden" name="client" value="<?= (int) $client ?>">
<?php endif; ?>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-x-6 gap-y-4">
            <div><label class="<?= $label ?>">Date Of Application</label><input value="<?= esc(date('d/m/Y', strtotime($editing['app_date'] ?? 'now'))) ?>" readonly class="<?= $ro ?>"></div>
            <div><label class="<?= $label ?>">Resident</label>
                <select name="resident" x-model="resident" class="<?= $input ?>"><option>LOCAL</option><option>FOREIGNER</option></select></div>
            <div><label class="<?= $label ?>">Type Of Work</label><input value="TEMPORARY WORK PERMIT" readonly class="<?= $ro ?>"></div>
            <div><label class="<?= $label ?>">Company <?= $req ?></label><input name="company_name" value="<?= $o('company_name') ?>" required class="<?= $input ?>"></div>
            <div><label class="<?= $label ?>">Date and Time In:</label><input type="datetime-local" name="date_from" value="<?= $o('date_from') ?>" required class="<?= $input ?>"></div>
            <div><label class="<?= $label ?>">Date and Time Out:</label><input type="datetime-local" name="date_to" value="<?= $o('date_to') ?>" required class="<?= $input ?>"><p class="mt-1 text-xs text-slate-500">Must be in the same month as Date In.</p></div>
        </div>
        <script>(() => { const a = document.querySelector('[name=date_from]'), b = document.querySelector('[name=date_to]'); if (!a || !b) return; const lim = () => { if (!a.value) { b.min = b.max = ''; return; } const d = new Date(a.value), end = new Date(d.getFullYear(), d.getMonth() + 1, 0); b.min = a.value; b.max = end.getFullYear() + '-' + String(end.getMonth() + 1).padStart(2, '0') + '-' + String(end.getDate()).padStart(2, '0') + 'T23:59'; }; a.addEventListener('change', lim); lim(); })();</script>

        <div class="mt-5">
            <div class="flex items-center gap-4 mb-2">
                <span class="text-sm font-medium text-gray-700 dark:text-gray-300">Location Of Work <?= $req ?></span>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" class="rounded" :checked="all.length && locs.length === all.length" @change="locs = $event.target.checked ? [...all] : []"> Select All</label>
            </div>
            <?php if (! $locations): ?><span class="text-xs text-gray-500">No locations set up yet.</span><?php endif; ?>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2 pl-3">
                <?php foreach ($locations as $l): ?><label class="flex items-center gap-2 text-sm uppercase"><input type="checkbox" class="rounded" name="locations[]" value="<?= esc($l) ?>" x-model="locs"> <?= esc($l) ?></label><?php endforeach; ?>
            </div>
        </div>
    </section>

    <!-- Applicant Info -->
    <section>
        <h2 class="<?= $head ?>">Applicant Info</h2>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-x-6 gap-y-4">
            <div><label class="<?= $label ?>">Applicant Name <?= $req ?></label><input name="full_name" value="<?= $o('full_name') ?>" required class="<?= $input ?>"></div>
            <div x-show="resident === 'LOCAL'"><label class="<?= $label ?>">IC Number <?= $req ?></label><input name="ic_no" value="<?= $o('ic_no') ?>" class="<?= $input ?>"></div>
            <div x-show="resident === 'FOREIGNER'" x-cloak><label class="<?= $label ?>">Passport Number <?= $req ?></label><input name="passport_no" value="<?= $o('passport_no') ?>" class="<?= $input ?>"></div>
            <div><label class="<?= $label ?>">Contact Number <?= $req ?></label><input name="contact_no" value="<?= $o('contact_no') ?>" required class="<?= $input ?>"></div>
        </div>
    </section>

    <!-- Worker Info -->
    <section>
        <div class="flex items-end justify-between <?= $head ?>">
            <h2>Worker Info</h2>
            <div class="flex gap-1 -mb-1">
                <button type="button" title="Add worker" @click="workers.push({ resident: 'LOCAL' })" class="text-slate-700 dark:text-slate-200 hover:text-primary"><span class="material-symbols-outlined text-[28px]">add_circle</span></button>
                <button type="button" title="Remove last worker" @click="workers.length > 1 && workers.pop()" class="text-slate-700 dark:text-slate-200 hover:text-red-600"><span class="material-symbols-outlined text-[28px]">do_not_disturb_on</span></button>
            </div>
        </div>
        <div class="space-y-4">
            <template x-for="(w, i) in workers" :key="i">
                <div class="grid grid-cols-1 lg:grid-cols-[3rem_1.5fr_1fr_1fr_1fr_1fr] gap-x-6 gap-y-3 items-end">
                    <div class="text-primary font-semibold lg:pb-2 lg:text-center" x-text="i + 1"></div>
                    <div><label class="<?= $label ?>">Name <?= $req ?></label><input :name="`workers[${i}][name]`" x-model="w.name" required class="<?= $input ?>"></div>
                    <div><label class="<?= $label ?>">Resident <?= $req ?></label><select :name="`workers[${i}][resident]`" x-model="w.resident" class="<?= $input ?>"><option>LOCAL</option><option>FOREIGNER</option></select></div>
                    <div><label class="<?= $label ?>"><span x-text="w.resident === 'FOREIGNER' ? 'Passport Number' : 'IC Number'"></span> <?= $req ?></label><input :name="`workers[${i}][id_no]`" x-model="w.id_no" required class="<?= $input ?>"></div>
                    <div><label class="<?= $label ?>">Contact Number <?= $req ?></label><input :name="`workers[${i}][contact_no]`" x-model="w.contact_no" required class="<?= $input ?>"></div>
                    <div><label class="<?= $label ?>">Vehicle Number</label><input :name="`workers[${i}][vehicle_no]`" x-model="w.vehicle_no" class="<?= $input ?> uppercase"></div>
                </div>
            </template>
        </div>
    </section>

    <!-- Payment Info -->
    <section>
        <h2 class="<?= $head ?>">Payment Info</h2>
        <table class="w-full text-sm">
            <thead><tr class="border-b border-slate-200 dark:border-slate-700"><th class="py-1 text-left font-semibold">Type</th><th class="py-1 text-center font-semibold">Count</th><th class="py-1 text-right font-semibold">Amount</th><th class="py-1 text-right font-semibold pr-8">Total</th></tr></thead>
            <tbody>
                <tr class="border-b border-slate-200 dark:border-slate-700"><td class="py-1">STAFF</td><td class="py-1 text-center" x-text="workers.length"></td><td class="py-1 text-right"><?= number_format($rates['worker'], 2) ?></td><td class="py-1 text-right pr-8" x-text="(workers.length * rate).toFixed(2)"></td></tr>
                <tr x-show="vehicles" class="border-b border-slate-200 dark:border-slate-700"><td class="py-1">VEHICLE</td><td class="py-1 text-center" x-text="vehicles"></td><td class="py-1 text-right"><?= number_format($rates['vehicle'], 2) ?></td><td class="py-1 text-right pr-8" x-text="(vehicles * vrate).toFixed(2)"></td></tr>
                <tr><td></td><td></td><td class="py-1 text-right font-bold">Total Amount</td><td class="py-1 text-right font-bold pr-8" x-text="total.toFixed(2)"></td></tr>
            </tbody>
        </table>
        <p class="mt-2 text-xs text-gray-500"><?= $editing ? 'The total is worked out again when you save.' : 'Pay at the counter (receipt) or online by FPX after submitting.' ?></p>
    </section>

    <?php if ($public): ?>
    <div class="flex justify-between pt-4">
        <a href="<?= $back ?>" class="px-4 py-2 rounded border border-primary text-primary text-sm font-semibold">Back</a>
        <button class="px-5 py-2 rounded bg-primary text-white text-sm font-semibold">Submit</button>
    </div>
    <?php else: ?>
    <div class="flex justify-end gap-2 pt-4">
        <a href="<?= $back ?>" class="px-5 py-2 rounded bg-amber-400 hover:bg-amber-500 text-white text-sm font-semibold">Cancel</a>
        <button class="px-5 py-2 rounded bg-primary text-white text-sm font-semibold"><?= $editing ? 'Save Changes' : 'Submit' ?></button>
    </div>
    <?php endif; ?>
</form>

<?= $public ? '</div></body></html>' : view('staffs/_layout_bottom') ?>
