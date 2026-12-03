<?php
declare(strict_types=1);
namespace App\Controllers\Admin;

use App\Core\{Csrf, Request, Response, View};
use App\Models\{OrderModel, SerialModel, UserModel};
use App\Services\{AdminAccess, CounterSale, RetailStock};
use DomainException;

final class PosController
{
    public function index(): void
    {
        $page = AdminAccess::page('pos');
        if (Request::method() === 'POST') $this->submit($page['user']['id']);
        $roles = array_column(UserModel::roles(), 'code', 'id');
        $buyers = array_filter(UserModel::all(false), fn ($u) => $u['status'] === 'active' && in_array($roles[$u['role_id']], ['NV', 'KH'], true));
        View::render('admin/pos', $page + ['catalog' => RetailStock::catalog(), 'buyers' => $buyers, 'roles' => $roles, 'methods' => CounterSale::METHODS,
            'serials' => SerialModel::inStock(),
            'pageStyles' => ['css/retail.css'], 'pageScripts' => ['js/core/api.js', 'js/admin/pos.js']], 'admin');
    }

    private function submit(int $actor): never
    {
        if (!Csrf::verify()) Response::error('Phiên làm việc đã hết hạn.', 403);
        try {
            if (Request::post('action') === 'estimate') {
                $q = CounterSale::quote($_POST, true);
                Response::ok([
                    'subtotal' => $q['subtotal'],
                    'total' => $q['total_amount'],
                    'discount' => $q['discount_amount'],
                    'promotion_name' => $q['promotion']['name'] ?? null,
                    'buyer_role' => $q['buyer']['role'],
                    'buyer_is_guest' => $q['buyer']['id'] === null,
                ]);
            }
            if (Request::post('action') === 'preview') {
                $q = CounterSale::quote($_POST);
                $token = bin2hex(random_bytes(16));
                $_SESSION['pos_preview'] = ['token' => $token, 'input' => $_POST, 'hash' => hash('sha256', serialize($q))];
                Response::ok([
                    'subtotal' => $q['subtotal'],
                    'total' => $q['total_amount'],
                    'discount' => $q['discount_amount'],
                    'change' => $q['change'],
                    'token' => $token,
                    'items' => $q['items'],
                    'promotion_name' => $q['promotion']['name'] ?? null,
                    'buyer_role' => $q['buyer']['role'],
                    'buyer_is_guest' => $q['buyer']['id'] === null,
                ]);
            }
            $preview = $_SESSION['pos_preview'] ?? null;
            if (!$preview || $preview['token'] !== Request::post('token')) throw new DomainException('Xem trước hóa đơn lần nữa.');
            if (isset($preview['result'])) Response::ok($preview['result']);
            $code = 'POS-' . date('Ymd') . '-' . strtoupper(substr($preview['token'], 0, 6));
            $secret = strtoupper(substr(hash_hmac('sha256', $code, csrf_token()), 0, 16));
            if (!OrderModel::findByCode($code)) {
                $q = CounterSale::quote($preview['input']);
                if (hash('sha256', serialize($q)) !== $preview['hash']) throw new DomainException('Giá hoặc thông tin đơn đã thay đổi. Xem lại hóa đơn.');
                CounterSale::finish($q, $actor, $code, $q['buyer']['id'] === null ? $secret : null);
            }
            if ($preview['input']['buyer'] === '') $_SESSION['pos_secrets'][$code] = $secret;
            $result = ['url' => url('invoice.php?view=admin&from=orders&code=' . $code)];
            $_SESSION['pos_preview']['result'] = $result;
            Response::ok($result);
        } catch (DomainException $e) {
            Response::error($e->getMessage(), 422);
        }
    }
}
