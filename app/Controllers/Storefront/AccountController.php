<?php
declare(strict_types=1);

namespace App\Controllers\Storefront;

use App\Core\{Csrf, Request, Response, View};
use App\Models\{OrderModel, SerialModel};
use App\Services\{AccountOrders, AccountProfile, BuyerAuth, BuyerOrders, PcBuilds, StorefrontContext};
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
        $orders = $eligible = $reviewLinks = [];
        $orderPage = 1;
        $orderTotalPages = 1;
        $claims = in_array($section, ['orders', 'warranty'], true) ? AccountOrders::claims($buyer['id']) : [];
        if ($section === 'orders') {
            $paged = OrderModel::byCustomerPaginated($buyer['id'], $status, max(1, Request::int('page', 1)), 10);
            $orderPage = $paged['page'];
            $orderTotalPages = $paged['total_pages'];
            $orders = OrderModel::attachDetailsBatch($paged['rows']);
            $open = array_filter($claims, static fn ($c) => !in_array($c['status'], ['completed', 'rejected'], true));
            $openSerials = array_flip(array_filter(array_column($open, 'serial_id')));
            foreach ($orders as $order) {
                $eligible[$order['order_code']] = array_diff_key(AccountOrders::eligibleSerials($order), $openSerials);
                foreach ($order['items'] as $it) {
                    if (!empty($it['slug'])) $reviewLinks[$it['variant_id']] = $it['slug'];
                }
            }
        }
        $serialCodes = $section === 'warranty' ? SerialModel::codesMapByIds(array_column($claims, 'serial_id')) : [];
        $notice = $_SESSION['account_notice'] ?? '';
        $error = $_SESSION['account_error'] ?? '';
        unset($_SESSION['account_notice'], $_SESSION['account_error']);
        View::render('storefront/account', compact('buyer', 'section', 'status', 'orders', 'orderPage', 'orderTotalPages', 'claims', 'eligible', 'reviewLinks', 'notice', 'error', 'serialCodes') + [
            'pageTitle' => self::MENU[$section] . ' — nhfnpC', 'menu' => self::MENU, 'statuses' => AccountOrders::STATUS,
            'claimStatuses' => AccountOrders::CLAIM_STATUS,
            'addresses' => $section === 'addresses' ? BuyerOrders::addresses($buyer['id']) : [],
            'builds' => $section === 'builds' ? PcBuilds::saved($buyer['id']) : [],
            'pageStyles' => ['css/account-build.css'], 'pageScripts' => ['storefront/account.js'],
        ] + StorefrontContext::data());
    }

    private function submit(array $buyer): never
    {
        if (!Csrf::verify()) Response::error('Phiên đã hết hạn. Hãy tải lại trang.', 403);
        $action = Request::post('action');
        $section = match ($action) {
            'profile' => 'profile',
            'add_address', 'update_address', 'default_address', 'delete_address' => 'addresses',
            'claim' => 'warranty',
            default => 'orders',
        };
        try {
            $this->dispatch($buyer, is_string($action) ? $action : '');
        } catch (DomainException $error) {
            $_SESSION['account_error'] = $error->getMessage();
        }
        Response::redirect('account.php?section=' . $section, 303);
    }

    private function dispatch(array $buyer, string $action): void
    {
        if ($action === 'profile') {
            AccountProfile::updateProfile($buyer['id'], $_POST);
            $_SESSION['account_notice'] = 'Đã cập nhật thông tin cá nhân.';
            return;
        }
        if ($action === 'add_address') {
            AccountProfile::saveAddress($buyer['id'], $_POST);
            $_SESSION['account_notice'] = 'Đã thêm địa chỉ giao hàng mới.';
            return;
        }
        if ($action === 'update_address') {
            AccountProfile::saveAddress($buyer['id'], $_POST, Request::int('address_id', 0, 'post'));
            $_SESSION['account_notice'] = 'Đã cập nhật địa chỉ giao hàng.';
            return;
        }
        if ($action === 'default_address') {
            AccountProfile::setDefaultAddress($buyer['id'], Request::int('address_id', 0, 'post'));
            $_SESSION['account_notice'] = 'Đã đặt địa chỉ giao hàng mặc định.';
            return;
        }
        if ($action === 'delete_address') {
            AccountProfile::deleteAddress($buyer['id'], Request::int('address_id', 0, 'post'));
            $_SESSION['account_notice'] = 'Đã xóa địa chỉ khỏi sổ địa chỉ.';
            return;
        }
        $code = Request::post('code');
        if (!is_string($code)) throw new DomainException('Mã đơn không hợp lệ.');
        if ($action === 'cancel') {
            AccountOrders::cancel($buyer['id'], $code);
            $_SESSION['account_notice'] = 'Đã hủy đơn ' . $code . '.';
        } elseif ($action === 'claim') {
            $issue = Request::post('issue');
            AccountOrders::claim($buyer, $code, Request::int('serial', 0, 'post'), is_string($issue) ? trim($issue) : '');
            $_SESSION['account_notice'] = 'Đã gửi yêu cầu bảo hành.';
        } else {
            throw new DomainException('Thao tác không hợp lệ.');
        }
    }
}
