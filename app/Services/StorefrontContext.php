<?php
declare(strict_types=1);

namespace App\Services;

use App\Data\MockData;

final class StorefrontContext
{
    public static function data(): array
    {
        $customer = BuyerAuth::current();
        return ['categories' => MockData::categories(), 'customer' => $customer,
            'bagCount' => ShoppingCart::count($customer)];
    }
}
