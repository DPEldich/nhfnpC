<?php
declare(strict_types=1);

namespace App\Controllers\Storefront;

use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\StorefrontContext;
use App\Services\BuyerAuth;
use App\Services\ShoppingCart;
use DomainException;

final class AuthController
{
    public function index(): void
    {
        $next = Request::get('next', 'account.php');
        if (!is_string($next) || !$this->isReturnPage($next)) $next = 'account.php';
        if (Request::method() === 'POST') $this->submit($next);
        if (BuyerAuth::current()) Response::redirect($next);
        View::render('storefront/auth', [
            'pageTitle' => 'Tài khoản — nhfnpC', 'next' => $next,
            'pageStyles' => ['css/purchase.css'], 'pageScripts' => ['storefront/auth.js'],
        ] + StorefrontContext::data());
    }

    private function isReturnPage(string $path): bool
    {
        if (in_array($path, ['build-pc.php', 'account.php', 'cart.php', 'checkout.php', 'invoice.php', 'pc-upgrade.php'], true)) return true;
        return preg_match('/^warranty\.php\?serial_code=[A-Z0-9-]+$/D', $path) === 1
            || preg_match('/^invoice\.php\?code=[A-Z0-9-]+$/D', $path) === 1
            || preg_match('/^reorder\.php\?code=[A-Za-z0-9_-]{1,40}$/D', $path) === 1
            || preg_match('/^pc-upgrade\.php\?code=[A-Za-z0-9_-]{1,40}(?:&item=[1-9][0-9]*)?(?:&need=(?:ram|gpu))?(?:&budget=[0-9]{1,12})?(?:&modified=[01])?$/D', $path) === 1
            || preg_match('/^build-quote\.php\?build=[1-9][0-9]*$/D', $path) === 1
            || preg_match('/^product\.php\?slug=[a-z0-9-]+(?:&sku=[A-Za-z0-9-]+)?#questions$/D', $path) === 1;
    }

    private function submit(string $next): never
    {
        if (!Csrf::verify()) Response::error('Phiên đã hết hạn. Hãy tải lại trang.', 403);
        $action = Request::post('action');
        if ($action === 'logout') {
            BuyerAuth::logout();
            Response::redirect('auth.php', 303);
        }
        $form = [];
        foreach (['full_name', 'email', 'phone', 'password', 'confirm_password'] as $key) {
            $value = Request::post($key, '');
            $form[$key] = !is_string($value) ? '' : (str_contains($key, 'password') ? $value : trim($value));
        }
        try {
            if ($action === 'register') {
                $errors = BuyerAuth::validation($form);
                if ($errors) Response::error('Kiểm tra các trường bên dưới.', 422, $errors);
                $user = BuyerAuth::register($form);
            } elseif ($action === 'login') {
                $user = BuyerAuth::authenticate($form['email'], $form['password']);
            } else {
                Response::error('Thao tác không hợp lệ.', 422);
            }
            BuyerAuth::signIn($user);
            if (isset($_SESSION['pending_add'])) {
                $pending = $_SESSION['pending_add'];
                unset($_SESSION['pending_add']);
                $sku = is_array($pending) ? (string) ($pending['sku'] ?? '') : (string) $pending;
                $qty = is_array($pending) ? max(1, (int) ($pending['qty'] ?? 1)) : 1;
                try {
                    (new ShoppingCart(BuyerAuth::current(), false))->change('add', $sku, $qty);
                } catch (DomainException $error) {
                    $_SESSION['cart_notice'] = $error->getMessage();
                }
            }
            Response::ok(['redirect' => url($next)]);
        } catch (DomainException $error) {
            Response::error($error->getMessage(), 422);
        }
    }
}
