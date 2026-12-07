<?php

namespace App\Controllers;

use App\Models\VisitorCardModel;
use App\Models\InvitationModel;
use App\Models\InvitationVisitorModel;
use App\Services\NotificationService;
use App\Libraries\InvitationEmailSender;
use CodeIgniter\RESTful\ResourceController;

class RFID extends ResourceController
{
    protected $format = 'json';
    protected $visitorCardModel;
    protected $invitationModel;
    protected $invitationVisitorModel;

    public function __construct()
    {
        $this->visitorCardModel = new VisitorCardModel();
        $this->invitationModel = new InvitationModel();
        $this->invitationVisitorModel = new InvitationVisitorModel();
    }

    /** Every granted tap at a lane also stores the plate the lane camera read (KPK ALPR), see PlateCapture. */
    protected function respond($data = null, ?int $status = null, string $message = '')
    {
        $laneId = (int) $this->request->getGet('lane_id');
        if (is_array($data) && ! empty($data['success']) && $laneId > 0 && in_array($data['action'] ?? '', ['checkin', 'checkout'], true)) {
            $cap = \App\Libraries\PlateCapture::afterTap(\Config\Database::connect(), (string) ($data['card_epc'] ?? $this->request->getGet('card_epc')),
                $laneId, $data['action'], (string) ($data['holder_type'] ?? 'visitor'));
            if ($cap) {
                $data['plate'] = ['plate_no' => $cap['plate_no'], 'category' => $cap['category'], 'label' => \App\Libraries\PlateCapture::LABELS[$cap['category']]];
            }
        }

        return parent::respond($data, $status, $message);
    }

    /**
     * Handle RFID card scan (single reader)
     * GET /api/rfid/scan?card_epc=DD123...
     */
    public function scan()
    {
        $cardEpc = $this->request->getGet('card_epc');

        if (empty($cardEpc)) {
            return $this->failValidationError('Card EPC is required');
        }

        $card = $this->visitorCardModel
            ->where('card_id', $cardEpc)
            ->first();

        if (!$card) {
            // Not in the visitor card pool — it may be a KPK Temporary Work Pass card.
            if (($twp = $this->handleTwpCard((string) $cardEpc, null, 'Security')) !== null) {
                return $this->respond($twp);
            }
            log_message('warning', 'Unknown card scanned: ' . $cardEpc);
            return $this->respond([
                'success' => false,
                'message' => 'Card not registered in system',
                'card_epc' => $cardEpc
            ]);
        }

        if ($card['status'] !== 'active' && $card['status'] !== 'in_use') {
            return $this->respond([
                'success' => false,
                'message' => 'Card is ' . $card['status'],
                'card_epc' => $cardEpc
            ]);
        }

        $db = \Config\Database::connect();
        $db->transStart();

        try {
            // Lock the invitation_visitors row to prevent concurrent scan race.
            // Join on vc.card_id so duplicate card_id rows don't cause a miss.
            // No date filter: admin card assignment is the authorization; date checks
            // would break multi-day visits or cards assigned for yesterday's schedule.
            $invitation = $db->query(
                'SELECT iv.*, iv.id as iv_id, i.full_name as visitor_name, i.company as visitor_company,
                        i.id as invitation_id, i.ic_passport, u.company_id, i.visitor_type_id
                 FROM invitation_visitors iv
                 JOIN visitor_cards vc ON vc.id = iv.visitor_card_id
                 JOIN invitations i ON i.id = iv.invitation_id
                 LEFT JOIN users u ON i.staff_id = u.staff_id
                 WHERE vc.card_id = ?
                 AND i.status = ?
                 AND iv.check_out_time IS NULL
                 FOR UPDATE',
                [$cardEpc, 'Approved']
            )->getRowArray();

            if (!$invitation) {
                $db->transRollback();

                // Not a visitor card — it may be a KPK staff pass card.
                $staffResult = $this->handleStaffCard($card, null, 'Security');
                if ($staffResult !== null) {
                    return $this->respond($staffResult);
                }

                $this->insertSecurityAlert(
                    'Unauthorized Access',
                    'high',
                    'Unknown',
                    'Security',
                    'Card is not assigned to any visitor. Card number: ' . $cardEpc
                );
                return $this->respond([
                    'success'        => false,
                    'access_granted' => false,
                    'action'         => 'denied',
                    'message'        => 'Access denied: Card is not assigned to any visitor.',
                    'card_epc'       => $cardEpc
                ]);
            }

            // Sync to the card row actually assigned to this visitor (handles duplicate card_id)
            $card['id'] = $invitation['visitor_card_id'];

            $action = 'checkin';
            $duration = null;

            if ($invitation['check_in_time'] && !$invitation['check_out_time']) {
                $action = 'checkout';
                $durationSeconds = time() - strtotime($invitation['check_in_time']);
                $duration = $this->formatDuration($durationSeconds);

                // Atomic: only check out if still checked in without checkout
                $db->table('invitation_visitors')
                    ->where('id', $invitation['iv_id'])
                    ->where('check_in_time IS NOT NULL')
                    ->where('check_out_time IS NULL')
                    ->update([
                        'check_out_time' => date('Y-m-d H:i:s'),
                        'version' => ($invitation['version'] ?? 1) + 1,
                        'updated_at' => date('Y-m-d H:i:s')
                    ]);

                if ($db->affectedRows() === 0) {
                    $db->transRollback();
                    return $this->respond([
                        'success' => false,
                        'message' => 'Visitor has already been checked out',
                        'card_epc' => $cardEpc
                    ]);
                }

                $this->visitorCardModel->update($card['id'], ['status' => 'active']);

            } elseif ($invitation['check_out_time']) {
                $db->transRollback();
                return $this->respond([
                    'success' => false,
                    'message' => 'Visitor has already checked out for today',
                    'card_epc' => $cardEpc
                ]);
            } else {
                // Atomic: only check in if not already checked in
                $db->table('invitation_visitors')
                    ->where('id', $invitation['iv_id'])
                    ->where('check_in_time IS NULL')
                    ->update([
                        'check_in_time' => date('Y-m-d H:i:s'),
                        'version' => ($invitation['version'] ?? 1) + 1,
                        'updated_at' => date('Y-m-d H:i:s')
                    ]);

                if ($db->affectedRows() === 0) {
                    $db->transRollback();
                    return $this->respond([
                        'success' => false,
                        'message' => 'Visitor has already been checked in',
                        'card_epc' => $cardEpc
                    ]);
                }

                $this->visitorCardModel->update($card['id'], ['status' => 'in_use']);
            }

            $this->logCardScan($card['id'], $invitation['invitation_id'], $action);

            $db->transComplete();

            $notifType = $action === 'checkin' ? 'check_in' : 'check_out';
            (new NotificationService())->dispatch($invitation['invitation_id'], $notifType);

            if ($action === 'checkin' && !empty($invitation['ic_passport'])) {
                $blacklisted = $db->table('blacklist')
                    ->whereIn('status', ['active', 'pending'])
                    ->where('ic_passport_no', $invitation['ic_passport'])
                    ->get()->getRowArray();

                if ($blacklisted) {
                    (new InvitationEmailSender())->sendBlacklistFlagged(
                        (int) ($invitation['company_id'] ?? 0),
                        $invitation['visitor_name'] ?? '',
                        $invitation['ic_passport'],
                        $blacklisted['reason'] ?? ''
                    );
                }
            }

            return $this->respond([
                'success' => true,
                'action' => $action,
                'visitor' => [
                    'name' => $invitation['visitor_name'] ?? 'Unknown',
                    'company' => $invitation['visitor_company'] ?? 'N/A'
                ],
                'time' => date('Y-m-d H:i:s'),
                'duration' => $duration,
                'card_epc' => $cardEpc
            ]);
        } catch (\Exception $e) {
            $db->transRollback();
            log_message('error', 'RFID scan error: ' . $e->getMessage());
            return $this->respond([
                'success' => false,
                'message' => 'Server error during scan',
                'card_epc' => $cardEpc
            ], 500);
        }
    }

    /**
     * Handle RFID card scan with lane information (multi-reader)
     * GET /api/rfid/scan-lane?card_epc=DD123...&lane_id=1&lane_type=entry
     */
    public function scanLane()
    {
        $cardEpc = $this->request->getGet('card_epc');
        $laneId = $this->request->getGet('lane_id');
        $laneType = $this->request->getGet('lane_type');
        $deviceId = $this->request->getGet('device_id');
        $transition = $deviceId ? $this->findEmapTransitionByDevice((string) $deviceId) : null;
        if (!$laneId && $transition && !empty($transition['asset']['laneId'])) {
            $laneId = (int) $transition['asset']['laneId'];
        }

        if (empty($cardEpc)) {
            return $this->failValidationError('Card EPC is required');
        }

        $card = $this->visitorCardModel
            ->where('card_id', $cardEpc)
            ->first();

        if (!$card) {
            // Not in the visitor card pool — it may be a KPK Temporary Work Pass card.
            if (($twp = $this->handleTwpCard((string) $cardEpc, $laneId ? (int) $laneId : null, 'Security')) !== null) {
                return $this->respond($twp);
            }
            log_message('warning', 'Unknown card scanned: ' . $cardEpc . ' at lane ' . $laneId);
            return $this->respond([
                'success' => false,
                'message' => 'Card not registered in system',
                'card_epc' => $cardEpc
            ]);
        }

        if ($card['status'] !== 'active' && $card['status'] !== 'in_use') {
            return $this->respond([
                'success' => false,
                'message' => 'Card is ' . $card['status'],
                'card_epc' => $cardEpc
            ]);
        }

        $db = \Config\Database::connect();
        $db->transStart();

        try {
            // Lock the row to prevent concurrent scan race.
            // Join on vc.card_id so duplicate card_id rows don't cause a miss.
            // No date filter: admin card assignment is the authorization; date checks
            // would break multi-day visits or cards assigned for yesterday's schedule.
            $invitation = $db->query(
                'SELECT iv.*, iv.id as iv_id, i.full_name as visitor_name, i.company as visitor_company,
                        i.id as invitation_id, i.ic_passport, u.company_id, i.visitor_type_id
                 FROM invitation_visitors iv
                 JOIN visitor_cards vc ON vc.id = iv.visitor_card_id
                 JOIN invitations i ON i.id = iv.invitation_id
                 LEFT JOIN users u ON i.staff_id = u.staff_id
                 WHERE vc.card_id = ?
                 AND i.status = ?
                 AND iv.check_out_time IS NULL
                 FOR UPDATE',
                [$cardEpc, 'Approved']
            )->getRowArray();

            if (!$invitation) {
                $db->transRollback();
                $laneName = $laneId ? ($db->table('lanes')->where('id', $laneId)->get()->getRowArray()['lane'] ?? '') : '';

                // Not a visitor card — it may be a KPK staff pass card.
                $staffResult = $this->handleStaffCard($card, $laneId ? (int) $laneId : null, $laneName ?: 'Security');
                if ($staffResult !== null) {
                    return $this->respond($staffResult);
                }

                $this->insertSecurityAlert(
                    'Unauthorized Access',
                    'high',
                    'Unknown',
                    $laneName ?: 'Security',
                    'Card is not assigned to any visitor. Card number: ' . $cardEpc
                );
                return $this->respond([
                    'success'        => false,
                    'access_granted' => false,
                    'action'         => 'denied',
                    'message'        => 'Access denied: Card is not assigned to any visitor.',
                    'card_epc'       => $cardEpc
                ]);
            }

            // Sync to the card row actually assigned to this visitor (handles duplicate card_id)
            $card['id'] = $invitation['visitor_card_id'];

            $laneName = null;
            if ($laneId) {
                $laneName = $db->table('lanes')->where('id', $laneId)->get()->getRowArray()['lane'] ?? '';
                
                $accessCheck = $this->checkVisitorTypeAccess($invitation, (int) $laneId);
                if (!$accessCheck['granted']) {
                    $db->transRollback();
                    if ($db->tableExists('security_alerts')) {
                        $db->table('security_alerts')->insert([
                            'incident_type'   => 'Unauthorized Access',
                            'severity'        => 'high',
                            'visitor_name'    => $invitation['visitor_name'] ?? 'Unknown',
                            'location'        => $laneName ?: 'Security',
                            'description'     => 'Visitor attempted to access an unauthorized door (' . $laneName . ').',
                            'is_acknowledged' => 0,
                            'created_at'      => date('Y-m-d H:i:s'),
                            'updated_at'      => date('Y-m-d H:i:s'),
                        ]);
                    }
                    return $this->respond([
                        'success' => false,
                        'message' => $accessCheck['message'],
                        'card_epc' => $cardEpc
                    ]);
                }
            }

            $action = 'checkin';
            $duration = null;
            $now = date('Y-m-d H:i:s');
            $nextVersion = ($invitation['version'] ?? 1) + 1;
            $isTurnstile = ($laneId && stripos($laneName ?? '', 'TURNSTILE') !== false);

            if ($invitation['check_out_time']) {
                $db->transRollback();
                return $this->respond([
                    'success' => false,
                    'message' => 'Visitor has already checked out for today',
                    'card_epc' => $cardEpc
                ]);
            }

            if (!$invitation['check_in_time']) {
                $db->table('invitation_visitors')
                    ->where('id', $invitation['iv_id'])
                    ->where('check_in_time IS NULL')
                    ->update([
                        'check_in_time' => $now,
                        'version' => $nextVersion,
                        'updated_at' => $now
                    ]);

                if ($db->affectedRows() === 0) {
                    $db->transRollback();
                    return $this->respond([
                        'success' => false,
                        'message' => 'Visitor has already been checked in',
                        'card_epc' => $cardEpc
                    ]);
                }

                $this->visitorCardModel->update($card['id'], ['status' => 'in_use']);
            } else {
                $isCheckout = false;
                if ($laneType === 'exit' && $isTurnstile) {
                    $isCheckout = true;
                } elseif (!$laneType && $isTurnstile) {
                    $isCheckout = true;
                }

                if ($isCheckout) {
                    $action = 'checkout';
                    $duration = $this->formatDuration(time() - strtotime($invitation['check_in_time']));

                    $db->table('invitation_visitors')
                        ->where('id', $invitation['iv_id'])
                        ->where('check_out_time IS NULL')
                        ->update([
                            'check_out_time' => $now,
                            'version' => $nextVersion,
                            'updated_at' => $now,
                            'visitor_card_id' => null
                        ]);

                    $this->visitorCardModel->update($card['id'], ['status' => 'active']);
                } else {
                    $action = 'door_access';
                }
            }

            $movement = null;
            if ($transition) {
                $movement = $this->resolveEmapMovement((int) $invitation['invitation_id'], $transition);
                if (!$movement['granted']) {
                    $db->transRollback();
                    return $this->respond([
                        'success' => false,
                        'access_granted' => false,
                        'action' => 'denied',
                        'message' => $movement['message'],
                        'card_epc' => $cardEpc,
                    ]);
                }
                if ($action === 'door_access') {
                    $action = 'door_checkin';
                }
            }

            $this->logCardScan(
                $card['id'],
                $invitation['invitation_id'],
                $action,
                $laneId,
                $movement['toSubLocationId'] ?? null,
                $transition['asset']['id'] ?? null,
                $movement['fromSubLocationId'] ?? null,
                $movement['toSubLocationId'] ?? null
            );

            $db->transComplete();

            $notifType = $action === 'checkin' ? 'check_in' : 'check_out';
            (new NotificationService())->dispatch($invitation['invitation_id'], $notifType);

            if ($action === 'checkin' && !empty($invitation['ic_passport'])) {
                $blacklisted = $db->table('blacklist')
                    ->whereIn('status', ['active', 'pending'])
                    ->where('ic_passport_no', $invitation['ic_passport'])
                    ->get()->getRowArray();

                if ($blacklisted) {
                    (new InvitationEmailSender())->sendBlacklistFlagged(
                        (int) ($invitation['company_id'] ?? 0),
                        $invitation['visitor_name'] ?? '',
                        $invitation['ic_passport'],
                        $blacklisted['reason'] ?? ''
                    );
                }
            }

            return $this->respond([
                'success' => true,
                'action' => $action,
                'visitor' => [
                    'name' => $invitation['visitor_name'] ?? 'Unknown',
                    'company' => $invitation['visitor_company'] ?? 'N/A'
                ],
                'lane' => [
                    'id' => $laneId,
                    'type' => $laneType
                ],
                'time' => $now,
                'duration' => $duration,
                'card_epc' => $cardEpc
            ]);
        } catch (\Exception $e) {
            $db->transRollback();
            log_message('error', 'RFID scanLane error: ' . $e->getMessage() . ' | ' . $e->getTraceAsString());
            return $this->respond([
                'success' => false,
                'message' => 'Server error: ' . $e->getMessage(),
                'card_epc' => $cardEpc ?? 'unknown'
            ], 500);
        }
    }

    /**
     * Get RFID reader status
     * GET /api/rfid/status
     */
    public function status()
    {
        $config = config('RFIDReader');

        return $this->respond([
            'success' => true,
            'reader' => [
                'ip' => $config->readerIP,
                'port' => $config->readerPort,
                'protocol' => $config->protocol,
                'status' => 'configured'
            ]
        ]);
    }

    /**
     * Test RFID reader connection
     * GET /api/rfid/test-connection
     */
    public function testConnection()
    {
        $config = config('RFIDReader');

        $socket = @socket_create(AF_INET, SOCK_STREAM, SOL_TCP);
        if ($socket === false) {
            return $this->respond([
                'success' => false,
                'message' => 'Failed to create socket'
            ]);
        }

        $result = @socket_connect($socket, $config->readerIP, $config->readerPort);
        socket_close($socket);

        if ($result === false) {
            return $this->respond([
                'success' => false,
                'message' => 'Cannot connect to RFID reader',
                'ip' => $config->readerIP,
                'port' => $config->readerPort
            ]);
        }

        return $this->respond([
            'success' => true,
            'message' => 'Successfully connected to RFID reader',
            'ip' => $config->readerIP,
            'port' => $config->readerPort
        ]);
    }

    /**
     * Log card scan to database
     */
    protected function logCardScan(
        $cardId,
        $invitationId,
        $action,
        $laneId = null,
        $subLocationId = null,
        $emapAssetId = null,
        $fromSubLocationId = null,
        $toSubLocationId = null
    )
    {
        $db = \Config\Database::connect();
        $db->table('visitor_card_logs')->insert([
            'visitor_card_id' => $cardId,
            'invitation_id' => $invitationId,
            'action' => $action,
            'lane_id' => $laneId,
            'sub_location_id' => $subLocationId,
            'emap_asset_id' => $emapAssetId,
            'from_sub_location_id' => $fromSubLocationId,
            'to_sub_location_id' => $toSubLocationId,
            'scanned_at' => date('Y-m-d H:i:s'),
            'created_at' => date('Y-m-d H:i:s')
        ]);
    }

    private function findEmapTransitionByDevice(string $deviceId): ?array
    {
        $db = \Config\Database::connect();
        $device = $db->table('device_assignments')
            ->groupStart()->where('device_id', $deviceId)->orWhere('ip_address', $deviceId)->groupEnd()
            ->get()->getRowArray();
        if (!$device) {
            return null;
        }

        $maps = $db->table('emap_maps')->orderBy('status', 'DESC')->orderBy('id', 'ASC')->get()->getResultArray();
        foreach ($maps as $map) {
            $layout = json_decode((string) ($map['layout_json'] ?? ''), true);
            if (!is_array($layout)) continue;
            foreach ($layout['assets'] ?? [] as $asset) {
                if ((int) ($asset['deviceAssignmentId'] ?? 0) !== (int) $device['id']) continue;
                if (empty($asset['fromZoneId']) || empty($asset['toZoneId'])) continue;
                $zones = array_column($layout['zones'] ?? [], null, 'id');
                $from = $zones[$asset['fromZoneId']] ?? null;
                $to = $zones[$asset['toZoneId']] ?? null;
                if (!$from || !$to || empty($from['subLocationId']) || empty($to['subLocationId'])) continue;
                return ['asset' => $asset, 'from' => $from, 'to' => $to];
            }
        }
        return null;
    }

    private function resolveEmapMovement(int $invitationId, array $transition): array
    {
        $db = \Config\Database::connect();
        $last = $db->table('visitor_card_logs')
            ->select('COALESCE(to_sub_location_id, sub_location_id) AS current_sub_location_id', false)
            ->where('invitation_id', $invitationId)
            ->where('action !=', 'assigned')
            ->orderBy('scanned_at', 'DESC')->orderBy('id', 'DESC')
            ->get()->getRowArray();

        $current = (int) ($last['current_sub_location_id'] ?? 0);
        $from = (int) $transition['from']['subLocationId'];
        $to = (int) $transition['to']['subLocationId'];
        $bidirectional = ($transition['asset']['transitionMode'] ?? 'bidirectional') === 'bidirectional';

        if ($current === 0 || $current === $from) {
            return ['granted' => true, 'fromSubLocationId' => $current ?: null, 'toSubLocationId' => $to];
        }
        if ($bidirectional && $current === $to) {
            return ['granted' => true, 'fromSubLocationId' => $to, 'toSubLocationId' => $from];
        }

        return [
            'granted' => false,
            'message' => 'Movement denied: this door does not connect to the visitor’s current E-map zone.',
        ];
    }

    /**
     * Format duration in human-readable format
     */
    protected function formatDuration($seconds)
    {
        $hours = floor($seconds / 3600);
        $minutes = floor(($seconds % 3600) / 60);

        if ($hours > 0) {
            return sprintf('%d hour%s %d minute%s', $hours, $hours > 1 ? 's' : '', $minutes, $minutes != 1 ? 's' : '');
        }

        return sprintf('%d minute%s', $minutes, $minutes != 1 ? 's' : '');
    }

    /**
     * Check if the given lane is permitted for the visitor's type via pathway config.
     * Returns ['granted' => bool, 'message' => string|null].
     */
    protected function checkVisitorTypeAccess(array $invitation, int $laneId): array
    {
        if (empty($invitation['visitor_type_id'])) {
            return [
                'granted' => false,
                'message' => 'Access denied: No visitor type assigned — door access cannot be determined.',
            ];
        }

        $db = \Config\Database::connect();

        $visitorType = $db->table('visitor_types')
            ->where('id', $invitation['visitor_type_id'])
            ->get()->getRowArray();

        if (!$visitorType || empty($visitorType['path'])) {
            return [
                'granted' => false,
                'message' => 'Access denied: No door access configured for this visitor type (N/A).',
            ];
        }

        $pathway = $db->table('pathways')
            ->where('name', $visitorType['path'])
            ->where('status', 'active')
            ->get()->getRowArray();

        if (!$pathway) {
            return [
                'granted' => false,
                'message' => 'Access denied: Assigned pathway is inactive or no longer exists.',
            ];
        }

        $inPathway = $db->table('pathway_lanes')
            ->where('pathway_id', $pathway['id'])
            ->where('lane_id', $laneId)
            ->countAllResults() > 0;

        if (!$inPathway) {
            $typeName = $visitorType['name'] ?? 'Unknown';
            return [
                'granted' => false,
                'message' => "Access denied: visitor type \"{$typeName}\" is not authorised for this lane.",
            ];
        }

        return ['granted' => true, 'message' => null];
    }

    /**
     * Insert a row into security_alerts.
     */
    /**
     * Staff pass gate in / out (KPK staff module). Null when the card is not a
     * staff card. A refused staff pass raises a medium alert — the card is
     * known, unlike an unassigned card.
     */
    /** Temporary Work Pass gate in / out (KPK TWP). Null when the EPC is not a TWP card. */
    protected function handleTwpCard(string $epc, ?int $laneId, string $location): ?array
    {
        $result = \App\Libraries\TwpGate::scan(\Config\Database::connect(), $epc, $laneId);
        if ($result === null) {
            return null;
        }
        if (! empty($result['alert'])) {
            $this->insertSecurityAlert('Unauthorized Access', 'medium', (string) ($result['worker_name'] ?? 'TWP'), $location, $result['alert']);
        }
        unset($result['alert']);

        return $result;
    }

    protected function handleStaffCard(array $card, ?int $laneId, string $location): ?array
    {
        $result = \App\Libraries\StaffGate::scan(\Config\Database::connect(), $card, $laneId)
            ?? \App\Libraries\VendorGate::scan(\Config\Database::connect(), $card, $laneId); // vendor pass card at a lane reader
        if ($result === null) {
            return null;
        }
        if (! empty($result['alert'])) {
            $this->insertSecurityAlert('Unauthorized Access', 'medium', (string) ($result['staff_name'] ?? 'Staff'), $location, $result['alert']);
        }
        unset($result['alert']);

        return $result;
    }

    /**
     * Staff-only scan endpoint, for a reader dedicated to staff lanes.
     * GET /api/rfid/staff-scan?card_epc=...&lane_id=...
     */
    public function staffScan()
    {
        $cardEpc = (string) $this->request->getGet('card_epc');
        $laneId  = $this->request->getGet('lane_id');
        if ($cardEpc === '') {
            return $this->failValidationError('Card EPC is required');
        }

        $card = $this->visitorCardModel->where('card_id', $cardEpc)->first();
        if (! $card) {
            return $this->respond(['success' => false, 'message' => 'Card not registered in system', 'card_epc' => $cardEpc]);
        }
        if ($card['status'] !== 'active' && $card['status'] !== 'in_use') {
            return $this->respond(['success' => false, 'message' => 'Card is ' . $card['status'], 'card_epc' => $cardEpc]);
        }

        try {
            $laneName = '';
            if ($laneId) {
                $laneName = (string) (\Config\Database::connect()->table('lanes')->where('id', (int) $laneId)->get()->getRowArray()['lane'] ?? '');
            }
            $result = $this->handleStaffCard($card, $laneId ? (int) $laneId : null, $laneName ?: 'Security');
        } catch (\Throwable $e) {
            log_message('error', 'RFID::staffScan error: ' . $e->getMessage());
            return $this->respond(['success' => false, 'message' => 'Scan failed, please try again.', 'card_epc' => $cardEpc], 500);
        }

        if ($result === null) {
            return $this->respond([
                'success'        => false,
                'access_granted' => false,
                'action'         => 'denied',
                'message'        => 'Access denied: Card is not assigned to any staff pass.',
                'card_epc'       => $cardEpc,
            ]);
        }

        return $this->respond($result);
    }

    protected function insertSecurityAlert(string $type, string $severity, string $visitorName, string $location, string $description): void
    {
        $db = \Config\Database::connect();
        if ($db->tableExists('security_alerts')) {
            $db->table('security_alerts')->insert([
                'incident_type'   => $type,
                'severity'        => $severity,
                'visitor_name'    => $visitorName,
                'location'        => $location,
                'description'     => $description,
                'is_acknowledged' => 0,
                'created_at'      => date('Y-m-d H:i:s'),
                'updated_at'      => date('Y-m-d H:i:s'),
            ]);
        }
    }
}
