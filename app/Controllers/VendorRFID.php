<?php

namespace App\Controllers;

use App\Models\VisitorCardModel;
use CodeIgniter\RESTful\ResourceController;

/**
 * Vendor gate scanning. Reuses the shared physical card pool (VisitorCardModel /
 * visitor_cards) since a card reader doesn't care which module the card is
 * assigned to — only the *record it's currently bound to* differs (a vendor
 * here, instead of an invitation).
 *
 * Gate rules follow KPK (see App\Libraries\VendorGate): direction from the lane, falling back to
 * first scan = check-in, second scan = check-out on a two-way lane.
 */
class VendorRFID extends ResourceController
{
    protected $format = 'json';
    protected $visitorCardModel;

    public function __construct()
    {
        $this->visitorCardModel = new VisitorCardModel();
    }

    /**
     * GET /api/vendor-rfid/scan?card_epc=...
     */
    public function scan()
    {
        $cardEpc = $this->request->getGet('card_epc');

        if (empty($cardEpc)) {
            return $this->failValidationError('Card EPC is required');
        }

        $card = $this->visitorCardModel->where('card_id', $cardEpc)->first();

        if (!$card) {
            log_message('warning', 'Unknown card scanned (vendor gate): ' . $cardEpc);
            return $this->respond(['success' => false, 'message' => 'Card not registered in system', 'card_epc' => $cardEpc]);
        }

        if (!in_array($card['status'], ['active', 'in_use'], true)) {
            return $this->respond(['success' => false, 'message' => 'Card is ' . $card['status'], 'card_epc' => $cardEpc]);
        }

        // KPK saveGateTransaction rules (card Active, not expired, direction from the lane, refused taps saved): VendorGate
        $laneId = (int) $this->request->getGet('lane_id') ?: null;
        try {
            $result = \App\Libraries\VendorGate::scan(\Config\Database::connect(), $card, $laneId);
        } catch (\Throwable $e) {
            log_message('error', 'VendorRFID::scan error: ' . $e->getMessage());
            return $this->respond(['success' => false, 'message' => 'Scan failed, please try again.', 'card_epc' => $cardEpc]);
        }
        if ($result === null) {
            return $this->respond(['success' => false, 'access_granted' => false, 'action' => 'denied', 'message' => 'Access denied: Card is not assigned to any vendor pass.', 'card_epc' => $cardEpc]);
        }
        unset($result['alert']);

        return $this->respond($result);
    }
}
