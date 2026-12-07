<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;

/**
 * Vendor pass gate, as KPK AdminServiceImpl::saveGateTransaction:
 *  - the card's vendor pass must be Active (card_status) and not past its expiry, in BOTH directions;
 *  - in or out comes from the lane (KPK lane.gateIn): an in-only lane = in, an out-only lane = out.
 *    A lane that is both (or no lane) falls back to: open visit -> out, else in;
 *  - a refused tap is still recorded (KPK status "Rejected") in vendor_card_logs as 'denied'.
 * A renewal keeps card_status Active, so the old card keeps working until the new one is issued (VendorRenewal).
 */
class VendorGate
{
    /** 'in', 'out' or null (lane is both ways / unknown). */
    public static function laneDirection(BaseConnection $db, ?int $laneId): ?string
    {
        if (! $laneId) {
            return null;
        }
        $l = $db->table('lanes')->select('in_bound, out_bound')->where('id', $laneId)->get()->getRowArray();
        if (! $l) {
            return null;
        }
        $in  = strtolower((string) $l['in_bound']) === 'yes';
        $out = strtolower((string) $l['out_bound']) === 'yes';

        return $in && ! $out ? 'in' : ($out && ! $in ? 'out' : null);
    }

    /** Null when the card is not a vendor pass card (the caller carries on). */
    public static function scan(BaseConnection $db, array $card, ?int $laneId = null): ?array
    {
        $cardId = (int) $card['id'];
        $epc    = (string) $card['card_id'];
        $now    = date('Y-m-d H:i:s');
        $db->transStart();
        $open   = $db->query('SELECT vv.*, v.full_name FROM vendor_visits vv JOIN vendors v ON v.id = vv.vendor_id WHERE vv.vendor_card_id = ? AND vv.check_out_time IS NULL ORDER BY vv.id DESC LIMIT 1 FOR UPDATE', [$cardId])->getRowArray();
        $vendor = $db->query('SELECT * FROM vendors WHERE card_id = ? ORDER BY (card_status = \'Active\') DESC, id DESC LIMIT 1', [$cardId])->getRowArray();
        if (! $open && ! $vendor) {
            $db->transComplete();

            return null;
        }
        $vendor = $vendor ?: $db->table('vendors')->where('id', (int) $open['vendor_id'])->get()->getRowArray();
        $name   = (string) ($vendor['full_name'] ?? $open['full_name'] ?? '');
        $dir    = self::laneDirection($db, $laneId) ?? ($open ? 'out' : 'in');

        // KPK: card status Active + expiry not passed, checked on every tap (in and out)
        $reason = null;
        if (($vendor['card_status'] ?? '') !== 'Active') {
            $reason = 'vendor pass card is ' . (($vendor['card_status'] ?? '') ?: 'not active') . '.';
        } elseif (! empty($vendor['pass_expiry']) && $vendor['pass_expiry'] < date('Y-m-d')) {
            $reason = 'vendor pass expired on ' . date('d/m/Y', strtotime($vendor['pass_expiry'])) . '.';
        }
        if ($reason) {
            self::log($db, $cardId, (int) $vendor['id'], 'denied', $laneId, $now);
            $db->transComplete();

            return ['success' => false, 'access_granted' => false, 'action' => 'denied', 'message' => 'Access denied: ' . $reason,
                'vendor_name' => $name, 'card_epc' => $epc, 'holder_type' => 'vendor', 'alert' => "Refused vendor pass ({$name}): {$reason}"];
        }

        if ($dir === 'out') {
            if ($open) {
                $db->table('vendor_visits')->where('id', (int) $open['id'])->update(['check_out_time' => $now, 'version' => ((int) ($open['version'] ?? 1)) + 1, 'updated_at' => $now]);
            }
            $db->table('visitor_cards')->where('id', $cardId)->update(['status' => 'active']);
            self::log($db, $cardId, (int) $vendor['id'], 'checkout', $laneId, $now);
            $db->transComplete();

            return ['success' => true, 'access_granted' => true, 'action' => 'checkout', 'message' => 'Checked out: ' . $name, 'vendor_name' => $name, 'card_epc' => $epc, 'holder_type' => 'vendor'];
        }

        // in: an earlier visit left open (no out tap) is closed first, like KPK starting a new gate-in record
        if ($open) {
            $db->table('vendor_visits')->where('id', (int) $open['id'])->update(['check_out_time' => $now, 'updated_at' => $now]);
        }
        $db->table('vendor_visits')->insert(['vendor_id' => (int) $vendor['id'], 'vendor_card_id' => $cardId, 'check_in_time' => $now, 'created_at' => $now]);
        $db->table('visitor_cards')->where('id', $cardId)->update(['status' => 'in_use']);
        self::log($db, $cardId, (int) $vendor['id'], 'checkin', $laneId, $now);
        $db->transComplete();

        return ['success' => true, 'access_granted' => true, 'action' => 'checkin', 'message' => 'Checked in: ' . $name, 'vendor_name' => $name, 'card_epc' => $epc, 'holder_type' => 'vendor'];
    }

    private static function log(BaseConnection $db, int $cardId, int $vendorId, string $action, ?int $laneId, string $at): void
    {
        $db->table('vendor_card_logs')->insert(['vendor_card_id' => $cardId, 'vendor_id' => $vendorId, 'action' => $action, 'lane_id' => $laneId, 'scanned_at' => $at, 'created_at' => $at]);
    }
}
