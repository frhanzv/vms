<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;

/** KPK Blacklist > Company: is this company blacklisted? (closed list = blacklisted, until released) */
class CompanyBlacklist
{
    public const LIVE = ['closed', 'active']; // pending = not approved yet; released = lifted

    public static function ready(BaseConnection $db): bool
    {
        return $db->tableExists('blacklist') && $db->fieldExists('submission_for', 'blacklist');
    }

    /** True when the registration no (or, without one, the exact name) is on the company blacklist. */
    public static function hit(BaseConnection $db, ?string $regNo, ?string $name = null): bool
    {
        $regNo = strtoupper(trim((string) $regNo));
        $name  = strtoupper(trim((string) $name));
        if (($regNo === '' && $name === '') || ! self::ready($db)) {
            return false;
        }
        $b = $db->table('blacklist')->where('submission_for', 'COMPANY')->whereIn('status', self::LIVE)->groupStart();
        $regNo !== '' ? $b->where('UPPER(company_reg_no)', $regNo) : $b->where('UPPER(name)', $name);

        return $b->groupEnd()->countAllResults() > 0;
    }

    public static function message(): string
    {
        return 'This company is blacklisted. Please contact the administrator.';
    }
}
