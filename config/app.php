<?php
declare(strict_types=1);

/**
 * Cau hinh chung cua ung dung nhfnpC.
 * Tu dong nhan dien BASE_URL de chay on dinh tren ca thu muc goc lan thu muc con XAMPP.
 */
$detectBaseUrl = static function (): string {
    if (!empty($_ENV['APP_BASE_URL'])) {
        return rtrim((string) $_ENV['APP_BASE_URL'], '/');
    }

    $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath((string) $_SERVER['DOCUMENT_ROOT']) : false;
    $appRoot = realpath(dirname(__DIR__));

    if ($docRoot !== false && $appRoot !== false) {
        $docRootNorm = str_replace('\\', '/', $docRoot);
        $appRootNorm = str_replace('\\', '/', $appRoot);
        if (str_starts_with($appRootNorm, $docRootNorm)) {
            $rel = trim(substr($appRootNorm, strlen($docRootNorm)), '/');
            return $rel === '' ? '' : '/' . $rel;
        }
    }

    return '';
};

return [
    'name'       => 'nhfnpC',
    'tagline'    => 'PC Gaming, Linh Kiện & Gaming Gear Chính Hãng',
    'timezone'   => 'Asia/Ho_Chi_Minh',
    'base_url'   => $detectBaseUrl(),
    'debug'      => true,
    'upload_max' => 5 * 1024 * 1024, // 5MB
    'ops_queues' => [
        'low_stock_min' => 1,
        'low_stock_max' => 5,
        'stale_warranty_days' => 7,
    ],
];
