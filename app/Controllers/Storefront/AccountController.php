<?php
declare(strict_types=1);

namespace App\Controllers\Storefront;

use App\Core\{Csrf, Request, Response, View};
use App\Data\MockData;
use App\Services\{AccountOrders, BuyerAuth, BuyerOrders, PcBuilds, StorefrontContext};
use DomainException;

final class AccountController
{
    private const MENU = ['profile' => 'Thông tin cá nhân', 'addresses' => 'Sổ địa chỉ nhận hàng',
        'orders' => 'Lịch sử đơn hàng', 'warranty' => 'Yêu cầu bảo hành', 'builds' => 'Cấu hình PC đã lưu'];

    public function index(): void
    {
        $buyer = BuyerAuth::requireBuyer('account.php');
        if (Request::method() === 'POST') $this->submit($buyer);
        $section = Request::get('section', 'orders');
        if (!is_string($section) || !isset(self::MENU[$section])) $section = 'orders';
        $status = Request::get('status', '');
        if (!is_string($status) || !isset(AccountOrders::STATUS[$status])) $status = '';
        $orders = [];
        if ($section === 'orders') {
            foreach (BuyerOrders::history($buyer['id']) as $row) {
                if ($status === '' || $status === $row['order_status']) $orders[] = BuyerOrders::details($row);
            }
        }
        $claims = AccountOrders::claims($buyer['id']);
        $open = array_filter($claims, static fn ($c) => !in_array($c['status'], ['completed', 'rejected'], true));
        $eligible = [];
        foreach ($orders as $order) {
            $eligible[$order['order_code']] = array_diff_key(AccountOrders::eligibleSerials($order), array_flip(array_column($open, 'serial_id')));
        }
        $slugs = array_column(MockData::rows('products'), 'slug', 'id');
        $reviewLinks = [];
        foreach (MockData::rows('product_variants') as $v) $reviewLinks[$v['id']] = $slugs[$v['product_id']];
        $notice = $_SESSION['account_notice'] ?? '';
        unset($_SESSION['account_notice']);
        View::render('storefront/account', compact('buyer', 'section', 'status', 'orders', 'claims', 'eligible', 'reviewLinks', 'notice') + [
            'pageTitle' => self::MENU[$section] . ' — nhfnpC', 'menu' => self::MENU, 'statuses' => AccountOrders::STATUS,
            'claimStatuses' => AccountOrders::CLAIM_STATUS, 'serialCodes' => array_column(MockData::rows('product_serials'), 'serial_code', 'id'),
            'addresses' => BuyerOrders::addresses($buyer['id']), 'builds' => PcBuilds::saved($buyer['id']),
            'pageStyles' => ['css/account-build.css'], 'pageScripts' => ['storefront/account.js'],
        ] + StorefrontContext::data());
    }

    private function submit(array $buyer): never
    {
        if (!Csrf::verify()) Response::error('Phiên đã hết hạn. Hãy tải lại trang.', 403);
        $code = Request::post('code');
        $section = 'orders';
        try {
            if (!is_string($code)) throw new DomainException('Mã đơn không hợp lệ.');
            if (Request::post('action') === 'cancel') {
                AccountOrders::cancel($buyer['id'], $code);
                $_SESSION['account_notice'] = 'Đã hủy đơn ' . $code . '.';
            } elseif (Request::post('action') === 'claim') {
                $issue = Request::post('issue');
                AccountOrders::claim($buyer, $code, Request::int('serial', 0, 'post'), is_string($issue) ? trim($issue) : '');
                $section = 'warranty';
                $_SESSION['account_notice'] = 'Đã gửi yêu cầu bảo hành.';
            } else throw new DomainException('Thao tác không hợp lệ.');
        } catch (DomainException $error) {
            $_SESSION['account_notice'] = $error->getMessage();
        }
        Response::redirect('account.php?section=' . $section, 303);
    }
}
