<?php
declare(strict_types=1);

namespace App\Controllers\Storefront;

use App\Core\{Csrf, Request, Response, View};
use App\Data\MockData;
use App\Services\{AccountOrders, BuyerAuth, StorefrontContext, WarrantyService};
use DomainException;

final class WarrantyController
{
    public function index(): void
    {
        $mode = Request::get('mode') === 'pos' ? 'pos' : 'serial';
        $code = Request::get('serial_code', '');
        $code = is_string($code) ? strtoupper(trim($code)) : '';
        $buyer = BuyerAuth::current();
        $device = null;
        $devices = [];
        $error = '';
        $issue = '';
        try {
            if (Request::method() === 'POST') {
                if (!Csrf::verify()) {
                    http_response_code(403);
                    throw new DomainException('Phiên đã hết hạn. Vui lòng tải lại trang và thử lại.');
                }
                if ($mode === 'pos' && Request::post('action') !== 'claim') $this->handlePosForm();
            }
            $posOrder = $_SESSION['warranty_pos_order'] ?? null;
            if ($mode === 'pos' && $posOrder !== null) {
                $devices = WarrantyService::forPos($posOrder);
                $device = $devices[Request::int('item', array_key_first($devices) ?? 0)] ?? null;
                if (!$device) throw new DomainException('Không tìm thấy thiết bị trên hóa đơn.');
            } elseif ($mode === 'serial' && Request::get('serial_code') !== null) {
                $device = WarrantyService::forSerial($code);
            }
            if (Request::method() === 'POST') {
                if (!$device || Request::post('action') !== 'claim') throw new DomainException('Vui lòng tra cứu lại thiết bị.');
                $input = Request::post('issue_description');
                $issue = is_string($input) ? trim($input) : '';
                WarrantyService::claim($device, $buyer, $mode === 'pos' ? $posOrder : null, $issue);
                $_SESSION['warranty_notice'] = 'Đã gửi yêu cầu bảo hành mới.';
                Response::redirect($this->path($device, $mode), 303);
            }
        } catch (DomainException $e) {
            $error = $e->getMessage();
        }
        $authorized = $device && WarrantyService::authorized($device, $buyer, $mode === 'pos' ? ($_SESSION['warranty_pos_order'] ?? null) : null);
        $notice = $_SESSION['warranty_notice'] ?? '';
        unset($_SESSION['warranty_notice']);
        View::render('storefront/warranty', compact('mode', 'code', 'error', 'device', 'devices', 'authorized', 'notice', 'issue') + [
            'claimPath' => $device ? $this->path($device, $mode) : '', 'statuses' => AccountOrders::CLAIM_STATUS,
            'stages' => WarrantyService::STAGES, 'logs' => $device ? $this->logs($device) : [],
            'pageTitle' => 'Tra cứu bảo hành — nhfnpC', 'pageStyles' => ['css/storefront-support.css'],
            'pageScripts' => ['storefront/warranty.js'],
        ] + StorefrontContext::data());
    }

    private function handlePosForm(): never
    {
        $action = Request::post('action');
        if (!in_array($action, ['close', 'verify'], true)) throw new DomainException('Thao tác không hợp lệ.');
        unset($_SESSION['warranty_pos_order']);
        if ($action === 'close') Response::redirect('warranty.php?mode=pos', 303);
        $code = Request::post('order_code');
        $token = Request::post('pos_claim_token');
        $order = WarrantyService::verifyPos(is_string($code) ? strtoupper(trim($code)) : '', is_string($token) ? trim($token) : '');
        $_SESSION['warranty_pos_order'] = $order['id'];
        Response::redirect('warranty.php?mode=pos', 303);
    }

    private function path(array $device, string $mode): string
    {
        return $mode === 'pos' ? 'warranty.php?mode=pos&item=' . $device['receipt_item_id']
            : 'warranty.php?serial_code=' . rawurlencode($device['serial_code']);
    }

    private function logs(array $device): array
    {
        $ids = array_column($device['claims'], 'id');
        $logs = [];
        foreach (MockData::rows('warranty_logs') as $event) {
            if (in_array($event['warranty_claim_id'], $ids, true)) $logs[$event['warranty_claim_id']][] = $event;
        }
        return $logs;
    }
}
