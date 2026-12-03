<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\CategoryModel;

final class StorefrontContext
{
    public static function data(): array
    {
        $customer = BuyerAuth::current();
        return [
            'categories' => CategoryModel::tree(),
            'customer' => $customer,
            'bagCount' => ShoppingCart::count($customer),
        ];
    }
}
