<?php

namespace App\Controllers;

use App\Libraries\VehiclePayment;

/**
 * KPK login page "Temporary Work Pass" (new-work-permit-request): anyone can apply without an account,
 * then pay online (FPX through the Java payment service). Same form rules as the staff TWP request.
 * The applicant reaches their request again only through the signed link shown after submitting.
 */
class TwpPublic extends Twp
{
    private int $client = 0;

    public function _remap($method, ...$params)
    {
        if (! in_array($method, ['form', 'submit', 'done', 'pay', 'payReturn'], true)) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }
        $this->client = $this->pickClient();

        return $this->{$method}(...$params);
    }

    /** The client applied to: ?client= / posted client, else the only active client. */
    private function pickClient(): int
    {
        $ids = array_map('intval', array_column($this->db()->table('clients')->select('id')->where('status', 'active')->get()->getResultArray(), 'id'));
        $want = (int) ($this->request->getGetPost('client') ?? 0);

        return in_array($want, $ids, true) ? $want : (count($ids) === 1 ? $ids[0] : 0);
    }

    protected function clientId(): int
    {
        return $this->client;
    }

    private function clients(): array
    {
        return $this->db()->table('clients')->select('id, name')->where('status', 'active')->orderBy('name')->get()->getResultArray();
    }

    private function token(array $r): string
    {
        return substr(hash_hmac('sha256', $r['id'] . '|' . $r['app_no'], (string) (env('encryption.key') ?: 'safeg-twp')), 0, 32);
    }

    /** The request behind a signed link, or null. */
    private function signed($id, $t): ?array
    {
        $r = $this->db()->table('twp_requests')->where('id', (int) $id)->get()->getRowArray();

        return $r && hash_equals($this->token($r), (string) $t) ? $r : null;
    }

    private function formView(array $old, array $err)
    {
        return view('twp/form', ['pageTitle' => 'Temporary Work Pass - SafeG', 'public' => true, 'client' => $this->client, 'clients' => $this->clients(),
            'locations' => $this->client ? $this->locations() : [], 'rates' => $this->rates(), 'old' => $old, 'errors' => $err]);
    }

    public function form()
    {
        return $this->formView([], []);
    }

    public function submit()
    {
        $p = $this->request->getPost();
        if (! $this->client) {
            return $this->formView($p, ['Choose the company you are applying to.']);
        }
        [$err, $data, $workers] = $this->readForm($p);
        if ($err) {
            return $this->formView($p, $err);
        }
        $db     = $this->db();
        $amount = $this->amountFor($workers, $this->rates());
        $now    = date('Y-m-d H:i:s');
        $db->transStart();
        $db->table('twp_requests')->insert($data + [
            'company_id' => $this->client, 'app_date' => $now, 'requested_by' => null, 'sub_type' => 'TEMPORARY WORK PERMIT',
            'amount' => $amount, 'payment_status' => $amount > 0 ? 'Pending' : 'None', 'payment_type' => $amount > 0 ? null : 'NONE',
            'status' => 'Pending', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $id    = (int) $db->insertID();
        $appNo = 'WP-' . date('ymd') . '-' . str_pad((string) $id, 5, '0', STR_PAD_LEFT);
        $db->table('twp_requests')->where('id', $id)->update(['app_no' => $appNo]);
        foreach ($workers as $w) {
            $db->table('twp_workers')->insert($w + ['request_id' => $id, 'status' => 'Pending', 'created_at' => $now, 'updated_at' => $now]);
        }
        $db->transComplete();

        return redirect()->to(base_url("twp-request/done/{$id}/" . $this->token(['id' => $id, 'app_no' => $appNo])));
    }

    public function done($id, $t)
    {
        $r = $this->signed($id, $t);
        if (! $r) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        return view('twp/public_done', ['r' => $r, 'token' => $t]);
    }

    /** FPX: handed to the Java payment service (no bank logic in PHP). */
    public function pay($id, $t)
    {
        $r = $this->signed($id, $t);
        if (! $r || $r['payment_status'] !== 'Pending') {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }
        $res = VehiclePayment::start(['app_no' => $r['app_no'], 'amount' => $r['amount'], 'owner_name' => $r['full_name']], base_url("twp-request/return/{$r['id']}/{$t}"));
        if (empty($res['ok']) || empty($res['redirect_url'])) {
            return redirect()->to(base_url("twp-request/done/{$r['id']}/{$t}"))->with('error', $res['message'] ?? 'Online payment could not start.');
        }
        $this->db()->table('twp_requests')->where('id', $r['id'])->update(['payment_ref' => $res['ref'] ?? null, 'payment_type' => 'FPX', 'updated_at' => date('Y-m-d H:i:s')]);

        return redirect()->to($res['redirect_url']);
    }

    public function payReturn($id, $t)
    {
        $r = $this->signed($id, $t);
        if (! $r || empty($r['payment_ref'])) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }
        $res  = VehiclePayment::status($r['payment_ref']);
        $back = redirect()->to(base_url("twp-request/done/{$r['id']}/{$t}"));
        if (! empty($res['ok']) && ! empty($res['paid'])) {
            $this->db()->table('twp_requests')->where('id', $r['id'])->update(['payment_status' => 'Paid', 'receipt_no' => $res['receipt_no'] ?? $r['receipt_no'],
                'payment_type' => $res['payment_type'] ?? 'FPX', 'updated_at' => date('Y-m-d H:i:s')]);

            return $back->with('success', 'Payment received.');
        }

        return $back->with('error', $res['message'] ?? 'Payment not completed.');
    }
}
