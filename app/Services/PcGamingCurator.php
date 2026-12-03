<?php
declare(strict_types=1);

namespace App\Services;

final class PcGamingCurator
{
    public static function resolveLegacySlug(string $slug): ?array
    {
        $map = self::legacySlugMap();
        return $map[$slug] ?? null;
    }

    public static function isShowroomOnly(array $product, array $variant = []): bool
    {
        $brandSlug = strtolower((string) ($product['brand_slug'] ?? ''));
        $brandName = strtolower((string) ($product['brand'] ?? $product['brand_name'] ?? ''));
        $sku = strtoupper((string) ($variant['sku'] ?? $product['sku'] ?? ''));
        return $brandSlug === 'ttgshop'
            || $brandName === 'ttgshop'
            || str_starts_with($sku, 'TTG-');
    }

    public static function showroomBadge(): string
    {
        return 'Showroom';
    }

    public static function showroomNotice(): string
    {
        return 'Cấu hình trưng bày tham khảo tại showroom TTGShop (tồn kho trực tuyến = 0, chưa hỗ trợ đặt mua online).';
    }

    public static function groupCountSummary(int $matchingVariants, int $totalVariants): string
    {
        $matching = max(1, $matchingVariants);
        $total = max($matching, $totalVariants);
        return $matching < $total
            ? "{$matching}/{$total} cấu hình phù hợp"
            : "{$total} cấu hình";
    }

    /**
     * @return array<string, array{slug: string, sku: string}>
     */
    public static function legacySlugMap(): array
    {
        return [
            'pc-gaming-nhfnpc-amd-r5-5500-vga-rx-6500-xt' => ['slug' => 'pc-gaming-nhfnpc-msi-mag-forge-130a-airflow', 'sku' => 'PCG-028'],
            'pc-gaming-nhfnpc-amd-r5-5600x-vga-rtx-3050' => ['slug' => 'pc-gaming-nhfnpc-msi-mag-forge-130a-airflow', 'sku' => 'PCG-015'],
            'pc-gaming-nhfnpc-amd-r5-5600x-vga-rtx-5060' => ['slug' => 'pc-gaming-nhfnpc-msi-mag-forge-130a-airflow', 'sku' => 'PCG-016'],
            'pc-gaming-nhfnpc-amd-ryzen-7-7800x3d-vga-rtx-5060' => ['slug' => 'pc-gaming-nhfnpc-msi-mag-forge-120a-airflow', 'sku' => 'PCG-012'],
            'pc-gaming-nhfnpc-amd-ryzen-7-7800x3d-vga-rtx-5060ti' => ['slug' => 'pc-gaming-nhfnpc-msi-mag-forge-120a-airflow', 'sku' => 'PCG-020'],
            'pc-gaming-nhfnpc-amd-ryzen-7-7800x3d-vga-rtx-5070' => ['slug' => 'pc-gaming-nhfnpc-msi-mag-forge-120a-airflow', 'sku' => 'PCG-013'],
            'pc-gaming-nhfnpc-amd-ryzen-7-7800x3d-vga-rtx-5070ti' => ['slug' => 'pc-gaming-nhfnpc-msi-mag-forge-120a-airflow', 'sku' => 'PCG-013'],
            'pc-gaming-nhfnpc-amd-ryzen-7-7800x3d-vga-rtx-5080' => ['slug' => 'pc-gaming-nhfnpc-msi-mag-forge-120a-airflow', 'sku' => 'PCG-004'],
            'pc-gaming-nhfnpc-homework-i5' => ['slug' => 'pc-gaming-nhfnpc-msi-mag-forge-130a-airflow', 'sku' => 'PCG-027'],
            'pc-gaming-nhfnpc-homework-r5' => ['slug' => 'pc-gaming-nhfnpc-msi-mag-forge-130a-airflow', 'sku' => 'PCG-028'],
            'pc-gaming-nhfnpc-intel-core-ultra-7-270k-plus-vga-rtx-5060' => ['slug' => 'pc-gaming-nhfnpc-msi-mag-forge-120a-airflow', 'sku' => 'PCG-017'],
            'pc-gaming-nhfnpc-intel-core-ultra-7-270k-plus-vga-rtx-5070' => ['slug' => 'pc-gaming-nhfnpc-msi-mag-forge-120a-airflow', 'sku' => 'PCG-024'],
            'pc-gaming-nhfnpc-intel-core-ultra-7-270k-plus-vga-rtx-5080' => ['slug' => 'pc-gaming-nhfnpc-msi-mag-forge-120a-airflow', 'sku' => 'PCG-023'],
            'pc-gaming-nhfnpc-intel-i3-12100f-vga-rtx-3050' => ['slug' => 'pc-gaming-nhfnpc-msi-mag-forge-130a-airflow', 'sku' => 'PCG-019'],
            'pc-gaming-nhfnpc-intel-i3-12100f-vga-rx-6500xt' => ['slug' => 'pc-gaming-nhfnpc-msi-mag-forge-130a-airflow', 'sku' => 'PCG-008'],
            'pc-gaming-nhfnpc-intel-i5-14400f-vga-rtx-3050-main-h' => ['slug' => 'pc-gaming-nhfnpc-msi-mag-forge-130a-airflow', 'sku' => 'PCG-001'],
            'pc-gaming-nhfnpc-intel-i5-14400f-vga-rtx-3060-main-h' => ['slug' => 'pc-gaming-nhfnpc-msi-mag-forge-130a-airflow', 'sku' => 'PCG-006'],
            'pc-gaming-nhfnpc-intel-i5-14400f-vga-rtx-5060' => ['slug' => 'pc-gaming-nhfnpc-msi-mag-forge-130a-airflow', 'sku' => 'PCG-005'],
            'pc-gaming-nhfnpc-intel-i5-14400f-vga-rtx-5060-main-h' => ['slug' => 'pc-gaming-nhfnpc-msi-mag-forge-130a-airflow', 'sku' => 'PCG-005'],
            'pc-gaming-nhfnpc-intel-i5-14400f-vga-rtx-5060-ti' => ['slug' => 'pc-gaming-nhfnpc-msi-mag-forge-130a-airflow', 'sku' => 'PCG-010'],
            'pc-gaming-nhfnpc-intel-i5-14400f-vga-rx-6500xt-h610' => ['slug' => 'pc-gaming-nhfnpc-msi-mag-forge-130a-airflow', 'sku' => 'PCG-002'],
            'pc-gaming-nhfnpc-intel-i7-14700f-vga-rtx-3050' => ['slug' => 'pc-gaming-nhfnpc-msi-mag-forge-130a-airflow', 'sku' => 'PCG-025'],
            'pc-gaming-nhfnpc-intel-i7-14700f-vga-rtx-5060' => ['slug' => 'pc-gaming-nhfnpc-msi-mag-forge-130a-airflow', 'sku' => 'PCG-009'],
            'pc-gaming-nhfnpc-intel-i7-14700f-vga-rtx-5060ti' => ['slug' => 'pc-gaming-nhfnpc-msi-mag-forge-120a-airflow', 'sku' => 'PCG-022'],
            'pc-gaming-nhfnpc-intel-i7-14700f-vga-rtx-5070' => ['slug' => 'pc-gaming-nhfnpc-msi-mag-forge-120a-airflow', 'sku' => 'PCG-018'],
            'pc-gaming-nhfnpc-intel-i7-14700f-vga-rtx-5070ti-ddr5' => ['slug' => 'pc-gaming-nhfnpc-msi-mag-forge-120a-airflow', 'sku' => 'PCG-003'],
            'pc-gaming-nhfnpc-intel-i7-14700f-vga-rtx-5080' => ['slug' => 'pc-gaming-nhfnpc-msi-mag-forge-120a-airflow', 'sku' => 'PCG-021'],
            'pc-gaming-nhfnpc-x-acer-may-bo-altos-p130f7-i5-ram-8gb-ssd-512gb' => ['slug' => 'pc-gaming-nhfnpc-msi-mag-forge-130a-airflow', 'sku' => 'PCG-007'],
            'ttgshop-1063688299' => ['slug' => 'pc-gaming-ttg-xigmatek-aqua-ml-black', 'sku' => 'TTG-1063688299'],
            'ttgshop-1064907937' => ['slug' => 'pc-gaming-ttg-antec-c3-black', 'sku' => 'TTG-1064907937'],
            'ttgshop-1064911012' => ['slug' => 'pc-gaming-ttg-aigo-c218m-white', 'sku' => 'TTG-1064911012'],
            'ttgshop-1064911054' => ['slug' => 'pc-gaming-ttg-xigmatek-aqua-ml-white', 'sku' => 'TTG-1064911054'],
            'ttgshop-1065058889' => ['slug' => 'pc-gaming-ttg-xigmatek-pano-ii-arctic-white', 'sku' => 'TTG-1065058889'],
            'ttgshop-1066158310' => ['slug' => 'pc-gaming-ttg-xigmatek-aqua-ml-black', 'sku' => 'TTG-1066158310'],
            'ttgshop-1067483629' => ['slug' => 'pc-gaming-ttg-aigo-c218m-black', 'sku' => 'TTG-1067483629'],
            'ttgshop-1067483795' => ['slug' => 'pc-gaming-ttg-xigmatek-cubi-ii-black', 'sku' => 'TTG-1067483795'],
            'ttgshop-1067690300' => ['slug' => 'pc-gaming-ttg-antec-c3-basic-black', 'sku' => 'TTG-1067690300'],
            'ttgshop-1067952458' => ['slug' => 'pc-gaming-ttg-antec-c3-black', 'sku' => 'TTG-1067952458'],
            'ttgshop-1068180001' => ['slug' => 'pc-gaming-ttg-xigmatek-aqua-ms-black', 'sku' => 'TTG-1068180001'],
            'ttgshop-1068274694' => ['slug' => 'pc-gaming-ttg-xigmatek-cubi-ii-black', 'sku' => 'TTG-1068274694'],
            'ttgshop-1069691121' => ['slug' => 'pc-gaming-ttg-jonsbo-d300-white', 'sku' => 'TTG-1069691121'],
            'ttgshop-1069976588' => ['slug' => 'pc-gaming-ttg-lian-li-o11-vision-compact-black', 'sku' => 'TTG-1069976588'],
            'ttgshop-1070000571' => ['slug' => 'pc-gaming-ttg-aigo-c218m-black', 'sku' => 'TTG-1070000571'],
            'ttgshop-1070565132' => ['slug' => 'pc-gaming-ttg-aigo-c218m-white', 'sku' => 'TTG-1070565132'],
            'ttgshop-1070582081' => ['slug' => 'pc-gaming-ttg-xigmatek-aqua-ml-black', 'sku' => 'TTG-1070582081'],
            'ttgshop-1071591453' => ['slug' => 'pc-gaming-ttg-xigmatek-alphard-m-white', 'sku' => 'TTG-1071591453'],
            'ttgshop-1071591852' => ['slug' => 'pc-gaming-ttg-xigmatek-aqua-ms-white', 'sku' => 'TTG-1071591852'],
            'ttgshop-1071593511' => ['slug' => 'pc-gaming-ttg-xigmatek-aqua-ml-white', 'sku' => 'TTG-1071593511'],
            'ttgshop-1071614838' => ['slug' => 'pc-gaming-ttg-xigmatek-aqua-ms-black', 'sku' => 'TTG-1071614838'],
            'ttgshop-1071656612' => ['slug' => 'pc-gaming-ttg-xigmatek-alphard-m-white', 'sku' => 'TTG-1071656612'],
            'ttgshop-1071870959' => ['slug' => 'pc-gaming-ttg-xigmatek-pano-ii-arctic-white', 'sku' => 'TTG-1071870959'],
            'ttgshop-1071871333' => ['slug' => 'pc-gaming-ttg-xigmatek-pano-ii-black', 'sku' => 'TTG-1071871333'],
            'ttgshop-1071871550' => ['slug' => 'pc-gaming-ttg-xigmatek-pano-ii-black', 'sku' => 'TTG-1071871550'],
            'ttgshop-1071954551' => ['slug' => 'pc-gaming-ttg-jonsbo-d300-black', 'sku' => 'TTG-1071954551'],
            'ttgshop-1072089700' => ['slug' => 'pc-gaming-ttg-xigmatek-aqua-ml-black', 'sku' => 'TTG-1072089700'],
            'ttgshop-1072090544' => ['slug' => 'pc-gaming-ttg-xigmatek-aqua-ms-white', 'sku' => 'TTG-1072090544'],
            'ttgshop-1072100196' => ['slug' => 'pc-gaming-ttg-xigmatek-aqua-ms-black', 'sku' => 'TTG-1072100196'],
            'ttgshop-1072100234' => ['slug' => 'pc-gaming-ttg-lian-li-o11d-mini-v2-flow-black', 'sku' => 'TTG-1072100234'],
            'ttgshop-1072100244' => ['slug' => 'pc-gaming-ttg-lian-li-o11d-mini-v2-flow-black', 'sku' => 'TTG-1072100244'],
            'ttgshop-1072100357' => ['slug' => 'pc-gaming-ttg-xigmatek-aqua-ml-black', 'sku' => 'TTG-1072100357'],
            'ttgshop-1072100359' => ['slug' => 'pc-gaming-ttg-aigo-c218m-black', 'sku' => 'TTG-1072100359'],
            'ttgshop-1072100386' => ['slug' => 'pc-gaming-ttg-asus-tuf-gaming-gt302-argb-black', 'sku' => 'TTG-1072100386'],
            'ttgshop-1072100395' => ['slug' => 'pc-gaming-ttg-jonsbo-bo400-grey', 'sku' => 'TTG-1072100395'],
            'ttgshop-1072100460' => ['slug' => 'pc-gaming-ttg-xigmatek-heaven-black', 'sku' => 'TTG-1072100460'],
            'ttgshop-1072100468' => ['slug' => 'pc-gaming-ttg-jungle-leopard-as-01-black', 'sku' => 'TTG-1072100468'],
            'ttgshop-1072100509' => ['slug' => 'pc-gaming-ttg-fractal-design-north-chalk-white', 'sku' => 'TTG-1072100509'],
            'ttgshop-1072100534' => ['slug' => 'pc-gaming-ttg-lian-li-o11-vision-compact-black', 'sku' => 'TTG-1072100534'],
            'ttgshop-1072100602' => ['slug' => 'pc-gaming-ttg-xigmatek-wind-m-black', 'sku' => 'TTG-1072100602'],
            'ttgshop-1072100612' => ['slug' => 'pc-gaming-ttg-xigmatek-wind-m-black', 'sku' => 'TTG-1072100612'],
            'ttgshop-1072100628' => ['slug' => 'pc-gaming-ttg-xigmatek-wind-m-black', 'sku' => 'TTG-1072100628'],
            'ttgshop-1072100663' => ['slug' => 'pc-gaming-ttg-xigmatek-wind-m-black', 'sku' => 'TTG-1072100663'],
            'ttgshop-1072100671' => ['slug' => 'pc-gaming-ttg-thermalright-tl-m10-vision-white', 'sku' => 'TTG-1072100671'],
            'ttgshop-1072100673' => ['slug' => 'pc-gaming-ttg-xigmatek-aqua-ms-black', 'sku' => 'TTG-1072100673'],
            'ttgshop-1072100703' => ['slug' => 'pc-gaming-ttg-xigmatek-heaven-black', 'sku' => 'TTG-1072100703'],
            'ttgshop-1072100705' => ['slug' => 'pc-gaming-ttg-thermalright-tl-m10-vision-white', 'sku' => 'TTG-1072100705'],
            'ttgshop-1072100707' => ['slug' => 'pc-gaming-ttg-jonsbo-d34-white', 'sku' => 'TTG-1072100707'],
            'ttgshop-1072100708' => ['slug' => 'pc-gaming-ttg-jonsbo-d34-black', 'sku' => 'TTG-1072100708'],
            'ttgshop-1072100730' => ['slug' => 'pc-gaming-ttg-jungle-leopard-as-01-black', 'sku' => 'TTG-1072100730'],
            'ttgshop-1072100731' => ['slug' => 'pc-gaming-ttg-xigmatek-aqua-ml-white', 'sku' => 'TTG-1072100731'],
            'ttgshop-1072100756' => ['slug' => 'pc-gaming-ttg-xigmatek-wind-m-white', 'sku' => 'TTG-1072100756'],
            'ttgshop-1072100798' => ['slug' => 'pc-gaming-ttg-xigmatek-wind-m-white', 'sku' => 'TTG-1072100798'],
            'ttgshop-1072100804' => ['slug' => 'pc-gaming-ttg-xigmatek-wind-white', 'sku' => 'TTG-1072100804'],
            'ttgshop-1072100819' => ['slug' => 'pc-gaming-ttg-xigmatek-wind-black', 'sku' => 'TTG-1072100819'],
            'ttgshop-1072100821' => ['slug' => 'pc-gaming-ttg-xigmatek-wind-black', 'sku' => 'TTG-1072100821'],
            'ttgshop-1072100888' => ['slug' => 'pc-gaming-ttg-jonsbo-d300-white', 'sku' => 'TTG-1072100888'],
            'ttgshop-1072100912' => ['slug' => 'pc-gaming-ttg-xigmatek-dynamic-ml-arctic-white', 'sku' => 'TTG-1072100912'],
            'ttgshop-1072100952' => ['slug' => 'pc-gaming-ttg-jonsbo-d300-black', 'sku' => 'TTG-1072100952'],
            'ttgshop-1072100993' => ['slug' => 'pc-gaming-ttg-jonsbo-d34-black', 'sku' => 'TTG-1072100993'],
            'ttgshop-1072101037' => ['slug' => 'pc-gaming-ttg-xigmatek-wind-white', 'sku' => 'TTG-1072101037'],
            'ttgshop-1072101039' => ['slug' => 'pc-gaming-ttg-asus-a21-black', 'sku' => 'TTG-1072101039'],
            'ttgshop-1072101044' => ['slug' => 'pc-gaming-ttg-asus-a21-black', 'sku' => 'TTG-1072101044'],
            'ttgshop-1072101082' => ['slug' => 'pc-gaming-ttg-lian-li-o11-vision-compact-white', 'sku' => 'TTG-1072101082'],
            'ttgshop-1072101118' => ['slug' => 'pc-gaming-ttg-xigmatek-dynamic-ml-arctic-white', 'sku' => 'TTG-1072101118'],
            'ttgshop-1072101119' => ['slug' => 'pc-gaming-ttg-jonsbo-d34-white', 'sku' => 'TTG-1072101119'],
            'ttgshop-1072101151' => ['slug' => 'pc-gaming-ttg-jonsbo-d33-wood-black', 'sku' => 'TTG-1072101151'],
            'ttgshop-1072101223' => ['slug' => 'pc-gaming-ttg-lian-li-o11-vision-compact-white', 'sku' => 'TTG-1072101223'],
            'ttgshop-1072101224' => ['slug' => 'pc-gaming-ttg-asus-rog-hyperion-gr701-black', 'sku' => 'TTG-1072101224'],
            'ttgshop-1072101228' => ['slug' => 'pc-gaming-ttg-xigmatek-aqua-ms-black', 'sku' => 'TTG-1072101228'],
        ];
    }
}
