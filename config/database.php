<?php
declare(strict_types=1);

/**
 * Cau hinh ket noi MySQL/MariaDB cho XAMPP (PDO).
 */
return [
    'host'     => getenv('DB_HOST') ?: '127.0.0.1',
    'port'     => (int) (getenv('DB_PORT') ?: 3306),
    'database' => getenv('DB_NAME') ?: 'nhanphanpc',
    'username' => getenv('DB_USER') ?: 'root',
    'password' => getenv('DB_PASS') !== false ? (string) getenv('DB_PASS') : '',
    'charset'  => 'utf8mb4',
    'timezone' => '+07:00',
];
