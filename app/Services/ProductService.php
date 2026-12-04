<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\{CategoryModel, ProductModel};
use DomainException;

final class ProductService
{
    private const ACTIVE_BLOCK_REASONS = [
        'active_flash_sale' => 'Đang gắn với đợt Flash Sale đang hoạt động.',
        'active_bom' => 'Đang dùng trong cấu hình PC ráp sẵn đang bán (hãy thay linh kiện trong cấu hình trước).',
    ];

    private const HISTORY_REASONS = [
        'receipt' => 'Đã lập phiếu nhập/xuất kho.',
        'serial' => 'Đã có mã serial trong kho.',
        'ended_flash_sale' => 'Từng gắn với đợt Flash Sale đã kết thúc.',
        'inactive_bom' => 'Từng nằm trong cấu hình PC đã ẩn hoặc đã xóa.',
    ];

    /**
     * Authoritative removal decision shared by admin listing and POST remove().
     *
     * @param array<int|string> $variantIds All SKU IDs (active and inactive) belonging to the product
     * @param array<int, array<string, mixed>> $deps Output of ProductModel::removalDependenciesForVariants()
     * @return array{action: 'hide'|'hidden'|'soft_delete'|'delete'|'blocked', reasons: string[], history_reasons: string[], links: array<int, array{label: string, href: string}>, status_note: string}
     */
    public static function removalDecision(array $product, array $variantIds, array $deps): array
    {
        $flags = [];
        $activeBomParents = [];
        foreach ($variantIds as $vid) {
            $dep = $deps[(int) $vid] ?? [];
            foreach ($dep as $key => $val) {
                if ($key === 'active_bom_parents' && is_array($val)) {
                    $activeBomParents += $val;
                } elseif ($val) {
                    $flags[$key] = true;
                }
            }
        }

        if (!empty($flags['order'])) {
            return !empty($product['is_active'])
                ? ['action' => 'hide', 'reasons' => [], 'history_reasons' => [], 'links' => [], 'status_note' => 'Đã có trong đơn']
                : ['action' => 'hidden', 'reasons' => [], 'history_reasons' => [], 'links' => [], 'status_note' => 'Đã ẩn (đã có trong đơn)'];
        }

        $reasons = [];
        $links = [];
        if (!empty($flags['active_flash_sale'])) {
            $reasons[] = self::ACTIVE_BLOCK_REASONS['active_flash_sale'];
            $links[] = ['label' => 'Quản lý Flash Sale ›', 'href' => 'admin/promotions.php'];
        }
        if (!empty($flags['active_bom'])) {
            $reasons[] = self::ACTIVE_BLOCK_REASONS['active_bom'];
            foreach (array_slice(array_values($activeBomParents), 0, 5) as $parent) {
                $links[] = [
                    'label' => 'Cập nhật ' . $parent['name'] . ' ›',
                    'href' => 'admin/product-form.php?slug=' . rawurlencode($parent['slug']),
                ];
            }
        }
        if ($reasons) {
            return ['action' => 'blocked', 'reasons' => $reasons, 'history_reasons' => [], 'links' => $links, 'status_note' => ''];
        }

        $history = [];
        foreach (self::HISTORY_REASONS as $key => $text) {
            if (!empty($flags[$key])) {
                $history[] = $text;
            }
        }
        if ($history) {
            return [
                'action' => 'soft_delete',
                'reasons' => [],
                'history_reasons' => $history,
                'links' => [],
                'status_note' => 'Có lịch sử kho / khuyến mãi',
            ];
        }

        return ['action' => 'delete', 'reasons' => [], 'history_reasons' => [], 'links' => [], 'status_note' => ''];
    }

    public static function remove(int $id, string $intent, int $revision, int $actor = 0): string
    {
        $oldPhotos = [];
        $message = Database::transaction(static function () use ($id, $intent, $revision, $actor, &$oldPhotos): string {
            $product = ProductModel::lockProduct($id);
            if (!$product || $product['revision'] !== $revision) {
                throw new DomainException('Sản phẩm đã thay đổi. Hãy tải lại trang trước khi tiếp tục.');
            }
            $variantIds = ProductModel::lockProductVariantIds($id);
            $deps = ProductModel::removalDependenciesForVariants($variantIds);
            $decision = self::removalDecision($product, $variantIds, $deps);

            if ($decision['action'] === 'hide') {
                if ($intent !== 'hide') {
                    throw new DomainException('Sản phẩm đã có trong đơn nên không thể xóa; chỉ có thể ẩn để giữ lịch sử.');
                }
                ProductModel::hide($id);
                error_log(sprintf('[nhfnpC][product-remove] actor=%d id=%d slug=%s action=hide', $actor, $id, $product['slug']));
                return 'Đã ẩn sản phẩm và giữ lại lịch sử đơn hàng.';
            }

            if ($decision['action'] === 'hidden') {
                throw new DomainException('Sản phẩm đã ở trạng thái ẩn để giữ lịch sử đơn.');
            }

            if ($decision['action'] === 'blocked') {
                throw new DomainException('Không thể xóa sản phẩm: ' . implode(' ', $decision['reasons']));
            }

            if ($decision['action'] === 'soft_delete') {
                if ($intent !== 'soft_delete') {
                    throw new DomainException('Sản phẩm đã có lịch sử kho, serial hoặc khuyến mãi cũ; vui lòng xác nhận xóa mềm để bảo toàn lịch sử.');
                }
                ProductModel::deleteSoft($id, $variantIds);
                error_log(sprintf('[nhfnpC][product-remove] actor=%d id=%d slug=%s action=soft_delete', $actor, $id, $product['slug']));
                return 'Đã xóa mềm sản phẩm và bảo toàn SKU, tồn kho, serial cùng lịch sử liên quan.';
            }

            if ($intent !== 'delete') {
                throw new DomainException('Yêu cầu thao tác không hợp lệ. Vui lòng tải lại trang.');
            }

            $oldPhotos = array_column(
                Database::fetchAll(
                    'SELECT image_url FROM product_images WHERE product_id = ?
                     UNION
                     SELECT image_url FROM product_variants WHERE product_id = ? AND image_url IS NOT NULL',
                    [$id, $id]
                ),
                'image_url'
            );
            ProductModel::deleteHard($id);
            error_log(sprintf('[nhfnpC][product-remove] actor=%d id=%d slug=%s action=hard_delete', $actor, $id, $product['slug']));
            return 'Đã xóa vĩnh viễn sản phẩm.';
        });
        if ($oldPhotos) {
            ProductPhotos::discardUnused($oldPhotos);
        }
        return $message;
    }

    public static function save(array $form, array $files, int $actor, ?int $id): void
    {
        $photos = new ProductPhotos();
        $oldPhotos = [];
        try {
            Database::transaction(static function () use ($form, $files, $actor, $id, $photos, &$oldPhotos): void {
                $old = null;
                if ($id !== null) {
                    $old = ProductModel::lockProduct($id);
                    if (!$old || $old['revision'] !== (int) ($form['revision'] ?? -1)) {
                        throw new DomainException('Sản phẩm đã thay đổi. Hãy tải lại trang trước khi tiếp tục.');
                    }
                }
                $basic = self::basic($form, $old ?? [], $id, $actor);
                $editor = json_decode(self::string($form['editor'] ?? ''), true);
                if (!is_array($editor) || !is_array($editor['specs'] ?? null)) {
                    throw new DomainException('Dữ liệu biểu mẫu không hợp lệ.');
                }

                $oldVariants = $id !== null
                    ? array_column(Database::fetchAll('SELECT * FROM product_variants WHERE product_id = ? ORDER BY id ASC FOR UPDATE', [$id]), null, 'id')
                    : [];
                $oldBomByVariant = ($id !== null && $oldVariants)
                    ? ProductModel::lockPrebuiltBomByVariantIds(array_keys($oldVariants))
                    : [];
                $oldAttrRows = $id !== null
                    ? Database::fetchAll('SELECT id, product_id, variant_id, attribute_id, value_text, value_number FROM product_attributes WHERE product_id = ? ORDER BY id ASC', [$id])
                    : [];
                $variantsInput = self::validateVariants($editor, $id, $oldVariants);
                $keptIds = array_values(array_filter(array_column($variantsInput, 'existing_id')));
                $removed = array_values(array_diff(array_keys($oldVariants), $keptIds));

                // Validate EAV before mutating tables; preserves undeclared/legacy & compatibility data
                $preparedAttrsByScope = self::prepareAttributes($editor['specs'] ?? [], $variantsInput, $basic, $old, $oldAttrRows);

                if ($removed) {
                    if (array_intersect($removed, array_keys(ProductModel::soldVariantIds()))) {
                        throw new DomainException('Cần giữ SKU đã có trong đơn hàng.');
                    }
                    if (ProductModel::hasRetailReferences($removed)) {
                        throw new DomainException('Cần giữ SKU đã lập phiếu nhập, có serial hoặc đã gắn với Flash Sale.');
                    }
                }
                $checkCompIds = $basic['product_type'] === 'component' ? $removed : array_keys($oldVariants);
                if ($checkCompIds && ProductModel::hasPrebuiltReferences($checkCompIds)) {
                    throw new DomainException('Linh kiện đang dùng trong cấu hình PC. Hãy thay linh kiện trong cấu hình trước.');
                }

                if ($old !== null && $old['product_type'] !== 'prebuilt_pc' && $basic['product_type'] === 'prebuilt_pc' && $keptIds) {
                    foreach ($keptIds as $keptId) {
                        if ((int) ($oldVariants[$keptId]['stock_quantity'] ?? 0) > 0) {
                            throw new DomainException('Không thể chuyển SKU đang có tồn kho trực tiếp sang PC ráp sẵn.');
                        }
                    }
                    if (ProductModel::hasRetailReferences($keptIds)) {
                        throw new DomainException('Không thể chuyển SKU đã có phiếu kho, serial hoặc Flash Sale sang PC ráp sẵn.');
                    }
                }

                $bomPlan = self::planBom($editor['variants'], $variantsInput, $basic, $old, $oldVariants, $oldBomByVariant);

                $oldImageRows = $id !== null
                    ? array_column(Database::fetchAll('SELECT * FROM product_images WHERE product_id = ?', [$id]), null, 'id')
                    : [];
                $oldPhotos = array_column($oldImageRows, 'image_url');
                $uploads = $photos->upload($files);

                // Persist product row
                if ($id === null) {
                    Database::execute(
                        'INSERT INTO products (category_id, brand_id, product_type, name, slug, short_description, description, warranty_months, has_serial, created_by, is_featured, is_active)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                        [
                            $basic['category_id'], $basic['brand_id'], $basic['product_type'], $basic['name'],
                            $basic['slug'], $basic['short_description'], $basic['description'],
                            $basic['warranty_months'], $basic['has_serial'], $basic['created_by'],
                            $basic['is_featured'], $basic['is_active'],
                        ]
                    );
                    $id = Database::lastInsertId();
                } else {
                    $updated = Database::execute(
                        'UPDATE products SET category_id = ?, brand_id = ?, product_type = ?, name = ?, slug = ?, short_description = ?, description = ?, warranty_months = ?, has_serial = ?, is_featured = ?, is_active = ?, revision = revision + 1, updated_at = NOW()
                         WHERE id = ? AND revision = ?',
                        [
                            $basic['category_id'], $basic['brand_id'], $basic['product_type'], $basic['name'],
                            $basic['slug'], $basic['short_description'], $basic['description'],
                            $basic['warranty_months'], $basic['has_serial'], $basic['is_featured'],
                            $basic['is_active'], $id, $old['revision'],
                        ]
                    );
                    if ($updated !== 1) {
                        throw new DomainException('Sản phẩm đã thay đổi. Hãy tải lại trang trước khi tiếp tục.');
                    }
                }
                $basic['id'] = $id;

                // Clear dependent rows for removed variants first (respects composite FKs without purging retained EAV)
                Database::execute('DELETE FROM product_images WHERE product_id = ?', [$id]);
                if ($basic['product_type'] !== 'prebuilt_pc' && $oldVariants) {
                    $inOld = implode(',', array_fill(0, count($oldVariants), '?'));
                    Database::execute("DELETE FROM pc_prebuilt_items WHERE prebuilt_variant_id IN ({$inOld})", array_keys($oldVariants));
                } elseif ($removed) {
                    $inRemBom = implode(',', array_fill(0, count($removed), '?'));
                    Database::execute("DELETE FROM pc_prebuilt_items WHERE prebuilt_variant_id IN ({$inRemBom})", $removed);
                }
                if ($removed) {
                    $inRem = implode(',', array_fill(0, count($removed), '?'));
                    Database::execute("DELETE FROM product_attributes WHERE product_id = ? AND variant_id IN ({$inRem})", array_merge([$id], $removed));
                    Database::execute("DELETE FROM pc_build_items WHERE variant_id IN ({$inRem})", $removed);
                    Database::execute("DELETE FROM product_variants WHERE id IN ({$inRem})", $removed);
                }

                // Resolve image list and cover URL first
                $images = self::prepareImages($editor, $uploads, $oldImageRows, $id);
                $coverUrl = '';
                foreach ($images as $img) {
                    if ($img['is_thumbnail']) $coverUrl = $img['image_url'];
                }
                $availableUrls = array_column($images, 'image_url');

                // Upsert variants
                $savedVariants = [];
                foreach ($variantsInput as $key => $v) {
                    $imgUrl = ($v['is_default'] || !in_array($v['image_url'], $availableUrls, true)) ? $coverUrl : $v['image_url'];
                    if ($v['existing_id']) {
                        $stockSql = $basic['product_type'] === 'prebuilt_pc' ? ', stock_quantity = 0' : '';
                        Database::execute(
                            "UPDATE product_variants SET sku = ?, variant_name = ?, price = ?, sale_price = ?{$stockSql}, image_url = ?, is_default = ?, updated_at = NOW() WHERE id = ?",
                            [$v['sku'], $v['variant_name'], $v['price'], $v['sale_price'], $imgUrl, $v['is_default'], $v['existing_id']]
                        );
                        $vid = $v['existing_id'];
                    } else {
                        Database::execute(
                            'INSERT INTO product_variants (product_id, sku, variant_name, price, sale_price, cost_price, stock_quantity, image_url, is_default, is_active)
                             VALUES (?, ?, ?, ?, ?, 0, 0, ?, ?, 1)',
                            [$id, $v['sku'], $v['variant_name'], $v['price'], $v['sale_price'], $imgUrl, $v['is_default']]
                        );
                        $vid = Database::lastInsertId();
                    }
                    $savedVariants[$key] = $v + ['id' => $vid, 'image_url' => $imgUrl];
                }

                $validVariantIds = array_column($savedVariants, 'id');
                foreach ($images as $img) {
                    $vid = in_array($img['variant_id'], $validVariantIds, true) ? $img['variant_id'] : null;
                    Database::execute(
                        'INSERT INTO product_images (product_id, variant_id, image_url, is_thumbnail, sort_order) VALUES (?, ?, ?, ?, ?)',
                        [$id, $vid, $img['image_url'], $img['is_thumbnail'], $img['sort_order']]
                    );
                }

                self::syncAttributes($id, $preparedAttrsByScope, $savedVariants);

                foreach ($bomPlan as $key => $plan) {
                    if ($plan['mode'] === 'preserve') {
                        continue;
                    }
                    $pvid = (int) $savedVariants[$key]['id'];
                    if (!empty($savedVariants[$key]['existing_id'])) {
                        Database::execute('DELETE FROM pc_prebuilt_items WHERE prebuilt_variant_id = ?', [$pvid]);
                    }
                    foreach ($plan['items'] as $bom) {
                        Database::execute(
                            'INSERT INTO pc_prebuilt_items (prebuilt_variant_id, component_variant_id, slot_type, quantity, sort_order) VALUES (?, ?, ?, ?, ?)',
                            [$pvid, $bom['component_variant_id'], $bom['slot_type'], $bom['quantity'], $bom['sort_order']]
                        );
                    }
                }
            });
        } catch (\Throwable $error) {
            $photos->rollback();
            throw $error;
        }
        ProductPhotos::discardUnused($oldPhotos);
    }

    private static function string(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }

    private static function basic(array $f, array $old, ?int $id, int $actor): array
    {
        $name = self::string($f['name'] ?? '');
        $slug = self::string($f['slug'] ?? '');
        $type = self::string($f['product_type'] ?? '');
        $category = filter_var($f['category_id'] ?? null, FILTER_VALIDATE_INT);
        $brand = filter_var($f['brand_id'] ?? null, FILTER_VALIDATE_INT);
        $months = filter_var($f['warranty_months'] ?? null, FILTER_VALIDATE_INT);
        $categories = CategoryModel::all();
        $allCategories = CategoryModel::allIncludingInactive();
        if (!$name || mb_strlen($name) > 255 || strlen($slug) > 280 || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug)) {
            throw new DomainException('Kiểm tra tên và đường dẫn sản phẩm.');
        }
        if (ProductModel::slugExists($slug, $id)) {
            throw new DomainException('Đường dẫn đã thuộc về sản phẩm khác.');
        }
        $categoryAllowed = in_array($category, array_column($categories, 'id'), true)
            || ($old !== [] && (int) ($old['category_id'] ?? 0) === $category && !empty(CategoryModel::allowedProductTypesFor($category, $allCategories)));
        if (!isset(ProductEditor::TYPES[$type]) || !in_array($brand, array_column(CategoryModel::brands(), 'id'), true)
            || !$categoryAllowed || in_array($category, array_column($allCategories, 'parent_id'), true)
            || $months === false || $months < 0 || $months > 65535) {
            throw new DomainException('Kiểm tra phân loại, thương hiệu và tháng bảo hành.');
        }
        $allowedTypes = CategoryModel::allowedProductTypesFor($category, $allCategories);
        if (!in_array($type, $allowedTypes, true)) {
            throw new DomainException('Loại sản phẩm không phù hợp với danh mục đã chọn.');
        }
        return [
            'name' => $name, 'slug' => $slug, 'category_id' => $category, 'brand_id' => $brand, 'product_type' => $type,
            'description' => self::string($f['description'] ?? ''), 'short_description' => self::string($f['short_description'] ?? ''),
            'warranty_months' => $type === 'prebuilt_pc' ? 0 : $months,
            'has_serial' => (int) ($type !== 'prebuilt_pc' && isset($f['has_serial'])),
            'is_featured' => (int) isset($f['is_featured']),
            'is_active' => (int) isset($f['is_active']),
            'created_by' => $old['created_by'] ?? $actor,
        ];
    }

    private static function validateVariants(array $editor, ?int $productId, array $oldVariants): array
    {
        $rows = $editor['variants'] ?? null;
        if (!is_array($rows) || !$rows) throw new DomainException('Sản phẩm cần ít nhất một SKU.');
        $used = [];
        $variants = [];
        foreach ($rows as $key => $v) {
            if (!is_array($v) || !preg_match('/^([vn])([1-9]\d*)$/D', (string) $key, $match)) {
                throw new DomainException('Dòng SKU không hợp lệ.');
            }
            $prior = $match[1] === 'v' ? ($oldVariants[(int) $match[2]] ?? null) : [];
            $sku = self::string($v['sku'] ?? '');
            $name = self::string($v['variant_name'] ?? '');
            if ($prior === null || !$sku || mb_strlen($sku) > 80 || !$name || mb_strlen($name) > 150) {
                throw new DomainException('Nhập mã và tên cho từng biến thể.');
            }
            $lower = mb_strtolower($sku);
            if (isset($used[$lower]) || ProductModel::skuExistsElsewhere($sku, $productId)) {
                throw new DomainException('Mã SKU bị trùng: ' . $sku);
            }
            $used[$lower] = true;
            $price = self::money($v['price'] ?? null);
            $sale = ($v['sale_price'] ?? '') === '' ? null : self::money($v['sale_price']);
            if ($sale !== null && $sale > $price) {
                throw new DomainException('Giá ưu đãi phải nhỏ hơn hoặc bằng giá niêm yết.');
            }
            $variants[$key] = [
                'existing_id' => $prior['id'] ?? null,
                'sku' => $sku, 'variant_name' => $name, 'price' => $price, 'sale_price' => $sale,
                'is_default' => (int) ($key === ($editor['default'] ?? '')),
                'image_url' => $prior['image_url'] ?? null,
            ];
        }
        if (array_sum(array_column($variants, 'is_default')) !== 1) {
            throw new DomainException('Chọn một SKU mặc định.');
        }
        return $variants;
    }

    private static function money(mixed $value): int|float
    {
        if (!is_scalar($value) || !preg_match('/^\d{1,13}(?:\.\d{1,2})?$/D', (string) $value)) {
            throw new DomainException('Giá sản phẩm không hợp lệ.');
        }
        return $value + 0;
    }

    private static function prepareAttributes(array $specs, array $variants, array $product, ?array $old, array $oldAttrRows): array
    {
        $policy = CategoryModel::categoryAttributes($product['category_id']);
        $definitions = array_column(CategoryModel::attributes(), null, 'id');
        $categoryChanged = $old !== null && (int) $old['category_id'] !== (int) $product['category_id'];

        $existingByScope = ['common' => []];
        $existingToScope = [];
        foreach ($variants as $key => $v) {
            if (!empty($v['existing_id'])) {
                $existingToScope[(int) $v['existing_id']] = $key;
            }
        }
        foreach ($oldAttrRows as $row) {
            $vid = $row['variant_id'] === null ? null : (int) $row['variant_id'];
            $scope = $vid === null ? 'common' : ($existingToScope[$vid] ?? null);
            if ($scope === null) {
                continue; // Removed SKU: dropped cleanly before deleting product_variants
            }
            $existingByScope[$scope][(int) $row['attribute_id']][] = $row;
        }

        $scopes = ['common' => ['sku' => '']] + $variants;
        $byScope = [];
        $commonPresent = [];

        foreach ($scopes as $scope => $v) {
            $submittedRaw = $specs[$scope] ?? [];
            if (!is_array($submittedRaw)) {
                throw new DomainException('Thông số sản phẩm không hợp lệ.');
            }
            $submitted = [];
            foreach ($submittedRaw as $rawId => $vals) {
                $aid = filter_var($rawId, FILTER_VALIDATE_INT);
                if ($aid === false || !isset($definitions[$aid])) {
                    throw new DomainException('Thông số sản phẩm không hợp lệ.');
                }
                if (!is_array($vals)) {
                    throw new DomainException('Thông số sản phẩm không hợp lệ.');
                }
                $submitted[$aid] = $vals;
            }

            $existingScope = $existingByScope[$scope] ?? [];
            $candidateIds = array_values(array_unique(array_merge(
                array_keys($policy),
                array_keys($submitted),
                array_keys($existingScope)
            )));

            $byScope[$scope] = [];
            foreach ($candidateIds as $attrId) {
                $def = $definitions[$attrId] ?? null;
                if (!$def) {
                    continue;
                }
                $isDeclared = isset($policy[$attrId]);
                $isRequired = $isDeclared && !empty($policy[$attrId]['is_required']);
                $wasSubmitted = array_key_exists($attrId, $submitted);
                $priorRows = $existingScope[$attrId] ?? [];

                $normalized = [];
                if ($wasSubmitted) {
                    $normalized = self::normalizeAttributeValues($submitted[$attrId], $def, $attrId);
                } elseif (!$isDeclared && $priorRows) {
                    $preserve = !$categoryChanged || !empty($def['is_compatibility_key']);
                    if ($preserve) {
                        foreach ($priorRows as $pr) {
                            $vt = (string) $pr['value_text'];
                            $vn = $pr['value_number'] === null ? null : ((float) $pr['value_number']);
                            $normalized[$vt] = ['attribute_id' => $attrId, 'value_text' => $vt, 'value_number' => $vn];
                        }
                    }
                }

                if ($scope === 'common') {
                    $commonPresent[$attrId] = !empty($normalized);
                } elseif ($isRequired && !$normalized && empty($commonPresent[$attrId])) {
                    throw new DomainException('Thiếu thông số ' . $def['name'] . ' cho SKU ' . $v['sku'] . '.');
                }

                if ($normalized) {
                    array_push($byScope[$scope], ...array_values($normalized));
                }
            }
        }
        return $byScope;
    }

    private static function normalizeAttributeValues(array $values, array $def, int $attrId): array
    {
        $normalized = [];
        foreach ($values as $value) {
            $value = self::string($value);
            if ($value === '') {
                continue;
            }
            if (mb_strlen($value) > 191) {
                throw new DomainException('Kiểm tra giá trị ' . $def['name'] . '.');
            }
            $number = null;
            if ($def['data_type'] === 'number') {
                if (!preg_match('/^-?\d{1,10}(?:\.\d{1,2})?$/D', $value)) {
                    throw new DomainException('Nhập số hợp lệ cho ' . $def['name'] . '.');
                }
                $number = $value + 0;
                $value = (string) $number;
            }
            $normalized[$value] = ['attribute_id' => $attrId, 'value_text' => $value, 'value_number' => $number];
        }
        if (!$def['is_multi_value'] && count($normalized) > 1) {
            throw new DomainException($def['name'] . ' chỉ nhận một giá trị.');
        }
        return $normalized;
    }

    private static function syncAttributes(int $productId, array $preparedByScope, array $savedVariants): void
    {
        $desired = [];
        foreach ($preparedByScope as $scope => $attrs) {
            $vid = $scope === 'common' ? null : (int) $savedVariants[$scope]['id'];
            foreach ($attrs as $attr) {
                $tuple = ($vid ?? 0) . ':' . $attr['attribute_id'] . ':' . $attr['value_text'];
                $desired[$tuple] = $attr + ['variant_id' => $vid];
            }
        }

        $current = [];
        $rows = Database::fetchAll(
            'SELECT id, variant_id, attribute_id, value_text, value_number FROM product_attributes WHERE product_id = ?',
            [$productId]
        );
        foreach ($rows as $row) {
            $vid = $row['variant_id'] === null ? 0 : (int) $row['variant_id'];
            $tuple = $vid . ':' . (int) $row['attribute_id'] . ':' . (string) $row['value_text'];
            $current[$tuple] = $row;
        }

        $deleteIds = [];
        foreach ($current as $tuple => $row) {
            if (!isset($desired[$tuple])) {
                $deleteIds[] = (int) $row['id'];
            }
        }
        if ($deleteIds) {
            $in = implode(',', array_fill(0, count($deleteIds), '?'));
            Database::execute("DELETE FROM product_attributes WHERE id IN ({$in})", $deleteIds);
        }

        foreach ($desired as $tuple => $attr) {
            if (isset($current[$tuple])) {
                $oldNum = $current[$tuple]['value_number'] === null ? null : (float) $current[$tuple]['value_number'];
                $newNum = $attr['value_number'] === null ? null : (float) $attr['value_number'];
                if ($oldNum !== $newNum) {
                    Database::execute('UPDATE product_attributes SET value_number = ? WHERE id = ?', [$attr['value_number'], (int) $current[$tuple]['id']]);
                }
                continue;
            }
            Database::execute(
                'INSERT INTO product_attributes (product_id, variant_id, attribute_id, value_text, value_number) VALUES (?, ?, ?, ?, ?)',
                [$productId, $attr['variant_id'], $attr['attribute_id'], $attr['value_text'], $attr['value_number']]
            );
        }
    }

    /**
     * Plan per-variant BOM mutations before touching DB:
     * - New product / new SKU / conversion to prebuilt_pc / changed legacy SKU -> strict non-empty active component BOM required.
     * - Existing prebuilt SKU with prior non-empty BOM -> reject clearing; preserve intact BOM if unchanged; strictly validate if changed.
     * - Existing prebuilt SKU with legacy missing BOM keeping legacy SKU -> allow keeping empty BOM, or strictly validate if populated.
     *
     * @return array<string, array{mode: 'preserve'|'replace', items: array<int, array<string, mixed>>}>
     */
    private static function planBom(
        array $input,
        array $variants,
        array $basic,
        ?array $old,
        array $oldVariants,
        array $oldBomByVariant
    ): array {
        if ($basic['product_type'] !== 'prebuilt_pc') {
            return [];
        }

        $wasPrebuilt = $old !== null && ($old['product_type'] ?? '') === 'prebuilt_pc';
        $oldProductId = (int) ($old['id'] ?? 0);

        $rows = Database::fetchAll(
            'SELECT pv.id, pv.product_id, pv.is_active AS variant_active,
                    p.product_type, p.category_id, p.is_active AS product_active, p.deleted_at,
                    c.component_slot
             FROM product_variants pv
             JOIN products p ON p.id = pv.product_id
             LEFT JOIN categories c ON c.id = p.category_id'
        );
        $parts = array_column($rows, null, 'id');

        $planned = [];
        foreach ($variants as $key => $v) {
            $existingId = $v['existing_id'] !== null ? (int) $v['existing_id'] : null;
            $oldVariant = $existingId !== null ? ($oldVariants[$existingId] ?? null) : null;
            $oldLines = $existingId !== null ? ($oldBomByVariant[$existingId] ?? []) : [];
            $hadNonEmptyBom = $oldLines !== [];
            $rawLines = $input[$key]['components'] ?? [];
            if (!is_array($rawLines)) {
                throw new DomainException('Dữ liệu cấu hình BOM không hợp lệ.');
            }
            $skuChanged = $oldVariant !== null && $v['sku'] !== (string) $oldVariant['sku'];
            $requiresBom = !$wasPrebuilt || $existingId === null || $skuChanged;

            if (!$rawLines) {
                if ($requiresBom) {
                    throw new DomainException('Mỗi SKU PC ráp sẵn mới hoặc mới chuyển đổi cần có linh kiện trong BOM.');
                }
                if ($hadNonEmptyBom) {
                    throw new DomainException('Không thể xóa hết linh kiện khỏi cấu hình BOM đã có của SKU ' . $v['sku'] . '.');
                }
                $planned[$key] = ['mode' => 'preserve', 'items' => []];
                continue;
            }

            $parsed = [];
            $used = [];
            foreach ($rawLines as $line) {
                if (!is_array($line)) {
                    throw new DomainException('Kiểm tra SKU linh kiện, số lượng và các dòng trùng trong BOM.');
                }
                $partId = filter_var($line['component_variant_id'] ?? null, FILTER_VALIDATE_INT);
                $qty = filter_var($line['quantity'] ?? null, FILTER_VALIDATE_INT);
                if (!$partId || !$qty || $qty < 1 || $qty > 2147483647 || isset($used[$partId])) {
                    throw new DomainException('Kiểm tra SKU linh kiện, số lượng và các dòng trùng trong BOM.');
                }
                $used[$partId] = true;
                $parsed[] = ['component_variant_id' => $partId, 'quantity' => $qty];
            }

            if (!$requiresBom && $hadNonEmptyBom && self::sameBomLines($oldLines, $parsed)) {
                if (!empty($basic['is_active']) && ($oldVariant === null || !empty($oldVariant['is_active']))) {
                    foreach ($parsed as $entry) {
                        $part = $parts[$entry['component_variant_id']] ?? null;
                        if (!$part || $part['deleted_at'] !== null) {
                            throw new DomainException('Không thể bật hiển thị PC ráp sẵn khi cấu hình BOM vẫn còn linh kiện đã xóa. Hãy thay linh kiện khác trước khi mở bán lại.');
                        }
                    }
                }
                $planned[$key] = ['mode' => 'preserve', 'items' => []];
                continue;
            }

            $items = [];
            foreach ($parsed as $idx => $entry) {
                $partId = $entry['component_variant_id'];
                $part = $parts[$partId] ?? null;
                if (
                    !$part
                    || ($oldProductId > 0 && (int) $part['product_id'] === $oldProductId)
                    || $part['product_type'] !== 'component'
                    || $part['deleted_at'] !== null
                    || empty($part['product_active'])
                    || empty($part['variant_active'])
                ) {
                    throw new DomainException('Kiểm tra SKU linh kiện đang bán, số lượng và các dòng trùng trong BOM.');
                }
                $slot = $part['component_slot'] ?? 'other';
                $items[] = [
                    'component_variant_id' => $partId,
                    'slot_type' => isset(PcBuilds::SLOTS[$slot]) ? $slot : 'other',
                    'quantity' => $entry['quantity'],
                    'sort_order' => $idx + 1,
                ];
            }
            $planned[$key] = ['mode' => 'replace', 'items' => $items];
        }
        return $planned;
    }

    private static function sameBomLines(array $oldLines, array $parsedLines): bool
    {
        if (count($oldLines) !== count($parsedLines)) {
            return false;
        }
        $oldMap = [];
        foreach ($oldLines as $line) {
            $oldMap[(int) $line['component_variant_id']] = (int) $line['quantity'];
        }
        $newMap = [];
        foreach ($parsedLines as $line) {
            $newMap[(int) $line['component_variant_id']] = (int) $line['quantity'];
        }
        ksort($oldMap);
        ksort($newMap);
        return $oldMap === $newMap;
    }

    private static function prepareImages(array $editor, array $uploads, array $oldImages, int $productId): array
    {
        $keys = $editor['images'] ?? [];
        $cover = $editor['thumbnail'] ?? '';
        if (!is_array($keys) || !is_string($cover) || !in_array($cover, $keys, true)) {
            throw new DomainException('Chọn ít nhất một ảnh và đánh dấu ảnh đại diện.');
        }
        $images = [];
        foreach ($keys as $key) {
            if (!is_string($key) || isset($images[$key])) throw new DomainException('Danh sách ảnh không hợp lệ.');
            $row = preg_match('/^i(\d+)$/D', $key, $m) ? ($oldImages[(int) $m[1]] ?? null) : null;
            if (!$row && !isset($uploads[$key])) throw new DomainException('Ảnh được chọn không thuộc sản phẩm hoặc chưa tải lên.');
            $images[$key] = [
                'product_id' => $productId,
                'image_url' => $row ? $row['image_url'] : $uploads[$key],
                'variant_id' => $row ? ($row['variant_id'] === null ? null : (int) $row['variant_id']) : null,
                'sort_order' => count($images) + 1,
                'is_thumbnail' => (int) ($key === $cover),
            ];
        }
        if (array_diff_key($uploads, $images)) {
            throw new DomainException('Ảnh tải lên không khớp danh sách đã chọn.');
        }
        return $images;
    }
}
