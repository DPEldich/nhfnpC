<?php
declare(strict_types=1);

namespace App\Data;

final class MockData
{
    public static function seed(string $table): array
    {
        static $tables;
        $tables ??= require __DIR__ . '/storefront_fixtures.php';
        return $tables[$table];
    }

    public static function rows(string $table): array
    {
        if (in_array($table, ['users', 'suppliers'], true)) return AccountDirectory::rows($table);
        $rows = in_array($table, ProductCatalog::TABLES, true) ? ProductCatalog::rows($table) : self::seed($table);
        if (in_array($table, ['order_items', 'order_item_components', 'orders'], true)) $rows = array_merge($rows, OrderBook::checkoutRows($table));
        if (in_array($table, ['financial_transactions', 'sale_receipts'], true)) return OrderBook::project($table, $rows);
        if ($table === 'warranty_claims') return array_merge($rows, DemoStore::rows('warranty_claims'));
        if ($table === 'warranty_logs') {
            $lastId = max([0, ...array_column($rows, 'id')]);
            foreach (DemoStore::rows('warranty_claims') as $claim) {
                $rows[] = ['id' => ++$lastId, 'warranty_claim_id' => $claim['id'], 'actor_id' => $claim['customer_id'], 'old_status' => null,
                    'new_status' => 'submitted', 'note' => $claim['issue_description'], 'created_at' => $claim['created_at']];
            }
            return $rows;
        }
        if (!in_array($table, ['orders', 'product_variants', 'product_serials', 'promotions', 'flash_sale_items'], true)) return $rows;
        foreach (DemoStore::rows('cancellations') as $code => $event) {
            foreach ($rows as &$row) {
                $id = $row['id'];
                switch ($table) {
                    case 'orders':
                        if ($row['order_code'] === $code) $row['order_status'] = 'cancelled';
                        break;
                    case 'product_variants':
                        $row['stock_quantity'] += $event['stock'][$id] ?? 0;
                        break;
                    case 'promotions':
                        if ($id === $event['promotion']) $row['used_count'] = max(0, $row['used_count'] - 1);
                        break;
                    case 'flash_sale_items':
                        $row['sold_count'] = max(0, $row['sold_count'] - ($event['sales'][$id] ?? 0));
                        break;
                    case 'product_serials':
                        if ($row['status'] === 'reserved' && (in_array($row['order_item_id'], $event['line_ids'], true)
                            || in_array($row['order_item_component_id'], $event['component_ids'], true))) {
                            $row['status'] = 'in_stock';
                            $row['order_item_id'] = $row['order_item_component_id'] = null;
                        }
                        break;
                }
            }
            unset($row);
        }
        $rows = OrderBook::project($table, $rows);
        if ($table === 'product_serials') {
            $open = array_column(array_filter(DemoStore::rows('warranty_claims'), static fn ($c) => !in_array($c['status'], ['completed', 'rejected'], true)), null, 'serial_id');
            foreach ($rows as &$serial) {
                if (isset($open[$serial['id']])) $serial['status'] = 'warranty_processing';
            }
            unset($serial);
        }
        return $rows;
    }

    public static function publishedPosts(): array
    {
        $rows = array_values(array_filter(self::rows('posts'), static fn ($post) =>
            $post['status'] === 'published' && !empty($post['published_at']) && $post['published_at'] <= date('Y-m-d H:i:s')));
        usort($rows, static fn ($a, $b) => [$b['published_at'], $b['id']] <=> [$a['published_at'], $a['id']]);
        return $rows;
    }

    public static function products(): array
    {
        $products = array_column(self::rows('products'), null, 'id');
        $brands = array_column(self::rows('brands'), 'name', 'id');
        $variants = array_column(self::rows('product_variants'), null, 'id');
        $definitions = array_column(self::rows('attributes'), null, 'id');

        foreach ($products as &$product) {
            $product['brand'] = $brands[$product['brand_id']] ?? '';
            $product['attributes'] = $product['variants'] = $product['images'] = [];
        }
        unset($product);

        foreach (self::rows('product_attributes') as $row) {
            $attribute = $row + $definitions[$row['attribute_id']];
            if ($row['variant_id'] === null) {
                $products[$row['product_id']]['attributes'][] = $attribute;
            } else {
                $variants[$row['variant_id']]['attributes'][] = $attribute;
            }
        }
        foreach (self::rows('pc_prebuilt_items') as $row) {
            $part = $variants[$row['component_variant_id']];
            $variants[$row['prebuilt_variant_id']]['components'][] = $row + [
                'sku' => $part['sku'], 'variant_name' => $part['variant_name'],
                'stock_quantity' => $part['is_active'] && $products[$part['product_id']]['is_active'] ? $part['stock_quantity'] : 0,
                'specs' => self::specifications($products[$part['product_id']], $part + ['attributes' => []]),
                'name' => $products[$part['product_id']]['name'],
                'warranty_months' => $products[$part['product_id']]['warranty_months'],
            ];
        }
        foreach ($variants as $variant) {
            $variant += ['attributes' => [], 'components' => []];
            $products[$variant['product_id']]['variants'][] = $variant;
            if ($variant['is_default']) {
                $products[$variant['product_id']]['default_variant'] = $variant;
            }
        }
        foreach (self::rows('product_images') as $image) {
            $products[$image['product_id']]['images'][] = $image;
        }
        return $products;
    }

    /** Group multi-value EAV rows, preferring the selected SKU over product defaults. */
    public static function specifications(array $product, array $variant): array
    {
        $group = static function (array $rows): array {
            $specs = [];
            foreach ($rows as $row) {
                $code = $row['code'];
                $specs[$code]['name'] = $row['name'];
                $specs[$code]['unit'] = $row['unit'];
                $specs[$code]['filterable'] = $row['is_filterable'];
                $specs[$code]['values'][] = (string) ($row['value_number'] ?? $row['value_text']);
            }
            return $specs;
        };
        return array_replace($group($product['attributes']), $group($variant['attributes']));
    }

    public static function categories(): array
    {
        $categories = array_column(self::rows('categories'), null, 'id');
        foreach ($categories as $category) {
            if ($category['parent_id'] !== null) {
                $categories[$category['parent_id']]['children'][] = $category;
            }
        }
        return array_filter($categories, static fn ($category) => $category['parent_id'] === null);
    }

    public static function flashSale(array $products): array
    {
        $sale = self::rows('flash_sales')[0];
        $variants = array_column(self::rows('product_variants'), null, 'id');
        $sale['items'] = [];
        foreach (self::rows('flash_sale_items') as $item) {
            $variant = $variants[$item['variant_id']] ?? null;
            if (!$variant || !$variant['is_active'] || empty($products[$variant['product_id']]['is_active'])) continue;
            $sale['items'][] = $item + ['variant' => $variant, 'product' => $products[$variant['product_id']]];
        }
        return $sale;
    }
}
