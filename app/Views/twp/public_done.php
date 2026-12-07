<?= view('twp/_public_top', ['pageTitle' => 'Temporary Work Pass ' . $r['app_no'] . ' - SafeG']) ?>
<?php $flash = ['error' => 'bg-red-50 text-red-700 border-red-200', 'success' => 'bg-green-50 text-green-700 border-green-200']; ?>
<div class="max-w-xl bg-white rounded-xl border border-slate-200 p-6 space-y-4">
    <?php foreach ($flash as $k => $cls): if ($m = session()->getFlashdata($k)): ?>
        <div class="px-4 py-3 rounded border text-sm <?= $cls ?>"><?= esc($m) ?></div>
    <?php endif; endforeach; ?>
    <h2 class="text-xl font-bold">Temporary Work Pass Request Submitted</h2>
    <p class="text-sm text-slate-500">Keep this page's link to check your payment later.</p>
    <dl class="grid grid-cols-2 gap-y-2 text-sm">
        <dt class="text-slate-500">Application No</dt><dd class="font-semibold"><?= esc($r['app_no']) ?></dd>
        <dt class="text-slate-500">Applicant</dt><dd><?= esc($r['full_name']) ?></dd>
        <dt class="text-slate-500">Company</dt><dd><?= esc($r['company_name']) ?></dd>
        <dt class="text-slate-500">Status</dt><dd><?= esc($r['status']) ?></dd>
        <dt class="text-slate-500">Amount</dt><dd>RM <?= number_format((float) $r['amount'], 2) ?></dd>
        <dt class="text-slate-500">Payment</dt><dd><?= esc($r['payment_status']) ?><?= $r['receipt_no'] ? ' (' . esc($r['receipt_no']) . ')' : '' ?></dd>
    </dl>
    <div class="flex gap-2 pt-2">
        <?php if ($r['payment_status'] === 'Pending'): ?>
            <a href="<?= base_url("twp-request/pay/{$r['id']}/{$token}") ?>" class="px-5 py-2 rounded bg-primary text-white text-sm font-semibold">Pay Online (FPX)</a>
        <?php endif; ?>
        <a href="<?= base_url('login') ?>" class="px-5 py-2 rounded border border-slate-300 text-sm font-semibold">Back To Login</a>
    </div>
</div>
</div></body></html>
