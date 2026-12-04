<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\{PromotionModel, UserModel};
use DomainException;

/**
 * Computes invoice-based RAM/GPU upgrade plans, manages short-lived session previews,
 * and commits confirmed new parts atomically via ShoppingCart::addItemsWithPrecheck().
 */
final class PcUpgradeService
{
    public const DEFAULT_BUDGET = 5000000;
    public const MAX_BUDGET = 2000000000;
    public const MAX_CANDIDATES = 3;
    public const PREVIEW_TTL_SECONDS = 900;

    private const ABORT_SENTINEL = '__PC_UPGRADE_ABORT__';
    private const SESSION_KEY = '_pc_upgrade_snapshots';
    private const SECRET_SESSION_KEY = '_pc_upgrade_secret';

    /** @return array<int, array<string, mixed>> */
    public static function eligibleMachinesForOrder(array $order, int $buyerId): array
    {
        return PcUpgradeCatalog::eligibleMachinesForOrder($order, $buyerId);
    }

    /**
     * Normalize GET/POST advisor parameters without mutating state.
     *
     * @return array{need: 'ram'|'gpu', budget: int, budget_input: string, budget_error: string, modified: bool}
     */
    public static function parseQueryState(array $input): array
    {
        $rawNeed = is_string($input['need'] ?? null) ? strtolower(trim($input['need'])) : 'ram';
        $need = in_array($rawNeed, ['ram', 'gpu'], true) ? $rawNeed : 'ram';

        $rawMod = $input['modified'] ?? '0';
        $modified = $rawMod === '1' || $rawMod === 1 || $rawMod === true || $rawMod === 'true';

        $rawBudget = $input['budget'] ?? null;
        if ($rawBudget === null || (is_string($rawBudget) && trim($rawBudget) === '')) {
            return [
                'need' => $need,
                'budget' => self::DEFAULT_BUDGET,
                'budget_input' => (string) self::DEFAULT_BUDGET,
                'budget_error' => '',
                'modified' => $modified,
            ];
        }

        $budgetStr = is_scalar($rawBudget) ? trim((string) $rawBudget) : '';
        if (preg_match('/^[0-9]{1,12}$/D', $budgetStr) !== 1 || (int) $budgetStr > self::MAX_BUDGET) {
            return [
                'need' => $need,
                'budget' => self::DEFAULT_BUDGET,
                'budget_input' => $budgetStr,
                'budget_error' => 'Ngân sách phải là số nguyên VNĐ hợp lệ (từ 0 đến ' . format_vnd(self::MAX_BUDGET) . ').',
                'modified' => $modified,
            ];
        }

        $budget = (int) $budgetStr;
        return [
            'need' => $need,
            'budget' => $budget,
            'budget_input' => (string) $budget,
            'budget_error' => '',
            'modified' => $modified,
        ];
    }

    /**
     * Build a non-mutating upgrade preview and store a short-lived signed snapshot if ready.
     *
     * @return array<string, mixed>
     */
    public static function preview(
        array $buyer,
        string $orderCode,
        int $requestedItemId,
        array $queryState,
        ?ShoppingCart $cart = null
    ): array {
        $context = PcUpgradeCatalog::loadOrderMachineContext((int) $buyer['id'], $orderCode, $requestedItemId);
        if ($context['status'] !== 'ok') {
            return [
                'context_status' => $context['status'],
                'order' => $context['order'] ?? null,
                'reason' => $context['reason'] ?? '',
                'query' => $queryState,
            ];
        }

        $cart ??= new ShoppingCart($buyer);
        $analysis = self::analyze($buyer, $context, $queryState, $cart);
        if ($analysis['status'] === 'ready' && !empty($analysis['candidates'])) {
            self::rememberPreview($analysis);
        }
        return self::publicAnalysis($analysis);
    }

    /**
     * Re-evaluate everything under ShoppingCart::addItemsWithPrecheck() and commit atomically.
     * Consumes the session preview token ONLY after the cart transaction commits cleanly.
     *
     * @return array<string, mixed>
     */
    public static function confirm(array $buyer, string $orderCode, int $requestedItemId, array $post): array
    {
        $parsed = self::parseConfirmPayload($post);
        $queryState = self::parseQueryState($post);
        $cart = new ShoppingCart($buyer);
        $aborted = null;

        try {
            $cart->addItemsWithPrecheck(static function (ShoppingCart $lockedCart) use ($buyer, $orderCode, $requestedItemId, $parsed, $queryState, &$aborted): array {
                $context = PcUpgradeCatalog::loadOrderMachineContext((int) $buyer['id'], $orderCode, $requestedItemId);
                if ($context['status'] !== 'ok') {
                    $fallbackReason = $context['status'] === 'not_found'
                        ? 'Đơn hàng hoặc cấu hình máy không tồn tại hoặc không thuộc tài khoản của bạn.'
                        : 'Đơn hàng hoặc cấu hình không còn đủ điều kiện nâng cấp.';
                    $reason = (is_string($context['reason'] ?? null) && $context['reason'] !== '')
                        ? $context['reason']
                        : $fallbackReason;
                    $aborted = [
                        'ok' => false,
                        'stale' => true,
                        'analysis' => [
                            'context_status' => $context['status'],
                            'order' => $context['status'] === 'not_found' ? null : ($context['order'] ?? null),
                            'reason' => $reason,
                            'query' => $queryState,
                        ],
                        'stale_reasons' => [$reason],
                        'errors' => [],
                    ];
                    throw new DomainException(self::ABORT_SENTINEL);
                }

                $live = self::analyze($buyer, $context, $queryState, $lockedCart);
                $lookup = self::lookupSnapshot(
                    $parsed['token'],
                    (int) $buyer['id'],
                    (int) $context['order']['id'],
                    (int) $context['machine']['order_item_id'],
                    self::existingSigningSecret()
                );

                $isFresh = $lookup['status'] === 'valid'
                    && hash_equals($lookup['canonical_json'], $live['canonical_json']);

                $selected = self::findCandidateByKey($live['candidates'], $parsed['candidate_key']);
                $errors = self::validateConfirmCandidate($parsed, $queryState, $live, $selected);

                if (!$isFresh || $errors !== []) {
                    $staleReasons = !$isFresh
                        ? self::diffPreviewReasons($parsed['token'], $lookup, $live['canonical'], $selected, $parsed)
                        : [];
                    $aborted = [
                        'ok' => false,
                        'stale' => !$isFresh,
                        'analysis' => $live,
                        'stale_reasons' => $staleReasons,
                        'errors' => $errors,
                    ];
                    throw new DomainException(self::ABORT_SENTINEL);
                }

                return [$selected['sku'] => $selected['add_qty']];
            });

            self::markPreviewConsumed($parsed['token']);
            return ['ok' => true];
        } catch (DomainException $e) {
            if ($aborted !== null && $e->getMessage() === self::ABORT_SENTINEL) {
                $analysis = $aborted['analysis'];
                if (($analysis['context_status'] ?? '') === 'ok' && ($analysis['status'] ?? '') === 'ready' && !empty($analysis['candidates'])) {
                    self::rememberPreview($analysis);
                }
                $aborted['analysis'] = self::publicAnalysis($analysis);
                return $aborted;
            }

            $fresh = self::preview($buyer, $orderCode, $requestedItemId, $queryState);
            return [
                'ok' => false,
                'stale' => false,
                'analysis' => $fresh,
                'stale_reasons' => [],
                'errors' => [$e->getMessage()],
            ];
        }
    }

    /** @return array<string, mixed> */
    private static function analyze(array $buyer, array $context, array $queryState, ShoppingCart $cart): array
    {
        $cartSnapshot = $cart->cartSnapshot();
        $cartQuote = $cart->quote();
        $buyerOffer = self::resolveBuyerOffer($buyer, (int) $cartQuote['subtotal']);

        $base = [
            'context_status' => 'ok',
            'order' => $context['order'],
            'eligible_machines' => $context['eligible_machines'],
            'machine' => $context['machine'],
            'parts' => $context['parts'],
            'query' => $queryState,
            'cart' => $cartSnapshot,
            'buyer_offer' => $buyerOffer['meta'],
            'verify_reasons' => [],
            'shortage_reasons' => [],
            'empty_reason' => '',
            'min_verified_price' => null,
            'candidates' => [],
            'token' => '',
            'nonce' => '',
        ];

        if ($queryState['modified']) {
            $result = array_replace($base, ['status' => 'modified']);
            return self::attachCanonical($buyer, $result);
        }

        if ($queryState['budget_error'] !== '') {
            $result = array_replace($base, ['status' => 'invalid_input']);
            return self::attachCanonical($buyer, $result);
        }

        $eval = $queryState['need'] === 'gpu'
            ? self::evaluateGpu($context['parts'], $queryState['budget'], $cart, $cartSnapshot, $buyerOffer)
            : self::evaluateRam($context['parts'], $queryState['budget'], $cart, $cartSnapshot, $buyerOffer);

        $result = array_replace($base, $eval);
        return self::attachCanonical($buyer, $result);
    }

    /** @return array<string, mixed> */
    private static function evaluateRam(
        array $parts,
        int $budget,
        ShoppingCart $cart,
        array $cartSnapshot,
        array $buyerOffer
    ): array {
        $board = self::firstPartBySlot($parts, 'mainboard');
        $ramParts = self::partsBySlot($parts, 'ram');
        $retainedOthers = self::retainedLabelsExcluding($parts, ['ram']);

        $verifyReasons = [];
        if (!$board) {
            $verifyReasons[] = 'Hóa đơn thiếu thông tin bo mạch chủ nên chưa thể xác nhận chuẩn RAM và số khe hỗ trợ.';
        } elseif (!$board['specs_verified']) {
            array_push($verifyReasons, ...self::partVerifyMessages($board));
        }

        if (!$ramParts) {
            $verifyReasons[] = 'Hóa đơn thiếu thông tin bộ nhớ RAM gốc nên chưa thể đối chiếu khe trống và mức nâng cấp.';
        } else {
            foreach ($ramParts as $ram) {
                if (!$ram['specs_verified']) {
                    array_push($verifyReasons, ...self::partVerifyMessages($ram));
                }
            }
        }

        $boardRamType = null;
        $boardSlots = null;
        $boardMaxGb = null;
        if ($board && $board['specs_verified']) {
            $rawType = PcUpgradeCatalog::specSingleText($board['specs'], 'ram_type');
            $boardRamType = $rawType !== null ? strtoupper($rawType) : null;
            $boardSlots = PcUpgradeCatalog::specPositiveInt($board['specs'], 'ram_slots');
            $boardMaxGb = PcUpgradeCatalog::specPositiveNumber($board['specs'], 'ram_max_gb');
            if ($boardRamType === null || $boardSlots === null || $boardMaxGb === null) {
                $verifyReasons[] = 'Bo mạch chủ (' . $board['snapshot_sku'] . ') thiếu thông số chuẩn RAM, số khe cắm hoặc dung lượng tối đa.';
            }
        }

        $existingDimms = 0;
        $existingTotalGb = 0.0;
        $existingTotalKits = 0;
        foreach ($ramParts as $ram) {
            if (!$ram['specs_verified']) {
                continue;
            }
            $rTypeRaw = PcUpgradeCatalog::specSingleText($ram['specs'], 'ram_type');
            $rType = $rTypeRaw !== null ? strtoupper($rTypeRaw) : null;
            $rMod = PcUpgradeCatalog::specPositiveInt($ram['specs'], 'ram_modules_per_kit');
            $rCap = PcUpgradeCatalog::specPositiveNumber($ram['specs'], 'ram_capacity_gb');
            if ($rType === null || $rMod === null || $rCap === null) {
                $verifyReasons[] = 'RAM gốc (' . $ram['snapshot_sku'] . ') thiếu thông số chuẩn RAM, số thanh mỗi kit hoặc dung lượng GB.';
                continue;
            }
            if ($boardRamType !== null && $rType !== $boardRamType) {
                $verifyReasons[] = 'Chuẩn RAM gốc (' . $rType . ') không khớp với bo mạch chủ (' . $boardRamType . ').';
            }
            $existingDimms += $ram['per_machine_qty'] * $rMod;
            $existingTotalGb += $ram['per_machine_qty'] * $rCap;
            $existingTotalKits += $ram['per_machine_qty'];
        }

        if ($verifyReasons !== []) {
            return [
                'status' => 'verify',
                'verify_reasons' => array_values(array_unique($verifyReasons)),
            ];
        }

        $expectedForm = PcUpgradeCatalog::expectedRamFormFactor($board, $ramParts);
        $activeRams = PcUpgradeCatalog::loadActiveCandidatesBySlot('ram');
        $inStockMatches = [];
        $shortageReasons = [];
        $unverifiedSkipped = 0;

        // 1. Check same-kit additive upgrade for each distinct existing RAM SKU.
        $seenExistingSkus = [];
        $oldRamSummaries = array_map(
            static fn (array $r): string => $r['snapshot_name'] . ' (' . $r['snapshot_sku'] . ') × ' . $r['per_machine_qty'],
            $ramParts
        );
        foreach ($ramParts as $oldRam) {
            $oldSku = $oldRam['snapshot_sku'];
            if (isset($seenExistingSkus[$oldSku])) {
                continue;
            }
            $seenExistingSkus[$oldSku] = true;
            if (!$oldRam['is_active_for_purchase'] || !isset($activeRams[$oldSku])) {
                continue;
            }
            $cand = $activeRams[$oldSku];
            $meta = self::extractRamCandidateMeta($cand, $boardRamType, $expectedForm);
            if ($meta['unverified']) {
                $unverifiedSkipped++;
                continue;
            }
            if (!$meta['compatible']) {
                continue;
            }
            $projDimms = $existingDimms + $meta['modules'];
            $projGb = $existingTotalGb + $meta['capacity_gb'];
            if ($projDimms > $boardSlots || $projGb > $boardMaxGb) {
                continue;
            }

            $offer = $cart->availabilityWithCart($cand['sku'], $cartSnapshot);
            if (!$offer) {
                continue;
            }
            if ($offer['is_showroom'] || $offer['standalone_stock'] < 1 || $offer['max_additional'] < 1) {
                $shortageReasons[] = self::shortageText($cand['product_name'], $cand['sku'], $offer, 1);
                continue;
            }

            $inStockMatches[] = self::buildRamCandidate(
                $cand,
                $offer,
                $buyerOffer,
                'add',
                true,
                $meta,
                $existingDimms,
                $existingTotalGb,
                $existingTotalKits,
                $boardSlots,
                $boardMaxGb,
                $boardRamType,
                $oldRamSummaries,
                $retainedOthers
            );
        }

        // 2. Check 1-kit replacement alternatives giving net capacity improvement.
        foreach ($activeRams as $cand) {
            $meta = self::extractRamCandidateMeta($cand, $boardRamType, $expectedForm);
            if ($meta['unverified']) {
                $unverifiedSkipped++;
                continue;
            }
            if (!$meta['compatible']) {
                continue;
            }
            if ($meta['modules'] > $boardSlots || $meta['capacity_gb'] > $boardMaxGb) {
                continue;
            }
            if ($meta['capacity_gb'] <= $existingTotalGb) {
                continue;
            }

            $offer = $cart->availabilityWithCart($cand['sku'], $cartSnapshot);
            if (!$offer) {
                continue;
            }
            if ($offer['is_showroom'] || $offer['standalone_stock'] < 1 || $offer['max_additional'] < 1) {
                $shortageReasons[] = self::shortageText($cand['product_name'], $cand['sku'], $offer, 1);
                continue;
            }

            $inStockMatches[] = self::buildRamCandidate(
                $cand,
                $offer,
                $buyerOffer,
                'replace',
                false,
                $meta,
                $existingDimms,
                $existingTotalGb,
                $existingTotalKits,
                $boardSlots,
                $boardMaxGb,
                $boardRamType,
                $oldRamSummaries,
                $retainedOthers
            );
        }

        return self::finalizeCandidates(
            $inStockMatches,
            $budget,
            $shortageReasons,
            $unverifiedSkipped,
            'Không có kit RAM nâng cấp phù hợp hơn cấu hình hiện tại (' . self::fmtNum($existingTotalGb) . ' GB / ' . $existingDimms . ' thanh trên tối đa ' . $boardSlots . ' khe ' . $boardRamType . ').',
            'Các kit RAM tương thích hiện chưa đủ thông số kỹ thuật để xác nhận tự động.'
        );
    }

    /** @return array<string, mixed> */
    private static function evaluateGpu(
        array $parts,
        int $budget,
        ShoppingCart $cart,
        array $cartSnapshot,
        array $buyerOffer
    ): array {
        $vga = self::firstPartBySlot($parts, 'vga');
        $cpu = self::firstPartBySlot($parts, 'cpu');
        $psu = self::firstPartBySlot($parts, 'psu');
        $case = self::firstPartBySlot($parts, 'case');
        $retainedOthers = self::retainedLabelsExcluding($parts, ['vga']);

        $verifyReasons = [];
        foreach (['vga' => 'Card đồ họa', 'cpu' => 'CPU', 'psu' => 'Nguồn PSU', 'case' => 'Vỏ máy'] as $slot => $label) {
            $part = self::firstPartBySlot($parts, $slot);
            if (!$part) {
                $verifyReasons[] = 'Hóa đơn thiếu thông tin ' . $label . ' nên chưa thể xác nhận tương thích GPU.';
            } elseif (!$part['specs_verified']) {
                array_push($verifyReasons, ...self::partVerifyMessages($part));
            }
        }

        $oldVramRaw = ($vga && $vga['specs_verified']) ? PcUpgradeCatalog::specValues($vga['specs'], 'vram_gb') : [];
        $oldRankRaw = ($vga && $vga['specs_verified']) ? PcUpgradeCatalog::specValues($vga['specs'], 'gpu_tier_rank') : [];
        $oldVram = ($vga && $vga['specs_verified']) ? PcUpgradeCatalog::specPositiveNumber($vga['specs'], 'vram_gb') : null;
        $oldTier = ($vga && $vga['specs_verified']) ? PcUpgradeCatalog::parseGpuTier($vga['specs']) : null;
        if ($vga && $vga['specs_verified']) {
            if ($oldVramRaw !== [] && $oldVram === null) {
                $verifyReasons[] = 'Card đồ họa hiện tại (' . $vga['snapshot_sku'] . ') có thông số VRAM không hợp lệ.';
            }
            if ($oldRankRaw !== [] && $oldTier === null) {
                $verifyReasons[] = 'Card đồ họa hiện tại (' . $vga['snapshot_sku'] . ') có thông số hạng GPU không hợp lệ.';
            }
            if ($oldVram === null && $oldTier === null) {
                $verifyReasons[] = 'Card đồ họa hiện tại (' . $vga['snapshot_sku'] . ') thiếu thông số VRAM hoặc hạng GPU hợp lệ để đối chiếu nâng cấp.';
            }
        }

        $cpuTdp = ($cpu && $cpu['specs_verified']) ? PcUpgradeCatalog::specPositiveNumber($cpu['specs'], 'tdp_watt') : null;
        if ($cpu && $cpu['specs_verified'] && $cpuTdp === null) {
            $verifyReasons[] = 'CPU (' . $cpu['snapshot_sku'] . ') thiếu thông số TDP (W) để tính công suất nguồn dự phòng.';
        }

        $psuWatt = ($psu && $psu['specs_verified']) ? PcUpgradeCatalog::specPositiveNumber($psu['specs'], 'psu_wattage') : null;
        $psuConn = ($psu && $psu['specs_verified']) ? PcUpgradeCatalog::parseConnectors($psu['specs'], 'psu') : ['known' => false];
        if ($psu && $psu['specs_verified'] && $psuWatt === null) {
            $verifyReasons[] = 'Nguồn (' . $psu['snapshot_sku'] . ') thiếu thông số công suất (W).';
        }
        if ($psu && $psu['specs_verified'] && empty($psuConn['known'])) {
            $verifyReasons[] = 'Nguồn (' . $psu['snapshot_sku'] . ') thiếu thông số đầu cấp nguồn PCIe nên chưa thể xác nhận lắp vừa dây nguồn GPU.';
        }

        $caseMaxLen = ($case && $case['specs_verified']) ? PcUpgradeCatalog::specPositiveNumber($case['specs'], 'gpu_max_length_mm') : null;
        if ($case && $case['specs_verified'] && $caseMaxLen === null) {
            $verifyReasons[] = 'Vỏ máy (' . $case['snapshot_sku'] . ') thiếu thông số chiều dài VGA tối đa (mm).';
        }

        if ($verifyReasons !== []) {
            return [
                'status' => 'verify',
                'verify_reasons' => array_values(array_unique($verifyReasons)),
            ];
        }

        $activeVgas = PcUpgradeCatalog::loadActiveCandidatesBySlot('vga');
        $inStockMatches = [];
        $shortageReasons = [];
        $unverifiedSkipped = 0;

        foreach ($activeVgas as $cand) {
            if ($cand['sku'] === $vga['snapshot_sku']) {
                continue;
            }
            $candLen = PcUpgradeCatalog::specPositiveNumber($cand['specs'], 'gpu_length_mm');
            $candTdp = PcUpgradeCatalog::specPositiveNumber($cand['specs'], 'tdp_watt');
            $candVramRaw = PcUpgradeCatalog::specValues($cand['specs'], 'vram_gb');
            $candRankRaw = PcUpgradeCatalog::specValues($cand['specs'], 'gpu_tier_rank');
            $candVram = PcUpgradeCatalog::specPositiveNumber($cand['specs'], 'vram_gb');
            $candTier = PcUpgradeCatalog::parseGpuTier($cand['specs']);
            $candConn = PcUpgradeCatalog::parseConnectors($cand['specs'], 'gpu');

            $invalidNumericSpec = ($candVramRaw !== [] && $candVram === null)
                || ($candRankRaw !== [] && $candTier === null);
            if ($invalidNumericSpec || $candLen === null || $candTdp === null || empty($candConn['known']) || ($candVram === null && $candTier === null)) {
                $unverifiedSkipped++;
                continue;
            }

            if ($candLen > $caseMaxLen) {
                continue;
            }
            $requiredPsuW = $cpuTdp + $candTdp + 150.0;
            if ($requiredPsuW > $psuWatt) {
                continue;
            }
            if (!PcUpgradeCatalog::connectorsMatch($psuConn, $candConn)) {
                continue;
            }

            $vramDelta = 0.0;
            if ($oldVram !== null && $candVram !== null) {
                $vramDelta = $candVram - $oldVram;
                if ($vramDelta < 0) {
                    continue;
                }
            } elseif ($oldVram !== null || $candVram !== null) {
                // Missing VRAM on one side: avoid unverified VRAM regression.
                continue;
            }

            $tierDelta = PcUpgradeCatalog::compareGpuTier($oldTier, $candTier);
            if ($vramDelta <= 0.0 && $tierDelta <= 0) {
                continue;
            }

            $offer = $cart->availabilityWithCart($cand['sku'], $cartSnapshot);
            if (!$offer) {
                continue;
            }
            if ($offer['is_showroom'] || $offer['standalone_stock'] < 1 || $offer['max_additional'] < 1) {
                $shortageReasons[] = self::shortageText($cand['product_name'], $cand['sku'], $offer, 1);
                continue;
            }

            $inStockMatches[] = self::buildGpuCandidate(
                $cand,
                $offer,
                $buyerOffer,
                $vga,
                $oldVram,
                $candVram,
                $vramDelta,
                $oldTier,
                $candTier,
                $tierDelta,
                $candLen,
                $caseMaxLen,
                $cpuTdp,
                $candTdp,
                $requiredPsuW,
                $psuWatt,
                $candConn,
                $psuConn,
                $retainedOthers
            );
        }

        return self::finalizeCandidates(
            $inStockMatches,
            $budget,
            $shortageReasons,
            $unverifiedSkipped,
            'Không tìm thấy VGA nâng cấp phù hợp đồng thời chiều dài vỏ máy (≤ ' . self::fmtNum($caseMaxLen) . ' mm), nguồn (' . self::fmtNum($psuWatt) . ' W, ' . $psuConn['label'] . ') và cao hơn card hiện tại.',
            'Các mẫu VGA trong danh mục chưa đủ thông số kỹ thuật (chiều dài, TDP hoặc đầu cấp nguồn PCIe) để xác nhận tự động.'
        );
    }

    /** @return array<string, mixed> */
    private static function extractRamCandidateMeta(array $cand, string $boardRamType, ?string $expectedForm): array
    {
        $rawType = PcUpgradeCatalog::specSingleText($cand['specs'], 'ram_type');
        $type = $rawType !== null ? strtoupper($rawType) : null;
        $modules = PcUpgradeCatalog::specPositiveInt($cand['specs'], 'ram_modules_per_kit');
        $cap = PcUpgradeCatalog::specPositiveNumber($cand['specs'], 'ram_capacity_gb');
        $speed = PcUpgradeCatalog::specPositiveNumber($cand['specs'], 'ram_speed_mt_s');
        $form = PcUpgradeCatalog::ramFormFactor($cand['specs']);

        if ($type === null || $modules === null || $cap === null) {
            return ['unverified' => true, 'compatible' => false];
        }
        if ($type !== $boardRamType) {
            return ['unverified' => false, 'compatible' => false];
        }
        if ($form !== null && $expectedForm !== null && $form !== $expectedForm) {
            return ['unverified' => false, 'compatible' => false];
        }
        return [
            'unverified' => false,
            'compatible' => true,
            'ram_type' => $type,
            'modules' => $modules,
            'capacity_gb' => $cap,
            'speed_mt_s' => $speed,
            'ram_form' => $form,
        ];
    }

    /** @return array<string, mixed> */
    private static function buildRamCandidate(
        array $cand,
        array $offer,
        array $buyerOffer,
        string $mode,
        bool $isSameKitAdd,
        array $meta,
        int $existingDimms,
        float $existingTotalGb,
        int $existingTotalKits,
        int $boardSlots,
        float $boardMaxGb,
        string $boardRamType,
        array $oldRamSummaries,
        array $retainedOthers
    ): array {
        $pricing = self::priceCandidate((float) $offer['unit_price'], 1, $buyerOffer);
        $projDimms = $mode === 'add' ? ($existingDimms + $meta['modules']) : $meta['modules'];
        $projGb = $mode === 'add' ? ($existingTotalGb + $meta['capacity_gb']) : $meta['capacity_gb'];
        $netGainGb = $projGb - $existingTotalGb;

        $keepList = $mode === 'add'
            ? array_merge(array_map(static fn (string $s): string => $s . ' (0 ₫)', $oldRamSummaries), $retainedOthers)
            : $retainedOthers;
        $addList = $mode === 'add'
            ? [$cand['product_name'] . ' (' . $cand['sku'] . ') × 1']
            : [];
        $replaceList = $mode === 'replace'
            ? [implode(' + ', $oldRamSummaries) . ' → ' . $cand['product_name'] . ' (' . $cand['sku'] . ') × 1']
            : [];

        $evidence = [
            'Dung lượng RAM: ' . self::fmtNum($existingTotalGb) . ' GB → ' . self::fmtNum($projGb) . ' GB (+' . self::fmtNum($netGainGb) . ' GB)',
            'Số khe cắm: ' . $existingDimms . ' → ' . $projDimms . ' / ' . $boardSlots . ' khe (' . $boardRamType . ')',
            'Giới hạn bo mạch: ' . self::fmtNum($projGb) . ' GB ≤ ' . self::fmtNum($boardMaxGb) . ' GB',
        ];
        if ($meta['ram_form'] !== null) {
            $evidence[] = 'Chuẩn chân cắm: ' . $meta['ram_form'];
        }
        if ($meta['speed_mt_s'] !== null) {
            $evidence[] = 'Tốc độ bus: ' . self::fmtNum($meta['speed_mt_s']) . ' MT/s';
        }

        $advisories = [];
        if ($mode === 'replace') {
            $advisories[] = $existingTotalKits > 1
                ? 'Phương án thay thế gỡ toàn bộ ' . $existingTotalKits . ' kit RAM cũ (' . self::fmtNum($existingTotalGb) . ' GB / ' . $existingDimms . ' thanh) trên cấu hình dự kiến; chỉ thêm và tính tiền 1 kit mới.'
                : 'Phương án thay thế gỡ kit RAM cũ trên cấu hình dự kiến; linh kiện cũ không bị tính tiền.';
        }
        $jedecBase = $boardRamType === 'DDR5' ? 4800 : 3200;
        if ($meta['speed_mt_s'] !== null && $meta['speed_mt_s'] > $jedecBase) {
            $advisories[] = 'RAM ' . self::fmtNum($meta['speed_mt_s']) . ' MT/s cần bật XMP/EXPO và kiểm tra QVL của bo mạch chủ.';
        }

        return self::assembleCandidateDto($cand, $offer, $pricing, [
            'candidate_key' => $mode . ':' . $cand['sku'] . ':1',
            'mode' => $mode,
            'is_same_kit_add' => $isSameKitAdd,
            'add_qty' => 1,
            'net_gain_gb' => $netGainGb,
            'vram_delta' => 0.0,
            'tier_delta' => 0,
            'improvement_label' => '+' . self::fmtNum($netGainGb) . ' GB RAM (' . self::fmtNum($projGb) . ' GB / ' . $projDimms . ' DIMM)',
            'projected_summary' => self::fmtNum($projGb) . ' GB / ' . $projDimms . ' DIMM',
            'change_summary' => ['keep' => $keepList, 'add' => $addList, 'replace' => $replaceList],
            'evidence' => $evidence,
            'advisories' => $advisories,
            'compat_signature' => self::hashCompat([
                'need' => 'ram',
                'mode' => $mode,
                'sku' => $cand['sku'],
                'board_type' => $boardRamType,
                'board_slots' => $boardSlots,
                'board_max_gb' => $boardMaxGb,
                'existing_gb' => $existingTotalGb,
                'existing_dimms' => $existingDimms,
                'cand_modules' => $meta['modules'],
                'cand_cap' => $meta['capacity_gb'],
                'cand_form' => $meta['ram_form'],
            ]),
        ]);
    }

    /** @return array<string, mixed> */
    private static function buildGpuCandidate(
        array $cand,
        array $offer,
        array $buyerOffer,
        array $oldVga,
        ?float $oldVram,
        ?float $candVram,
        float $vramDelta,
        ?array $oldTier,
        ?array $candTier,
        int $tierDelta,
        float $candLen,
        float $caseMaxLen,
        float $cpuTdp,
        float $candTdp,
        float $requiredPsuW,
        float $psuWatt,
        array $candConn,
        array $psuConn,
        array $retainedOthers
    ): array {
        $pricing = self::priceCandidate((float) $offer['unit_price'], 1, $buyerOffer);
        $evidence = [];
        $improvementParts = [];

        if ($vramDelta > 0 && $oldVram !== null && $candVram !== null) {
            $evidence[] = 'VRAM: ' . self::fmtNum($oldVram) . ' GB → ' . self::fmtNum($candVram) . ' GB (+' . self::fmtNum($vramDelta) . ' GB)';
            $improvementParts[] = '+' . self::fmtNum($vramDelta) . ' GB VRAM (' . self::fmtNum($candVram) . ' GB)';
        } elseif ($candVram !== null) {
            $evidence[] = 'VRAM: ' . self::fmtNum($candVram) . ' GB';
        }
        if ($tierDelta > 0 && $oldTier && $candTier) {
            $evidence[] = 'Phân cấp GPU: ' . $oldTier['label'] . ' → ' . $candTier['label'];
            $improvementParts[] = $candTier['label'];
        }
        $evidence[] = 'Chiều dài: ' . self::fmtNum($candLen) . ' mm ≤ ' . self::fmtNum($caseMaxLen) . ' mm (Vỏ máy)';
        $evidence[] = 'Công suất dự kiến: CPU ' . self::fmtNum($cpuTdp) . ' W + GPU ' . self::fmtNum($candTdp) . ' W + 150 W = ' . self::fmtNum($requiredPsuW) . ' W ≤ ' . self::fmtNum($psuWatt) . ' W (Nguồn)';
        $evidence[] = 'Đầu cấp nguồn: ' . $candConn['label'] . ' (Nguồn: ' . $psuConn['label'] . ')';

        $oldLabel = $oldVga['snapshot_name'] . ' (' . $oldVga['snapshot_sku'] . ')';
        return self::assembleCandidateDto($cand, $offer, $pricing, [
            'candidate_key' => 'replace:' . $cand['sku'] . ':1',
            'mode' => 'replace',
            'is_same_kit_add' => false,
            'add_qty' => 1,
            'net_gain_gb' => 0.0,
            'vram_delta' => $vramDelta,
            'tier_delta' => $tierDelta,
            'improvement_label' => $improvementParts ? implode(' · ', $improvementParts) : 'Nâng cấp GPU tương thích',
            'projected_summary' => ($candVram !== null ? self::fmtNum($candVram) . ' GB VRAM · ' : '') . self::fmtNum($requiredPsuW) . ' W / ' . self::fmtNum($psuWatt) . ' W',
            'change_summary' => [
                'keep' => $retainedOthers,
                'add' => [],
                'replace' => [$oldLabel . ' → ' . $cand['product_name'] . ' (' . $cand['sku'] . ') × 1'],
            ],
            'evidence' => $evidence,
            'advisories' => ['Thay card đồ họa cũ trên cấu hình dự kiến; chỉ thêm và tính tiền card đồ họa mới vào giỏ hàng.'],
            'compat_signature' => self::hashCompat([
                'need' => 'gpu',
                'sku' => $cand['sku'],
                'vram_delta' => $vramDelta,
                'tier_delta' => $tierDelta,
                'cand_len' => $candLen,
                'case_max_len' => $caseMaxLen,
                'req_w' => $requiredPsuW,
                'psu_w' => $psuWatt,
                'cand_conn' => $candConn,
                'psu_conn' => $psuConn,
            ]),
        ]);
    }

    /** @return array<string, mixed> */
    private static function assembleCandidateDto(array $cand, array $offer, array $pricing, array $extra): array
    {
        return $extra + [
            'variant_id' => $cand['variant_id'],
            'sku' => $cand['sku'],
            'product_name' => $cand['product_name'],
            'variant_name' => $cand['variant_name'],
            'image_url' => $cand['image_url'],
            'product_url' => 'product.php?' . http_build_query([
                'slug' => $cand['product_slug'],
                'sku' => $cand['sku'],
            ]),
            'unit_price' => $pricing['unit_price'],
            'regular_price' => (int) round((float) $offer['regular_price']),
            'list_price' => (int) round((float) $offer['list_price']),
            'raw_total' => $pricing['raw_total'],
            'offer_discount' => $pricing['offer_discount'],
            'offer_label' => $pricing['offer_label'],
            'effective_total' => $pricing['effective_total'],
            'flash_sale' => $offer['flash_sale'],
            'flash_quota_exhausted' => $offer['flash_quota_exhausted'],
            'stock_total' => $offer['standalone_stock'],
            'in_cart_qty' => $offer['in_cart_qty'],
            'max_additional' => $offer['max_additional'],
        ];
    }

    /** @return array<string, mixed> */
    private static function finalizeCandidates(
        array $inStockMatches,
        int $budget,
        array $shortageReasons,
        int $unverifiedSkipped,
        string $emptyReason,
        string $verifyFallbackReason
    ): array {
        if ($inStockMatches === []) {
            if ($shortageReasons !== []) {
                return [
                    'status' => 'shortage',
                    'shortage_reasons' => array_values(array_unique($shortageReasons)),
                ];
            }
            if ($unverifiedSkipped > 0) {
                return [
                    'status' => 'verify',
                    'verify_reasons' => [$verifyFallbackReason],
                ];
            }
            return [
                'status' => 'empty',
                'empty_reason' => $emptyReason,
            ];
        }

        usort($inStockMatches, self::compareCandidates(...));
        $minVerifiedPrice = min(array_column($inStockMatches, 'effective_total'));

        $withinBudget = array_values(array_filter(
            $inStockMatches,
            static fn (array $c): bool => $c['effective_total'] <= $budget
        ));
        if ($withinBudget === []) {
            return [
                'status' => 'over_budget',
                'min_verified_price' => $minVerifiedPrice,
            ];
        }

        return [
            'status' => 'ready',
            'min_verified_price' => $minVerifiedPrice,
            'candidates' => array_slice($withinBudget, 0, self::MAX_CANDIDATES),
        ];
    }

    private static function compareCandidates(array $a, array $b): int
    {
        return ($a['is_same_kit_add'] ? 0 : 1) <=> ($b['is_same_kit_add'] ? 0 : 1)
            ?: $b['net_gain_gb'] <=> $a['net_gain_gb']
            ?: (($b['vram_delta'] > 0 ? 1 : 0) <=> ($a['vram_delta'] > 0 ? 1 : 0))
            ?: $b['vram_delta'] <=> $a['vram_delta']
            ?: $b['tier_delta'] <=> $a['tier_delta']
            ?: $a['effective_total'] <=> $b['effective_total']
            ?: strcmp($a['sku'], $b['sku']);
    }

    /** @return array{promo: ?array, cart_subtotal: int, meta: array<string, mixed>} */
    private static function resolveBuyerOffer(array $buyer, int $cartSubtotal): array
    {
        $promo = ($buyer['role'] ?? '') === 'NV'
            ? PromotionModel::activeAutoRolePromotion(UserModel::roleIdByCode('NV'))
            : null;
        return [
            'promo' => $promo,
            'cart_subtotal' => $cartSubtotal,
            'meta' => [
                'promo_id' => $promo['id'] ?? null,
                'promo_name' => $promo['name'] ?? null,
                'cart_subtotal' => $cartSubtotal,
            ],
        ];
    }

    /** @return array{unit_price: int, raw_total: int, offer_discount: int, offer_label: string, effective_total: int} */
    private static function priceCandidate(float $unitPrice, int $qty, array $buyerOffer): array
    {
        $unit = (int) round($unitPrice);
        $rawTotal = $unit * $qty;
        $promo = $buyerOffer['promo'];
        $cartSub = (int) $buyerOffer['cart_subtotal'];

        $before = self::computeRolePromoDiscount($promo, $cartSub);
        $after = self::computeRolePromoDiscount($promo, $cartSub + $rawTotal);
        $discount = max(0, min($rawTotal, $after - $before));

        return [
            'unit_price' => $unit,
            'raw_total' => $rawTotal,
            'offer_discount' => $discount,
            'offer_label' => $discount > 0 && !empty($promo['name']) ? (string) $promo['name'] : '',
            'effective_total' => $rawTotal - $discount,
        ];
    }

    private static function computeRolePromoDiscount(?array $promo, int $subtotal): int
    {
        if (!$promo || $subtotal <= 0 || $subtotal < (float) ($promo['min_order_amount'] ?? 0)) {
            return 0;
        }
        $disc = (int) round((float) ($promo['discount_value'] ?? 0));
        if (($promo['discount_type'] ?? '') === 'percent') {
            $cap = $promo['max_discount_amount'] !== null
                ? (int) round((float) $promo['max_discount_amount'])
                : $subtotal;
            $disc = min((int) round($subtotal * (float) $promo['discount_value'] / 100), $cap);
        }
        return max(0, min($subtotal, $disc));
    }

    private static function attachCanonical(array $buyer, array $analysis): array
    {
        $cartItems = $analysis['cart']['items'] ?? [];
        ksort($cartItems);

        $canonical = [
            'buyer_id' => (int) $buyer['id'],
            'buyer_role' => (string) ($buyer['role'] ?? 'KH'),
            'order_id' => (int) $analysis['order']['id'],
            'order_code' => (string) $analysis['order']['order_code'],
            'order_item_id' => (int) $analysis['machine']['order_item_id'],
            'order_status' => (string) $analysis['order']['order_status'],
            'payment_status' => (string) $analysis['order']['payment_status'],
            'returned' => !empty($analysis['order']['returned_at']),
            'need' => (string) $analysis['query']['need'],
            'budget' => (int) $analysis['query']['budget'],
            'modified' => (bool) $analysis['query']['modified'],
            'status' => (string) $analysis['status'],
            'cart_id' => (int) ($analysis['cart']['cart_id'] ?? 0),
            'cart_version' => (int) ($analysis['cart']['version'] ?? 0),
            'cart_items' => $cartItems,
            'offer_promo_id' => $analysis['buyer_offer']['promo_id'] ?? null,
            'cart_subtotal' => (int) ($analysis['buyer_offer']['cart_subtotal'] ?? 0),
            'candidates' => array_map(static fn (array $c): array => [
                'candidate_key' => $c['candidate_key'],
                'mode' => $c['mode'],
                'variant_id' => $c['variant_id'],
                'sku' => $c['sku'],
                'add_qty' => $c['add_qty'],
                'unit_price' => $c['unit_price'],
                'raw_total' => $c['raw_total'],
                'offer_discount' => $c['offer_discount'],
                'effective_total' => $c['effective_total'],
                'flash_sale_item_id' => $c['flash_sale']['id'] ?? null,
                'flash_remaining' => $c['flash_sale']['remaining'] ?? null,
                'stock_total' => $c['stock_total'],
                'max_additional' => $c['max_additional'],
                'compat_signature' => $c['compat_signature'],
            ], $analysis['candidates']),
        ];

        $canonicalJson = self::encodeCanonical($canonical);
        $nonce = bin2hex(random_bytes(16));
        $token = $analysis['status'] === 'ready' && !empty($analysis['candidates'])
            ? self::signPreview($nonce, $canonicalJson, self::signingSecret())
            : '';

        return array_replace($analysis, [
            'token' => $token,
            'nonce' => $nonce,
            'canonical' => $canonical,
            'canonical_json' => $canonicalJson,
        ]);
    }

    /** @return array<string, mixed> */
    private static function parseConfirmPayload(array $post): array
    {
        $token = is_string($post['preview_token'] ?? null) ? trim($post['preview_token']) : '';
        $candidateKey = is_string($post['candidate_key'] ?? null) ? trim($post['candidate_key']) : '';
        $rawUnit = is_scalar($post['quoted_unit_price'] ?? null) ? trim((string) $post['quoted_unit_price']) : '';
        $rawTotal = is_scalar($post['quoted_total'] ?? null) ? trim((string) $post['quoted_total']) : '';
        $rawQty = is_scalar($post['quoted_qty'] ?? null) ? trim((string) $post['quoted_qty']) : '';

        return [
            'token' => $token,
            'candidate_key' => $candidateKey,
            'quoted_unit_price' => preg_match('/^[0-9]{1,12}$/D', $rawUnit) === 1 ? (int) $rawUnit : null,
            'quoted_total' => preg_match('/^[0-9]{1,12}$/D', $rawTotal) === 1 ? (int) $rawTotal : null,
            'quoted_qty' => preg_match('/^[1-9][0-9]{0,2}$/D', $rawQty) === 1 ? (int) $rawQty : null,
        ];
    }

    /** @return string[] */
    private static function validateConfirmCandidate(array $parsed, array $queryState, array $live, ?array $selected): array
    {
        if ($queryState['modified']) {
            return ['Không thể thêm gợi ý nâng cấp khi máy đã được đánh dấu thay đổi linh kiện ngoài hóa đơn.'];
        }
        if ($queryState['budget_error'] !== '') {
            return [$queryState['budget_error']];
        }
        if ($live['status'] !== 'ready' || !$selected) {
            return ['Phương án nâng cấp đã chọn không còn khả dụng theo dữ liệu mới nhất.'];
        }
        if ($parsed['quoted_qty'] !== $selected['add_qty']
            || $parsed['quoted_unit_price'] !== $selected['unit_price']
            || $parsed['quoted_total'] !== $selected['effective_total']) {
            return ['Giá bán hoặc số lượng của phương án đã thay đổi so với thông tin bạn xác nhận.'];
        }
        if ($selected['max_additional'] < $selected['add_qty']) {
            return ['Tồn kho hoặc hạn mức Flash Sale của ' . $selected['sku'] . ' hiện không đủ để thêm vào giỏ.'];
        }
        return [];
    }

    private static function findCandidateByKey(array $candidates, string $key): ?array
    {
        foreach ($candidates as $cand) {
            if ($cand['candidate_key'] === $key) {
                return $cand;
            }
        }
        return null;
    }

    private static function lookupSnapshot(
        string $token,
        int $buyerId,
        int $orderId,
        int $orderItemId,
        string $secret
    ): array {
        $bag = $_SESSION[self::SESSION_KEY] ?? null;
        $entry = ($token !== '' && is_array($bag) && isset($bag[$token]) && is_array($bag[$token]))
            ? $bag[$token]
            : null;
        if ($entry === null) {
            return ['status' => 'absent', 'canonical' => null, 'canonical_json' => ''];
        }

        $nonce = $entry['nonce'] ?? null;
        $canonical = $entry['canonical'] ?? null;
        $expiresAt = (int) ($entry['expires_at'] ?? 0);
        $validShape = preg_match('/^[a-f0-9]{64}$/D', $token) === 1
            && $secret !== ''
            && is_string($nonce) && $nonce !== ''
            && is_array($canonical);
        if (!$validShape) {
            return ['status' => 'invalid', 'canonical' => null, 'canonical_json' => ''];
        }

        $canonicalJson = self::encodeCanonical($canonical);
        $expected = self::signPreview($nonce, $canonicalJson, $secret);
        $owned = ($canonical['buyer_id'] ?? null) === $buyerId
            && ($canonical['order_id'] ?? null) === $orderId
            && ($canonical['order_item_id'] ?? null) === $orderItemId;
        if (!hash_equals($expected, $token) || !$owned) {
            return ['status' => 'invalid', 'canonical' => null, 'canonical_json' => ''];
        }

        if (!empty($entry['consumed'])) {
            return ['status' => 'consumed', 'canonical' => $canonical, 'canonical_json' => $canonicalJson];
        }
        if ($expiresAt > 0 && time() > $expiresAt) {
            return ['status' => 'expired', 'canonical' => $canonical, 'canonical_json' => $canonicalJson];
        }

        return ['status' => 'valid', 'canonical' => $canonical, 'canonical_json' => $canonicalJson];
    }

    private static function rememberPreview(array $analysis): void
    {
        if (empty($analysis['token'])) {
            return;
        }
        if (!isset($_SESSION[self::SESSION_KEY]) || !is_array($_SESSION[self::SESSION_KEY])) {
            $_SESSION[self::SESSION_KEY] = [];
        }
        $now = time();
        $_SESSION[self::SESSION_KEY][$analysis['token']] = [
            'nonce' => $analysis['nonce'],
            'canonical' => $analysis['canonical'],
            'issued_at' => $now,
            'expires_at' => $now + self::PREVIEW_TTL_SECONDS,
            'consumed' => false,
        ];
        if (count($_SESSION[self::SESSION_KEY]) > 12) {
            $_SESSION[self::SESSION_KEY] = array_slice($_SESSION[self::SESSION_KEY], -12, null, true);
        }
    }

    private static function markPreviewConsumed(string $token): void
    {
        if ($token !== '' && isset($_SESSION[self::SESSION_KEY][$token]) && is_array($_SESSION[self::SESSION_KEY][$token])) {
            $_SESSION[self::SESSION_KEY][$token]['consumed'] = true;
        }
    }

    /** @return string[] */
    private static function diffPreviewReasons(
        string $submittedToken,
        array $lookup,
        array $newCanonical,
        ?array $selectedLive,
        array $parsed
    ): array {
        if ($lookup['status'] === 'consumed') {
            return ['Yêu cầu nâng cấp từ phiên xem trước này đã được xác nhận và thêm vào giỏ trước đó. Dữ liệu mới nhất đã được làm mới bên dưới.'];
        }
        if ($lookup['status'] === 'expired') {
            unset($_SESSION[self::SESSION_KEY][$submittedToken]);
            return ['Phiên xem trước đã hết hạn. Dữ liệu giá bán, tồn kho và tương thích mới nhất đã được cập nhật bên dưới.'];
        }
        if ($lookup['status'] === 'absent') {
            return ['Phiên xem trước chưa được cấp hoặc không còn trong phiên làm việc. Vui lòng xem lại phương án mới nhất trước khi xác nhận.'];
        }
        if ($lookup['status'] === 'invalid' || !is_array($lookup['canonical'])) {
            return ['Dữ liệu phiên xem trước không hợp lệ hoặc không khớp máy đã chọn.'];
        }

        $old = $lookup['canonical'];
        $reasons = [];

        if (($old['need'] ?? null) !== $newCanonical['need'] || ($old['budget'] ?? null) !== $newCanonical['budget']) {
            $reasons[] = 'Nhu cầu hoặc ngân sách đã thay đổi so với phiên xem trước.';
        }
        if (($old['cart_id'] ?? null) !== $newCanonical['cart_id']
            || ($old['cart_version'] ?? null) !== $newCanonical['cart_version']
            || ($old['cart_items'] ?? null) !== $newCanonical['cart_items']) {
            $reasons[] = 'Giỏ hàng hiện tại đã thay đổi kể từ lần xem trước.';
        }
        if (($old['offer_promo_id'] ?? null) !== $newCanonical['offer_promo_id']) {
            $reasons[] = 'Ưu đãi áp dụng cho tài khoản vừa cập nhật.';
        }
        if ($old['status'] !== $newCanonical['status']) {
            $reasons[] = 'Trạng thái khả dụng của gợi ý nâng cấp đã thay đổi.';
        }

        $oldByKey = array_column($old['candidates'] ?? [], null, 'candidate_key');
        $oldCand = $oldByKey[$parsed['candidate_key']] ?? null;
        if ($oldCand && $selectedLive) {
            if ($oldCand['effective_total'] !== $selectedLive['effective_total']) {
                $reasons[] = 'Giá mới của ' . $selectedLive['sku'] . ' vừa thay đổi (' . format_vnd($oldCand['effective_total']) . ' → ' . format_vnd($selectedLive['effective_total']) . ').';
            } elseif ($oldCand['max_additional'] !== $selectedLive['max_additional']
                || $oldCand['stock_total'] !== $selectedLive['stock_total']
                || $oldCand['flash_remaining'] !== $selectedLive['flash_remaining']) {
                $reasons[] = 'Tồn kho hoặc hạn mức Flash Sale của ' . $selectedLive['sku'] . ' vừa thay đổi.';
            } elseif ($oldCand['compat_signature'] !== $selectedLive['compat_signature']) {
                $reasons[] = 'Thông số tương thích hoặc trạng thái linh kiện vừa cập nhật.';
            }
        } elseif ($oldCand && !$selectedLive) {
            $reasons[] = 'Phương án ' . $oldCand['sku'] . ' không còn khả dụng hoặc không còn nằm trong ngân sách mới nhất.';
        }

        return $reasons ?: ['Thông tin giá, tồn kho hoặc cấu hình vừa cập nhật. Vui lòng kiểm tra lại và xác nhận lại.'];
    }

    private static function existingSigningSecret(): string
    {
        $secret = $_SESSION[self::SECRET_SESSION_KEY] ?? null;
        return (is_string($secret) && preg_match('/^[a-f0-9]{64}$/D', $secret) === 1) ? $secret : '';
    }

    private static function signingSecret(): string
    {
        $existing = self::existingSigningSecret();
        if ($existing !== '') {
            return $existing;
        }
        $secret = bin2hex(random_bytes(32));
        $_SESSION[self::SECRET_SESSION_KEY] = $secret;
        return $secret;
    }

    private static function encodeCanonical(array $canonical): string
    {
        $json = json_encode($canonical, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
        if (!is_string($json)) {
            throw new DomainException('Không thể mã hóa dữ liệu xem trước nâng cấp.');
        }
        return $json;
    }

    private static function signPreview(string $nonce, string $canonicalJson, string $secret): string
    {
        return hash_hmac('sha256', $nonce . '|' . $canonicalJson, $secret);
    }

    private static function publicAnalysis(array $analysis): array
    {
        unset($analysis['nonce'], $analysis['canonical'], $analysis['canonical_json']);
        return $analysis;
    }

    private static function hashCompat(array $payload): string
    {
        return hash('sha256', self::encodeCanonical($payload));
    }

    private static function firstPartBySlot(array $parts, string $slot): ?array
    {
        foreach ($parts as $part) {
            if ($part['slot_type'] === $slot) {
                return $part;
            }
        }
        return null;
    }

    /** @return array<int, array<string, mixed>> */
    private static function partsBySlot(array $parts, string $slot): array
    {
        return array_values(array_filter(
            $parts,
            static fn (array $p): bool => $p['slot_type'] === $slot
        ));
    }

    /** @return string[] */
    private static function retainedLabelsExcluding(array $parts, array $excludedSlots): array
    {
        $out = [];
        foreach ($parts as $part) {
            if (in_array($part['slot_type'], $excludedSlots, true)) {
                continue;
            }
            $out[] = $part['slot_label'] . ': ' . $part['snapshot_name'] . ' (' . $part['snapshot_sku'] . ')'
                . ($part['per_machine_qty'] > 1 ? ' × ' . $part['per_machine_qty'] : '');
        }
        return $out;
    }

    /** @return string[] */
    private static function partVerifyMessages(array $part): array
    {
        if (!empty($part['unverifiable_reasons'])) {
            return array_map(
                static fn (string $r): string => $part['slot_label'] . ' (' . $part['snapshot_sku'] . '): ' . $r,
                $part['unverifiable_reasons']
            );
        }
        return [$part['slot_label'] . ' (' . $part['snapshot_sku'] . '): Chưa xác minh được thông số gốc.'];
    }

    private static function shortageText(string $name, string $sku, array $offer, int $needed): string
    {
        if (!empty($offer['is_showroom'])) {
            return $name . ' (' . $sku . ') chỉ trưng bày tại showroom.';
        }
        if ($offer['standalone_stock'] < $needed) {
            return $name . ' (' . $sku . ') hiện đã hết hàng trong kho.';
        }
        if (!empty($offer['flash_sale']) && $offer['flash_after_cart'] !== null && $offer['flash_after_cart'] < $needed) {
            return $name . ' (' . $sku . ') đã đạt giới hạn Flash Sale trong giỏ hàng hiện tại.';
        }
        return $name . ' (' . $sku . ') trong giỏ hàng hiện tại đã chạm giới hạn tồn kho khả dụng.';
    }

    private static function fmtNum(int|float $n): string
    {
        $f = (float) $n;
        return floor($f) == $f ? (string) (int) $f : rtrim(rtrim(number_format($f, 2, '.', ''), '0'), '.');
    }
}
