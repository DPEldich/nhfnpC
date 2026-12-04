<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Csrf, Request, Response, View};
use App\Models\{CategoryModel, ProductModel};
use App\Services\{AdminAccess, ProductEditor, ProductService};
use DomainException;

final class ProductAdminController
{
    public function index(): void
    {
        $page = AdminAccess::page('products');
        $error = '';
        if (Request::method() === 'POST') {
            try {
                if (!Csrf::verify()) throw new DomainException('Phiên làm việc đã hết hạn. Vui lòng tải lại trang.');
                $_SESSION['product_notice'] = ProductService::remove(
                    Request::int('id', 0, 'post'),
                    Request::string('intent', '', 'post'),
                    Request::int('revision', -1, 'post'),
                    (int) $page['user']['id']
                );
                Response::redirect('admin/products.php', 303);
            } catch (DomainException $e) {
                http_response_code(Csrf::verify() ? 422 : 403);
                $error = $e->getMessage();
            }
        }
        $filters = [];
        foreach (['q', 'category', 'brand', 'type', 'status'] as $key) {
            $value = Request::get($key);
            $filters[$key] = is_string($value) ? trim($value) : '';
        }
        $notice = $_SESSION['product_notice'] ?? '';
        unset($_SESSION['product_notice']);
        View::render('admin/products_list', $page + ProductEditor::options() + compact('filters', 'error', 'notice') + [
            'rows' => ProductEditor::listing($filters),
            'pageStyles' => [$this->versionedAsset('css/admin-products.css')],
            'pageScripts' => [$this->versionedAsset('js/admin/products.js')],
        ], 'admin');
    }

    private function versionedAsset(string $relative): string
    {
        $mtime = @filemtime(APP_ROOT . '/assets/' . $relative);
        return $mtime !== false ? $relative . '?v=' . $mtime : $relative;
    }

    public function form(): void
    {
        $page = AdminAccess::page('products');
        $slug = Request::get('slug');
        $product = is_string($slug) ? ProductModel::findBySlug($slug) : null;
        if ($slug !== null && !$product) {
            if (Request::method() === 'POST') Response::error('Sản phẩm đã đổi đường dẫn hoặc đã bị xóa.', 404);
            http_response_code(404);
            View::render('admin/product_missing', $page, 'admin');
            return;
        }
        if (Request::method() === 'POST') {
            if (!Csrf::verify()) Response::error('Phiên làm việc đã hết hạn. Vui lòng tải lại trang.', 403);
            if (Request::int('id', 0, 'post') !== ($product['id'] ?? 0)) Response::error('Sản phẩm đã thay đổi.', 409);
            try {
                ProductService::save($_POST, $_FILES['photos'] ?? [], $page['user']['id'], $product['id'] ?? null);
            } catch (DomainException $e) {
                Response::error($e->getMessage(), 422);
            }
            $_SESSION['product_notice'] = $product ? 'Đã lưu thay đổi sản phẩm.' : 'Đã thêm sản phẩm.';
            Response::ok(['redirect' => url('admin/products.php')]);
        }
        $editorProduct = $product;
        if ($editorProduct !== null && !empty($editorProduct['images'])) {
            foreach ($editorProduct['images'] as $idx => $img) {
                $rawUrl = (string) ($img['image_url'] ?? '');
                $editorProduct['images'][$idx]['resolved_url'] = $rawUrl !== ''
                    ? (preg_match('~^(?:https?:)?//|^data:~i', $rawUrl) ? $rawUrl : asset($rawUrl))
                    : '';
            }
        }
        $allowedTypes = ProductEditor::allowedTypesByCategory();
        View::render('admin/product_form', $page + ProductEditor::options() + compact('product', 'allowedTypes') + [
            'editor' => [
                'product' => $editorProduct,
                'attributes' => array_column(CategoryModel::attributes(), null, 'id'),
                'byCategory' => ProductEditor::categoryAttributes(),
                'requiredByCategory' => ProductEditor::requiredAttributes(),
                'allowedTypes' => $allowedTypes,
                'typeLabels' => ProductEditor::TYPES,
                'parts' => ProductEditor::components($product),
                'base' => asset(''),
            ],
            'pageStyles' => [$this->versionedAsset('css/admin-products.css')],
            'pageScripts' => [$this->versionedAsset('js/core/api.js'), $this->versionedAsset('js/admin/product-form.js')],
        ], 'admin');
    }
}
