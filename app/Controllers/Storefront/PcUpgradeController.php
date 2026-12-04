<?php
declare(strict_types=1);

namespace App\Controllers\Storefront;

use App\Core\{Csrf, Request, Response, View};
use App\Services\{BuyerAuth, PcUpgradeCatalog, PcUpgradeService, StorefrontContext};

final class PcUpgradeController
{
    public function index(): void
    {
        header('Vary: Accept');
        $code = $this->resolveCode();
        $itemId = $this->resolveItemId();
        $isPost = Request::method() === 'POST';
        $rawParams = $isPost ? $_POST : $_GET;
        $queryState = PcUpgradeService::parseQueryState($rawParams);
        $canonicalPath = $this->buildCanonicalPath($code, $itemId, $queryState, true);

        $buyer = BuyerAuth::requireBuyer($canonicalPath);

        if ($isPost) {
            $this->handlePost($buyer, $code, $itemId, $queryState, $canonicalPath);
            return;
        }

        if ($code === '') {
            $eligibleOrders = PcUpgradeCatalog::eligibleOrdersForBuyer((int) $buyer['id']);
            View::render('storefront/pc_upgrade', [
                'pageTitle' => 'Trợ lý nâng cấp PC — nhfnpC',
                'mode' => 'picker',
                'eligibleOrders' => $eligibleOrders,
                'preview' => null,
                'stale' => false,
                'staleReasons' => [],
                'errors' => [],
                'canonicalPath' => 'pc-upgrade.php',
                'pageStyles' => ['css/pc-upgrade.css'],
                'pageScripts' => ['storefront/pc-upgrade.js'],
            ] + StorefrontContext::data());
            return;
        }

        $this->showPreview($buyer, $code, $itemId, $queryState);
    }

    private function showPreview(array $buyer, string $code, int $itemId, array $queryState): void
    {
        $preview = PcUpgradeService::preview($buyer, $code, $itemId, $queryState);
        $effectiveItemId = (int) ($preview['machine']['order_item_id'] ?? $itemId);
        $canonicalPath = $this->buildCanonicalPath($code, $effectiveItemId, $queryState);
        if (!$this->guardNonOkContext($preview, [], $canonicalPath)) {
            return;
        }

        if (Request::isAjax()) {
            $html = View::fragment('pc_upgrade_results', [
                'preview' => $preview,
                'stale' => false,
                'staleReasons' => [],
                'errors' => [],
                'canonicalPath' => $canonicalPath,
            ]);
            Response::ok([
                'html' => $html,
                'status' => $preview['status'] ?? $preview['context_status'],
                'canonicalUrl' => url($canonicalPath),
                'previewToken' => $preview['token'] ?? '',
            ]);
        }

        $this->renderAdvisor($preview, false, [], [], $canonicalPath);
    }

    private function handlePost(array $buyer, string $code, int $itemId, array $queryState, string $canonicalPath): void
    {
        if (!Csrf::verify()) {
            if (Request::isAjax()) {
                Response::error('Phiên đã hết hạn. Hãy tải lại trang.', 403);
            }
            http_response_code(403);
            $preview = $code !== '' ? PcUpgradeService::preview($buyer, $code, $itemId, $queryState) : null;
            $this->renderAdvisor($preview, false, [], ['Phiên đã hết hạn. Hãy tải lại trang và thử xác nhận lại.'], $canonicalPath);
            return;
        }

        $result = PcUpgradeService::confirm($buyer, $code, $itemId, $_POST);
        if (!empty($result['ok'])) {
            if (Request::isAjax()) {
                Response::ok(['redirect' => url('cart.php')], 'Đã thêm linh kiện nâng cấp vào giỏ hàng.');
            }
            Response::redirect('cart.php', 303);
        }

        $preview = $result['analysis'] ?? null;
        $stale = (bool) ($result['stale'] ?? false);
        $staleReasons = $result['stale_reasons'] ?? [];
        $errors = $result['errors'] ?? [];
        $effectiveItemId = (int) ($preview['machine']['order_item_id'] ?? $itemId);
        $canonicalPath = $this->buildCanonicalPath($code, $effectiveItemId, $queryState);

        if (!$this->guardNonOkContext($preview, $errors, $canonicalPath)) {
            return;
        }

        if (Request::isAjax()) {
            $html = View::fragment('pc_upgrade_results', compact('preview', 'stale', 'staleReasons', 'errors', 'canonicalPath'));
            $msg = $errors[0] ?? ($staleReasons[0] ?? 'Không thể thêm linh kiện vào giỏ hàng.');
            Response::json(false, [
                'html' => $html,
                'stale' => $stale,
                'canonicalUrl' => url($canonicalPath),
                'previewToken' => $preview['token'] ?? '',
            ], $msg, 422);
        }

        http_response_code(422);
        $this->renderAdvisor($preview, $stale, $staleReasons, $errors, $canonicalPath);
    }

    private function guardNonOkContext(?array $preview, array $errors, string $canonicalPath): bool
    {
        $contextStatus = (string) ($preview['context_status'] ?? 'not_found');
        if ($contextStatus === 'ok') {
            return true;
        }

        $isIneligible = $contextStatus === 'ineligible';
        if (Request::isAjax()) {
            if ($isIneligible) {
                $reason = is_string($preview['reason'] ?? null) && $preview['reason'] !== ''
                    ? $preview['reason']
                    : 'Đơn hàng chưa đủ điều kiện nâng cấp.';
                Response::error($reason, 422);
            }
            Response::error('Không tìm thấy đơn hàng hoặc cấu hình máy.', 404);
        }

        http_response_code($isIneligible ? 422 : 404);
        $this->renderAdvisor($preview, false, [], $errors, $canonicalPath);
        return false;
    }

    private function renderAdvisor(?array $preview, bool $stale, array $staleReasons, array $errors, string $canonicalPath): void
    {
        $orderCode = (string) ($preview['order']['order_code'] ?? '');
        $title = $orderCode !== '' ? ('Nâng cấp PC ' . $orderCode . ' — nhfnpC') : 'Trợ lý nâng cấp PC — nhfnpC';
        View::render('storefront/pc_upgrade', [
            'pageTitle' => $title,
            'mode' => 'advisor',
            'eligibleOrders' => [],
            'preview' => $preview,
            'stale' => $stale,
            'staleReasons' => $staleReasons,
            'errors' => $errors,
            'canonicalPath' => $canonicalPath,
            'pageStyles' => ['css/pc-upgrade.css'],
            'pageScripts' => ['storefront/pc-upgrade.js'],
        ] + StorefrontContext::data());
    }

    private function resolveCode(): string
    {
        $get = Request::get('code');
        $post = Request::method() === 'POST' ? Request::post('code') : null;
        if (is_string($get) && trim($get) !== '') {
            if (is_string($post) && trim($post) !== '' && trim($post) !== trim($get)) {
                return '';
            }
            return trim($get);
        }
        return is_string($post) ? trim($post) : '';
    }

    private function resolveItemId(): int
    {
        $parse = static function (mixed $raw): ?int {
            if ($raw === null) {
                return null;
            }
            if (!is_scalar($raw)) {
                return -1;
            }
            $s = trim((string) $raw);
            if ($s === '') {
                return null;
            }
            return preg_match('/^[1-9][0-9]*$/D', $s) === 1 ? (int) $s : -1;
        };
        $g = $parse(Request::get('item'));
        $p = Request::method() === 'POST' ? $parse(Request::post('item')) : null;
        if ($g === -1 || $p === -1 || ($g !== null && $p !== null && $g !== $p)) {
            return -1;
        }
        return $g ?? $p ?? 0;
    }

    private function buildCanonicalPath(string $code, int $itemId, array $queryState, bool $forAuthRedirect = false): string
    {
        if ($code === '' || preg_match('/^[A-Za-z0-9_-]{1,40}$/D', $code) !== 1) {
            return 'pc-upgrade.php';
        }
        $params = ['code' => $code];
        if ($itemId > 0) {
            $params['item'] = $itemId;
        }
        $params['need'] = $queryState['need'];
        if (!$forAuthRedirect || $queryState['budget_error'] === '') {
            $params['budget'] = $queryState['budget'];
        }
        if ($queryState['modified']) {
            $params['modified'] = 1;
        }
        return 'pc-upgrade.php?' . http_build_query($params);
    }
}
