<?php
declare(strict_types=1);

// Bốn bút toán gốc trong seed_demo.sql.
return [
    ['id' => 1, 'transaction_code' => 'TC-20261201-001', 'event_key' => 'import:1', 'type' => 'expense', 'category' => 'stock_import',
        'amount' => 113740000, 'order_id' => null, 'inventory_receipt_id' => 1, 'created_by' => 2,
        'description' => 'Thanh toán phiếu nhập PN-20261201-001 (NCC Viết Sơn)', 'transaction_date' => '2026-12-01 08:35:00'],
    ['id' => 2, 'transaction_code' => 'TC-20261201-002', 'event_key' => 'import:2', 'type' => 'expense', 'category' => 'stock_import',
        'amount' => 60470000, 'order_id' => null, 'inventory_receipt_id' => 2, 'created_by' => 2,
        'description' => 'Thanh toán phiếu nhập PN-20261201-002 (NCC Thủy Linh)', 'transaction_date' => '2026-12-01 09:20:00'],
    ['id' => 3, 'transaction_code' => 'TC-20261201-003', 'event_key' => 'sale:1', 'type' => 'income', 'category' => 'order_sale',
        'amount' => 24490000, 'order_id' => 1, 'inventory_receipt_id' => null, 'created_by' => 3,
        'description' => 'Thu tiền đơn hàng online ORD-20261201-0001', 'transaction_date' => '2026-12-01 14:05:00'],
    ['id' => 4, 'transaction_code' => 'TC-20261202-004', 'event_key' => 'sale:2', 'type' => 'income', 'category' => 'order_sale',
        'amount' => 980000, 'order_id' => 2, 'inventory_receipt_id' => null, 'created_by' => 3,
        'description' => 'Thu tiền mặt POS đơn ORD-20261202-0002', 'transaction_date' => '2026-12-02 10:15:00'],
];
