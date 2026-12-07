<?php

namespace App\Controllers;

use App\Libraries\CompanyBlacklist;
use App\Models\BlacklistRequestModel;

/**
 * KPK Blacklist > Company (company-entry / company-closed-list): blacklist a whole company by its
 * registration no. A blacklisted company cannot register a vendor account, request vendor passes or apply for a TWP.
 */
class BlacklistCompany extends BaseController
{
    private function db()
    {
        return \Config\Database::connect();
    }

    private function back(string $type, string $msg)
    {
        return redirect()->to(base_url('blacklist/company'))->with($type, $msg);
    }

    public function index()
    {
        $db   = $this->db();
        $q    = trim((string) $this->request->getGet('search'));
        $page = max(1, (int) $this->request->getGet('page'));
        $per  = 10;
        $b    = $db->table('blacklist')->where('submission_for', 'COMPANY')->whereIn('status', CompanyBlacklist::LIVE);
        if ($q !== '') {
            $b->groupStart()->like('name', $q)->orLike('company_reg_no', $q)->groupEnd();
        }
        $total = $b->countAllResults(false);
        $rows  = $b->orderBy('blacklist_date', 'DESC')->orderBy('id', 'DESC')->limit($per, ($page - 1) * $per)->get()->getResultArray();
        $active = static fn(string $t, string $col = 'name') => $db->tableExists($t) ? array_column($db->table($t)->select($col)->where('status', 'Active')->orderBy($col)->get()->getResultArray(), $col) : [];

        return view('blacklist/company', [
            'pageTitle'      => 'Company Blacklist - SafeG',
            'rows'           => $rows, 'q' => $q, 'page' => $page, 'pages' => max(1, (int) ceil($total / $per)), 'total' => $total,
            'canWrite'       => in_array((string) session()->get('role'), ['superadmin', 'clientsuperadmin'], true),
            'reasons'        => array_column($db->table('blacklistreason')->select('reason')->where('status', 'Active')->get()->getResultArray(), 'reason'),
            'countries'      => $active('countries'),
            'businessTypes'  => $active('businesstype', 'business_type'),
            'releaseReasons' => \App\Libraries\ConfigLookups::releaseReasons(\App\Libraries\ConfigLookups::currentClient(), 'BLACKLIST'),
        ]);
    }

    /** AJAX (KPK findCPByCode / searchRecords): registered companies matching a registration no or name. */
    public function search()
    {
        $q = trim((string) $this->request->getGet('q'));
        if (mb_strlen($q) < 2) {
            return $this->response->setJSON(['data' => []]);
        }
        $rows = $this->db()->table('companies')->select('name, registration_no, ledger_acc_no')
            ->groupStart()->like('registration_no', $q)->orLike('name', $q)->orLike('ledger_acc_no', $q)->groupEnd()
            ->orderBy('name')->limit(15)->get()->getResultArray();
        foreach ($rows as &$r) {
            $r['blacklisted'] = CompanyBlacklist::hit($this->db(), $r['registration_no'], $r['name']);
        }

        return $this->response->setJSON(['data' => $rows]);
    }

    public function store()
    {
        $p     = $this->request->getPost();
        $regNo = strtoupper(trim((string) ($p['company_reg_no'] ?? '')));
        $name  = trim((string) ($p['name'] ?? ''));
        $date  = trim((string) ($p['blacklist_date'] ?? ''));
        $why   = trim((string) ($p['reason'] ?? ''));
        if ($regNo === '' || $name === '' || $date === '' || $why === '') {
            return $this->back('error', 'Company Registration No, Company Name, Blacklist Date and Reason are required.');
        }
        if (CompanyBlacklist::hit($this->db(), $regNo)) {
            return $this->back('error', 'This company is already blacklisted.');
        }
        $now = date('Y-m-d H:i:s');
        $this->db()->table('blacklist')->insert([
            'sync_uid' => vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex(random_bytes(16)), 4)), 'created_at' => $now, 'updated_at' => $now,
            'submission_for' => 'COMPANY', 'name' => mb_substr($name, 0, 255), 'company_reg_no' => mb_substr($regNo, 0, 100),
            'company_country' => trim((string) ($p['company_country'] ?? '')) ?: null,
            'business_type'   => implode(', ', array_filter(array_map('trim', (array) ($p['business_type'] ?? [])))) ?: null,
            'ic_passport_no'  => '', 'type' => 'Company', 'blacklist_date' => $date, 'created_date' => date('Y-m-d'),
            'reason' => mb_substr($why, 0, 500), 'status' => 'closed',
        ]);

        return $this->back('success', $name . ' has been blacklisted.');
    }

    public function release($id)
    {
        $m   = new BlacklistRequestModel();
        $row = $m->where('submission_for', 'COMPANY')->find((int) $id);
        if (! $row) {
            return $this->back('error', 'Record not found.');
        }
        $reasons = \App\Libraries\ConfigLookups::releaseReasons(\App\Libraries\ConfigLookups::currentClient(), 'BLACKLIST');
        $reason  = trim((string) $this->request->getPost('release_reason'));
        if ($reasons && ! in_array($reason, $reasons, true)) {
            return $this->back('error', 'Choose a Release Reason.');
        }
        $m->release((int) $id, $reason !== '' ? $reason : null);

        return $this->back('success', $row['name'] . ' has been released from the blacklist.');
    }
}
