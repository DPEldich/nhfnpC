<?php
declare(strict_types=1);
namespace App\Controllers\Admin;

use App\Core\{Csrf, Request, Response, View};
use App\Models\{ProductModel, PromotionModel};
use App\Services\{AdminAccess, RetailPromotion, RetailStock};
use DomainException;

final class PromotionController
{
    public function index(): void
    {
        $page = AdminAccess::page('promotions');
        $error = '';
        if (Request::method() === 'POST') {
            try {
                if (!Csrf::verify()) throw new DomainException('Phiên làm việc đã hết hạn.');
                RetailPromotion::create($_POST, $page['user']['id']);
                Response::redirect('admin/promotions.php?saved=1', 303);
            } catch (DomainException $e) {
                $error = $e->getMessage();
            }
        }
        View::render('admin/promotions', $page + ['error' => $error, 'catalog' => RetailStock::catalog(),
            'skus' => array_column(ProductModel::variantsAll(), 'sku', 'id'),
            'campaigns' => PromotionModel::allFlashSales(), 'items' => PromotionModel::allFlashSaleItems(), 'promos' => PromotionModel::allPromotions(),
            'pageStyles' => ['css/retail.css'], 'pageScripts' => ['js/admin/inventory.js', 'js/admin/promotions.js']], 'admin');
    }
}
