<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{CsvWriter, Request, Response};
use App\Services\{AdminAccess, CsvExportService};
use DomainException;

final class ExportController
{
    public function index(): void
    {
        if (!in_array(Request::method(), ['GET', 'HEAD'], true)) {
            header('Allow: GET, HEAD');
            http_response_code(405);
            return;
        }

        $user = AdminAccess::current();
        if (!$user) {
            Response::redirect('admin/login.php', 303);
        }
        if (!in_array($user['role'], ['ADMIN', 'QLY'], true)) {
            $this->plainError(403, 'Bạn không có quyền xuất dữ liệu CSV.');
            return;
        }

        try {
            $spec = CsvExportService::prepare($_GET);
        } catch (DomainException $e) {
            $this->plainError(422, $e->getMessage());
            return;
        }

        CsvWriter::stream($spec['filename'], $spec['headers'], $spec['rows'], $spec['mapper']);
    }

    private function plainError(int $status, string $message): void
    {
        http_response_code($status);
        header('Content-Type: text/plain; charset=UTF-8');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
        echo $message;
    }
}
