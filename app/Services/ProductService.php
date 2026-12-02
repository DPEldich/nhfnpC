<?php
declare(strict_types=1);

namespace App\Services;

use App\Data\{MockData, ProductCatalog};
use DomainException;

final class ProductService
{
    public static function remove(int $id, string $intent, int $revision): string
    {
        $oldPhotos = [];
        $message = ProductCatalog::change(static function (array &$tables) use ($id, $intent, $revision, &$oldPhotos) {
            $product = self::current($tables, $id, $revision);
            $variants = self::owned($tables['product_variants'], $id);
            $sold = (bool)array_intersect_key($variants, ProductEditor::orderVariants());
            if ($intent !== ($sold ? 'hide' : 'delete')) throw new DomainException('Lịch sử bán đã thay đổi. Vui lòng kiểm tra lại.');
            if ($sold) {
                $product['is_active'] = 0;
                $product['revision'] = $revision + 1;
                self::replace($tables['products'], 'id', [$id], [$product]);
                return 'Đã ẩn sản phẩm và giữ lại lịch sử hóa đơn.';
            }
            self::checkComponentsInUse($tables, array_keys($variants));
            $oldPhotos = array_column(self::owned($tables['product_images'], $id), 'image_url');
            self::replace($tables['pc_prebuilt_items'], 'prebuilt_variant_id', array_keys($variants), []);
            foreach (['product_variants', 'product_attributes', 'product_images'] as $name) self::replace($tables[$name], 'product_id', [$id], []);
            self::replace($tables['products'], 'id', [$id], []);
            return 'Đã xóa sản phẩm.';
        });
        ProductPhotos::discardUnused($oldPhotos);
        return $message;
    }

    public static function save(array $form, array $files, int $actor, ?int $id): void
    {
        $photos = new ProductPhotos();
        $oldPhotos = [];
        try {
            ProductCatalog::change(static function (array &$tables) use ($form, $files, $actor, $id, $photos, &$oldPhotos) {
                $old = $id === null ? [] : self::current($tables, $id, (int)($form['revision'] ?? -1));
                $id ??= ++$tables['sequence']['products'];
                $product = self::basic($form, $old, $id, $actor, $tables);
                $editor = json_decode(self::string($form['editor'] ?? ''), true);
                if (!is_array($editor) || !is_array($editor['specs'] ?? null)) throw new DomainException('Dữ liệu biểu mẫu không hợp lệ.');
                $oldVariants = self::owned($tables['product_variants'], $id);
                $variants = self::variants($editor, $tables, $id, $oldVariants);
                $removed = array_diff(array_keys($oldVariants), array_column($variants, 'id'));
                if (array_intersect($removed, array_keys(ProductEditor::orderVariants()))) throw new DomainException('Cần giữ SKU đã có trong hóa đơn.');
                self::checkComponentsInUse($tables, $product['product_type'] === 'component' ? $removed : array_keys($oldVariants));
                $attributes = self::attributes($editor['specs'] ?? [], $variants, $product, $tables);
                $bom = self::bom($editor['variants'], $variants, $product, $tables);
                $oldPhotos = array_column(self::owned($tables['product_images'], $id), 'image_url');
                $images = self::images($editor, $photos->upload($files), $variants, $tables, $id);
                self::replace($tables['products'], 'id', [$id], [$product]);
                self::replace($tables['product_variants'], 'product_id', [$id], $variants);
                self::replace($tables['product_images'], 'product_id', [$id], $images);
                self::replace($tables['product_attributes'], 'product_id', [$id], $attributes);
                self::replace($tables['pc_prebuilt_items'], 'prebuilt_variant_id', array_keys($oldVariants), $bom);
            });
        } catch (\Throwable $error) {
            $photos->rollback();
            throw $error;
        }
        ProductPhotos::discardUnused($oldPhotos);
    }

    private static function replace(array &$rows, string $field, array $ids, array $replacement): void
    {
        $remaining = array_filter($rows, static fn ($r) => !in_array($r[$field], $ids, true));
        $rows = array_merge(array_values($remaining), array_values($replacement));
    }

    private static function owned(array $rows, int $id): array
    {
        return array_column(array_filter($rows, static fn ($r) => $r['product_id'] === $id), null, 'id');
    }

    private static function current(array $tables, int $id, int $revision): array
    {
        $p = array_column($tables['products'], null, 'id')[$id] ?? null;
        if (!$p || ($p['revision'] ?? 0) !== $revision) throw new DomainException('Sản phẩm đã thay đổi. Hãy tải lại trang trước khi tiếp tục.');
        return $p;
    }

    private static function checkComponentsInUse(array $tables, array $removed): void
    {
        if (array_intersect($removed, array_column($tables['pc_prebuilt_items'], 'component_variant_id'))) {
            throw new DomainException('Linh kiện đang dùng trong cấu hình PC. Hãy thay linh kiện trong cấu hình trước.');
        }
    }

    private static function string(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }

    private static function basic(array $f, array $old, int $id, int $actor, array $tables): array
    {
        $name = self::string($f['name'] ?? '');
        $slug = self::string($f['slug'] ?? '');
        $type = self::string($f['product_type'] ?? '');
        $category = filter_var($f['category_id'] ?? null, FILTER_VALIDATE_INT);
        $brand = filter_var($f['brand_id'] ?? null, FILTER_VALIDATE_INT);
        $months = filter_var($f['warranty_months'] ?? null, FILTER_VALIDATE_INT);
        $categories = MockData::rows('categories');
        if (!$name || mb_strlen($name) > 255 || strlen($slug) > 280 || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug))
            throw new DomainException('Kiểm tra tên và đường dẫn sản phẩm.');
        foreach ($tables['products'] as $p) {
            if ($p['id'] !== $id && $p['slug'] === $slug) throw new DomainException('Đường dẫn đã thuộc về sản phẩm khác.');
        }
        if (!isset(ProductEditor::TYPES[$type]) || !in_array($brand, array_column(MockData::rows('brands'), 'id'), true)
            || !in_array($category, array_column($categories, 'id'), true) || in_array($category, array_column($categories, 'parent_id'), true)
            || $months === false || $months < 0 || $months > 65535) throw new DomainException('Kiểm tra phân loại, thương hiệu và tháng bảo hành.');
        return ['id' => $id, 'name' => $name, 'slug' => $slug, 'category_id' => $category, 'brand_id' => $brand, 'product_type' => $type,
            'description' => self::string($f['description'] ?? ''), 'short_description' => self::string($f['short_description'] ?? ''),
            'warranty_months' => $type === 'prebuilt_pc' ? 0 : $months, 'has_serial' => (int)($type !== 'prebuilt_pc' && isset($f['has_serial'])),
            'is_featured' => (int)isset($f['is_featured']), 'is_active' => (int)isset($f['is_active']),
            'created_by' => $old['created_by'] ?? $actor, 'revision' => ($old['revision'] ?? 0) + 1];
    }

    private static function variants(array $editor, array &$tables, int $id, array $old): array
    {
        $rows = $editor['variants'] ?? null;
        if (!is_array($rows) || !$rows) throw new DomainException('Sản phẩm cần ít nhất một SKU.');
        $used = [];
        foreach ($tables['product_variants'] as $v) {
            if ($v['product_id'] !== $id) $used[mb_strtolower($v['sku'])] = true;
        }
        $variants = [];
        foreach ($rows as $key => $v) {
            if (!is_array($v) || !preg_match('/^([vn])([1-9]\d*)$/D', (string)$key, $match)) throw new DomainException('Dòng SKU không hợp lệ.');
            $prior = $match[1] === 'v' ? ($old[(int)$match[2]] ?? null) : [];
            $sku = self::string($v['sku'] ?? '');
            $name = self::string($v['variant_name'] ?? '');
            if ($prior === null || !$sku || mb_strlen($sku) > 80 || !$name || mb_strlen($name) > 150) throw new DomainException('Nhập mã và tên cho từng biến thể.');
            if (isset($used[mb_strtolower($sku)])) throw new DomainException('Mã SKU bị trùng: ' . $sku);
            $used[mb_strtolower($sku)] = true;
            $price = self::money($v['price'] ?? null);
            $sale = ($v['sale_price'] ?? '') === '' ? null : self::money($v['sale_price']);
            if ($sale !== null && $sale > $price) throw new DomainException('Giá ưu đãi phải nhỏ hơn hoặc bằng giá niêm yết.');
            $variants[$key] = ['id' => $prior['id'] ?? ++$tables['sequence']['product_variants'], 'product_id' => $id,
                'sku' => $sku, 'variant_name' => $name, 'price' => $price, 'sale_price' => $sale,
                'cost_price' => $prior['cost_price'] ?? 0, 'stock_quantity' => $prior['stock_quantity'] ?? 0,
                'is_active' => $prior['is_active'] ?? 1, 'is_default' => (int)($key === ($editor['default'] ?? '')),
                'image_url' => $prior['image_url'] ?? null];
        }
        if (array_sum(array_column($variants, 'is_default')) !== 1) throw new DomainException('Chọn một SKU mặc định.');
        return $variants;
    }

    private static function money(mixed $value): int|float
    {
        if (!is_scalar($value) || !preg_match('/^\d{1,13}(?:\.\d{1,2})?$/D', (string)$value)) throw new DomainException('Giá sản phẩm không hợp lệ.');
        return $value + 0;
    }

    private static function attributes(array $specs, array $variants, array $product, array &$tables): array
    {
        $allowed = ProductEditor::ATTRIBUTES[$product['category_id']] ?? [];
        $definitions = array_column(MockData::rows('attributes'), null, 'id');
        $result = [];
        foreach (['common' => ['id' => null]] + $variants as $scope => $v) {
            foreach ($allowed as $attrId) {
                $def = $definitions[$attrId];
                $values = $specs[$scope][$attrId] ?? [];
                if (!is_array($values)) throw new DomainException('Thông số sản phẩm không hợp lệ.');
                if (!$values && $scope !== 'common' && empty($specs['common'][$attrId]))
                    throw new DomainException('Thiếu thông số ' . $def['name'] . ' cho SKU ' . $v['sku'] . '.');
                $normalized = [];
                foreach ($values as $value) {
                    $value = self::string($value);
                    if ($value === '' || mb_strlen($value) > 191) throw new DomainException('Kiểm tra giá trị ' . $def['name'] . '.');
                    $number = null;
                    if ($def['data_type'] === 'number') {
                        if (!preg_match('/^-?\d{1,10}(?:\.\d{1,2})?$/D', $value)) throw new DomainException('Nhập số hợp lệ cho ' . $def['name'] . '.');
                        $number = $value + 0;
                        $value = (string)$number;
                    }
                    $normalized[$value] = ['product_id' => $product['id'], 'variant_id' => $v['id'], 'attribute_id' => $attrId,
                        'value_text' => $value, 'value_number' => $number, 'variant_scope' => $v['id'] ?? 0];
                }
                if (!$def['is_multi_value'] && count($normalized) > 1) throw new DomainException($def['name'] . ' chỉ nhận một giá trị.');
                foreach ($normalized as $row) $result[] = ['id' => ++$tables['sequence']['product_attributes']] + $row;
            }
        }
        return $result;
    }

    private static function bom(array $input, array $variants, array $product, array &$tables): array
    {
        if ($product['product_type'] !== 'prebuilt_pc') return [];
        $products = array_column($tables['products'], null, 'id');
        $parts = array_column($tables['product_variants'], null, 'id');
        $slots = array_column(MockData::rows('categories'), 'component_slot', 'id');
        $items = [];
        foreach ($variants as $key => $v) {
            $lines = $input[$key]['components'] ?? [];
            if (!is_array($lines) || !$lines) throw new DomainException('Mỗi SKU PC ráp sẵn cần có linh kiện.');
            $used = [];
            foreach ($lines as $line) {
                $partId = filter_var($line['component_variant_id'] ?? null, FILTER_VALIDATE_INT);
                $part = $parts[$partId] ?? [];
                $parent = $products[$part['product_id'] ?? 0] ?? null;
                $qty = filter_var($line['quantity'] ?? null, FILTER_VALIDATE_INT);
                if (!$parent || $parent['id'] === $product['id'] || $parent['product_type'] !== 'component' || isset($used[$partId])
                    || !$qty || $qty < 1 || $qty > 2147483647) throw new DomainException('Kiểm tra SKU linh kiện, số lượng và các dòng trùng trong BOM.');
                $used[$partId] = true;
                $slot = $slots[$parent['category_id']] ?? 'other';
                $items[] = ['id' => ++$tables['sequence']['pc_prebuilt_items'], 'prebuilt_variant_id' => $v['id'],
                    'component_variant_id' => $partId, 'slot_type' => isset(PcBuilds::SLOTS[$slot]) ? $slot : 'other',
                    'quantity' => $qty, 'sort_order' => count($used)];
            }
        }
        return $items;
    }

    private static function images(array $editor, array $uploads, array &$variants, array &$tables, int $id): array
    {
        $old = self::owned($tables['product_images'], $id);
        $keys = $editor['images'] ?? [];
        $cover = $editor['thumbnail'] ?? '';
        if (!is_array($keys) || !is_string($cover) || !in_array($cover, $keys, true)) throw new DomainException('Chọn ít nhất một ảnh và đánh dấu ảnh đại diện.');
        $images = [];
        foreach ($keys as $key) {
            if (!is_string($key) || isset($images[$key])) throw new DomainException('Danh sách ảnh không hợp lệ.');
            $row = preg_match('/^i(\d+)$/D', $key, $m) ? ($old[(int)$m[1]] ?? null) : null;
            if (!$row && !isset($uploads[$key])) throw new DomainException('Ảnh được chọn không thuộc sản phẩm hoặc chưa tải lên.');
            $row ??= ['id' => ++$tables['sequence']['product_images'], 'image_url' => $uploads[$key], 'variant_id' => null, 'product_id' => $id];
            if (!in_array($row['variant_id'], array_column($variants, 'id'), true)) $row['variant_id'] = null;
            $row['sort_order'] = count($images) + 1;
            $row['is_thumbnail'] = (int)($key === $cover);
            $images[$key] = $row;
        }
        if (array_diff_key($uploads, $images)) throw new DomainException('Ảnh tải lên không khớp danh sách đã chọn.');
        $coverUrl = $images[$cover]['image_url'];
        $available = array_column($images, 'image_url');
        foreach ($variants as &$v) {
            if ($v['is_default'] || !in_array($v['image_url'], $available, true)) $v['image_url'] = $coverUrl;
        }
        return $images;
    }
}
