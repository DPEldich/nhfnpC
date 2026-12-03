<?php
declare(strict_types=1);

namespace App\Controllers\Storefront;

use App\Core\Request;
use App\Core\View;
use App\Services\BuyerAuth;
use App\Services\PcBuilds;
use App\Services\ShoppingCart;

final class BuildQuoteController
{
    public function show(): void
    {
        $buildId = $this->parseBuildId(Request::get('build'));
        $next = $buildId !== null ? 'build-quote.php?build=' . $buildId : 'build-pc.php';
        $buyer = BuyerAuth::requireBuyer($next);
        $quote = $buildId !== null ? PcBuilds::quote($buildId, (int) $buyer['id']) : null;
        if (!$quote) {
            http_response_code(404);
        }

        View::render('storefront/build_quote', [
            'pageTitle' => 'Báo giá cấu hình PC — nhfnpC',
            'quote' => $quote,
            'bagCount' => ShoppingCart::count($buyer),
            'pageScripts' => ['storefront/build-quote.js'],
        ], 'checkout');
    }

    private function parseBuildId(mixed $raw): ?int
    {
        if (!is_string($raw) || preg_match('/^[1-9][0-9]*$/D', $raw) !== 1) {
            return null;
        }
        $id = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id === false ? null : $id;
    }
}
