<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

(new \App\Controllers\Admin\SalesReportController())->index();
