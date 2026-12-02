<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Csrf, Request, Response, View};
use App\Services\AdminAccess;

final class AdminAuthController
{
    public function login(): void
    {
        header('Cache-Control: no-store');
        $error = $email = '';
        if (Request::method() === 'POST') {
            if (!Csrf::verify()) {
                http_response_code(403);
                $error = 'Phiên làm việc đã thay đổi. Vui lòng thử lại.';
            } elseif (Request::post('action') === 'logout') {
                AdminAccess::logout();
                Response::redirect('admin/login.php', 303);
            } else {
                $email = is_string(Request::post('email')) ? trim(Request::post('email')) : '';
                $password = Request::post('password');
                if (!is_string($password) || !AdminAccess::signIn($email, $password)) {
                    http_response_code(422);
                    $error = 'Email, mật khẩu hoặc quyền truy cập chưa đúng.';
                }
            }
        }
        if (!$error && $user = AdminAccess::current()) Response::redirect(AdminAccess::home($user['role']), 303);
        View::render('admin/login', ['pageTitle' => 'Đăng nhập quản trị', 'error' => $error, 'email' => $email], 'blank');
    }
}
