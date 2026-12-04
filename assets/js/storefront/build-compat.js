(function (root, factory) {
  const api = factory();
  if (typeof module !== 'undefined' && module.exports) {
    module.exports = api;
  }
  if (root) {
    root.BuildCompat = api;
    root.checkBuild = api.checkBuild;
  }
})(typeof globalThis !== 'undefined' ? globalThis : this, () => {
  'use strict';

  const MAX_QTY = 999;
  const MAX_CANDIDATES = 3;
  const DEFAULT_SLOT_LABELS = {
    cpu: 'Bộ xử lý',
    mainboard: 'Bo mạch chủ',
    ram: 'Bộ nhớ RAM',
    vga: 'Card đồ họa',
    ssd: 'Ổ SSD',
    hdd: 'Ổ cứng HDD',
    psu: 'Bộ nguồn',
    case: 'Vỏ máy',
    cooler: 'Tản nhiệt CPU',
    fan: 'Quạt thùng máy',
  };

  function values(part, key) {
    const raw = part?.specs?.[key]?.values;
    if (!Array.isArray(raw)) return [];
    return raw.map(v => String(v ?? '').trim()).filter(v => v !== '');
  }

  function number(part, key) {
    const v = values(part, key)[0];
    if (v == null || v === '') return null;
    const n = Number(v);
    return Number.isFinite(n) ? n : null;
  }

  function formatMoney(value) {
    const num = Number(value) || 0;
    const abs = new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 0 }).format(Math.abs(num));
    return (num < 0 ? '−' : '') + abs + ' ₫';
  }

  function formatDelta(delta) {
    if (delta === 0) return '0 ₫ (bằng giá)';
    const abs = new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 0 }).format(Math.abs(delta));
    return (delta > 0 ? '+' : '−') + abs + ' ₫';
  }

  function computeTotal(parts, items) {
    let total = 0;
    for (const [id, rawQty] of Object.entries(items || {})) {
      const qty = Number(rawQty) || 0;
      const part = parts?.[id];
      if (part && qty > 0) total += (Number(part.price) || 0) * qty;
    }
    return total;
  }

  function isPartActive(part) {
    if (!part) return false;
    if (part.active === false || part.is_active === 0 || part.is_active === false) return false;
    return true;
  }

  // Compare effective SKU attributes (including multi-valued EAV support lists).
  function checkBuild(parts, items) {
    const issues = [];
    const rules = [];
    const rulesById = Object.create(null);
    const warnings = [];
    const warningsByKey = Object.create(null);

    const recordRule = rule => {
      rules.push(rule);
      rulesById[rule.id] = rule;
      return rule;
    };

    const report = (level, message, meta = {}) => {
      if (level === 'warning') {
        const key = meta.warningKey || ('warning:' + message);
        if (!warningsByKey[key]) {
          const w = { key, type: meta.warningType || 'advisory', message, ...meta };
          warnings.push(w);
          warningsByKey[key] = w;
        }
      }
      const dedupeMatch = meta.ruleId
        ? issues.some(issue => issue.ruleId === meta.ruleId)
        : issues.some(issue => issue.level === level && issue.message === message);
      if (!dedupeMatch) {
        issues.push({ level, message, ...meta });
      }
    };

    const missing = () => report('warning', 'Một số linh kiện thiếu thông số để đối chiếu.', {
      warningKey: 'missing_specs',
      warningType: 'missing_specs',
    });

    const groups = Object.create(null);
    let unavailableCount = 0;
    for (const [id, rawQty] of Object.entries(items || {})) {
      const qty = Number(rawQty);
      if (!Number.isFinite(qty) || qty <= 0) continue;
      const part = parts?.[id];
      if (!part) {
        unavailableCount++;
        continue;
      }
      (groups[part.slot] ??= []).push({ id: String(part.id ?? id), part, qty });
    }

    const single = slot => groups[slot]?.[0]?.part || null;
    const cpu = single('cpu');
    const board = single('mainboard');
    const gpu = single('vga');
    const cooler = single('cooler');
    const box = single('case');
    const psu = single('psu');

    function checkSupports(ruleId, ruleType, slotA, partA, keyA, slotB, partB, keyB, label) {
      if (!partA || !partB) return;
      const selected = values(partA, keyA)[0] || '';
      const supported = values(partB, keyB);
      const participants = { [slotA]: String(partA.id), [slotB]: String(partB.id) };
      const skus = [partA.sku, partB.sku];
      if (!selected || !supported.length) {
        recordRule({
          id: ruleId,
          type: ruleType,
          slots: [slotA, slotB],
          participants,
          skus,
          outcome: 'missing',
          message: null,
        });
        missing();
        return;
      }
      if (!supported.includes(selected)) {
        const message = label + ' (' + selected + ' / ' + supported.join(', ') + ').';
        recordRule({
          id: ruleId,
          type: ruleType,
          slots: [slotA, slotB],
          participants,
          skus,
          outcome: 'conflict',
          message,
          actualValues: [selected],
          expectedValues: supported,
        });
        report('danger', message, {
          ruleId,
          ruleType,
          slots: [slotA, slotB],
          participants,
          skus,
        });
        return;
      }
      recordRule({
        id: ruleId,
        type: ruleType,
        slots: [slotA, slotB],
        participants,
        skus,
        outcome: 'pass',
        message: null,
        actualValues: [selected],
        expectedValues: supported,
      });
    }

    function checkLimit(ruleId, ruleType, slots, participants, skus, actual, maximum, label, unit = '') {
      if (actual === null || maximum === null) {
        recordRule({ id: ruleId, type: ruleType, slots, participants, skus, outcome: 'missing', message: null });
        missing();
        return;
      }
      if (actual > maximum) {
        const message = label + ' (' + actual + unit + ' > ' + maximum + unit + ').';
        recordRule({
          id: ruleId,
          type: ruleType,
          slots,
          participants,
          skus,
          outcome: 'conflict',
          message,
          actual,
          maximum,
          unit,
        });
        report('danger', message, { ruleId, ruleType, slots, participants, skus });
        return;
      }
      recordRule({
        id: ruleId,
        type: ruleType,
        slots,
        participants,
        skus,
        outcome: 'pass',
        message: null,
        actual,
        maximum,
        unit,
      });
    }

    checkSupports('cpu_board_socket', 'cpu_board_socket', 'cpu', cpu, 'socket', 'mainboard', board, 'socket', 'Socket CPU và bo mạch chủ khác nhau');
    checkSupports('cpu_cooler_socket', 'cpu_cooler_socket', 'cpu', cpu, 'socket', 'cooler', cooler, 'supported_socket', 'Tản nhiệt không hỗ trợ socket CPU');
    checkSupports('board_case_form_factor', 'board_case_form_factor', 'mainboard', board, 'form_factor', 'case', box, 'supported_form_factor', 'Vỏ máy không hỗ trợ kích cỡ bo mạch chủ');

    if (gpu && box) {
      checkLimit(
        'gpu_case_length',
        'gpu_case_length',
        ['vga', 'case'],
        { vga: String(gpu.id), case: String(box.id) },
        [gpu.sku, box.sku],
        number(gpu, 'gpu_length_mm'),
        number(box, 'gpu_max_length_mm'),
        'Card đồ họa quá dài',
        ' mm'
      );
    }
    if (cooler && box) {
      checkLimit(
        'cooler_case_height',
        'cooler_case_height',
        ['cooler', 'case'],
        { cooler: String(cooler.id), case: String(box.id) },
        [cooler.sku, box.sku],
        number(cooler, 'cooler_height_mm'),
        number(box, 'cooler_max_height_mm'),
        'Tản nhiệt quá cao',
        ' mm'
      );
    }

    const kits = groups.ram || [];
    for (const { id: ramId, part } of kits) {
      if (board) {
        const selected = values(part, 'ram_type')[0] || '';
        const supported = values(board, 'ram_type');
        const ruleId = 'ram_board_type:' + ramId;
        const participants = { ram: ramId, mainboard: String(board.id) };
        const skus = [part.sku, board.sku];
        if (!selected || !supported.length) {
          recordRule({
            id: ruleId,
            type: 'ram_board_type',
            ramId,
            slots: ['ram', 'mainboard'],
            participants,
            skus,
            outcome: 'missing',
            message: null,
          });
          missing();
        } else if (!supported.includes(selected)) {
          const prefix = kits.length > 1 ? 'Chuẩn RAM không khớp bo mạch chủ (' + part.sku + ': ' : 'Chuẩn RAM không khớp bo mạch chủ (';
          const message = prefix + selected + ' / ' + supported.join(', ') + ').';
          recordRule({
            id: ruleId,
            type: 'ram_board_type',
            ramId,
            slots: ['ram', 'mainboard'],
            participants,
            skus,
            outcome: 'conflict',
            message,
            actualValues: [selected],
            expectedValues: supported,
          });
          report('danger', message, {
            ruleId,
            ruleType: 'ram_board_type',
            ramId,
            slots: ['ram', 'mainboard'],
            participants,
            skus,
          });
        } else {
          recordRule({
            id: ruleId,
            type: 'ram_board_type',
            ramId,
            slots: ['ram', 'mainboard'],
            participants,
            skus,
            outcome: 'pass',
            message: null,
            actualValues: [selected],
            expectedValues: supported,
          });
        }
      }

      const ramType = values(part, 'ram_type')[0];
      const base = { DDR4: 3200, DDR5: 4800 }[ramType];
      const speed = number(part, 'ram_speed_mt_s');
      if (!base || speed === null) {
        missing();
      } else if (speed > base) {
        report('warning', 'RAM ' + speed + ' MT/s cần bật XMP/EXPO và kiểm tra QVL của bo mạch.', {
          warningKey: 'ram_xmp:' + ramId,
          warningType: 'ram_xmp',
          ramId,
          sku: part.sku,
        });
      }
    }

    if (kits.length && board) {
      const ramLineParticipants = kits.map(k => ({ id: k.id, sku: k.part.sku, qty: k.qty }));
      const ramSkus = [...kits.map(k => k.part.sku), board.sku];
      const participants = { ramLines: ramLineParticipants, mainboard: String(board.id) };

      function checkAggregateRam(ruleId, key, boardMaxKey, label, unit = '') {
        let knownSum = 0;
        let unknownCount = 0;
        for (const { part, qty } of kits) {
          const val = number(part, key);
          if (val === null) unknownCount++;
          else knownSum += val * qty;
        }
        const maximum = number(board, boardMaxKey);
        if (maximum !== null && knownSum > maximum) {
          const suffix = unknownCount > 0 ? '+' : '';
          const message = label + ' (' + knownSum + suffix + unit + ' > ' + maximum + unit + ').';
          recordRule({
            id: ruleId,
            type: ruleId,
            slots: ['ram', 'mainboard'],
            participants,
            skus: ramSkus,
            outcome: 'conflict',
            message,
            actual: knownSum,
            maximum,
            hasUnknown: unknownCount > 0,
            unit,
          });
          report('danger', message, { ruleId, ruleType: ruleId, slots: ['ram', 'mainboard'], participants, skus: ramSkus });
          return;
        }
        if (maximum === null || unknownCount > 0) {
          recordRule({
            id: ruleId,
            type: ruleId,
            slots: ['ram', 'mainboard'],
            participants,
            skus: ramSkus,
            outcome: 'missing',
            message: null,
            actual: unknownCount > 0 ? null : knownSum,
            maximum,
            hasUnknown: unknownCount > 0,
            unit,
          });
          missing();
          return;
        }
        recordRule({
          id: ruleId,
          type: ruleId,
          slots: ['ram', 'mainboard'],
          participants,
          skus: ramSkus,
          outcome: 'pass',
          message: null,
          actual: knownSum,
          maximum,
          hasUnknown: false,
          unit,
        });
      }

      checkAggregateRam('ram_board_slots', 'ram_modules_per_kit', 'ram_slots', 'Vượt số khe RAM');
      checkAggregateRam('ram_board_max_gb', 'ram_capacity_gb', 'ram_max_gb', 'Vượt dung lượng RAM tối đa', ' GB');
    }

    const drives = groups.ssd || [];
    if (board && drives.length) {
      let knownM2Count = 0;
      let unknownInterfaceCount = 0;
      const m2Lines = [];
      const ssdParticipants = drives.map(d => ({ id: d.id, sku: d.part.sku, qty: d.qty }));
      const ssdSkus = [...drives.map(d => d.part.sku), board.sku];

      for (const { id: ssdId, part, qty } of drives) {
        const interfaces = values(part, 'storage_interface');
        if (!interfaces.length) {
          unknownInterfaceCount++;
          missing();
          continue;
        }
        if (!interfaces.some(value => /M\.?2/i.test(value))) continue;
        knownM2Count += qty;
        m2Lines.push({ id: ssdId, sku: part.sku, name: part.name, qty, interfaces });
        if (
          !values(board, 'm2_interface').length ||
          !values(board, 'm2_lengths').length ||
          !values(board, 'm2_lane_sharing').length ||
          !values(part, 'storage_length_mm').length
        ) {
          report('warning', 'Cần đối chiếu giao tiếp, chiều dài ổ M.2 và các khe chia sẻ lane PCIe trong tài liệu bo mạch.', {
            warningKey: 'm2_manual_check',
            warningType: 'm2_manual_check',
          });
        }
      }

      const m2Slots = number(board, 'm2_slots');
      const m2Participants = { ssdLines: ssdParticipants, m2Lines, mainboard: String(board.id) };
      if (knownM2Count > 0 && m2Slots !== null && knownM2Count > m2Slots) {
        const suffix = unknownInterfaceCount > 0 ? '+' : '';
        const message = 'Vượt số khe M.2 (' + knownM2Count + suffix + ' > ' + m2Slots + ').';
        recordRule({
          id: 'ssd_board_m2_slots',
          type: 'ssd_board_m2_slots',
          slots: ['ssd', 'mainboard'],
          participants: m2Participants,
          skus: ssdSkus,
          outcome: 'conflict',
          message,
          actual: knownM2Count,
          maximum: m2Slots,
          hasUnknown: unknownInterfaceCount > 0,
        });
        report('danger', message, {
          ruleId: 'ssd_board_m2_slots',
          ruleType: 'ssd_board_m2_slots',
          slots: ['ssd', 'mainboard'],
          participants: m2Participants,
          skus: ssdSkus,
        });
      } else if (unknownInterfaceCount > 0 || (knownM2Count > 0 && m2Slots === null)) {
        recordRule({
          id: 'ssd_board_m2_slots',
          type: 'ssd_board_m2_slots',
          slots: ['ssd', 'mainboard'],
          participants: m2Participants,
          skus: ssdSkus,
          outcome: 'missing',
          message: null,
          actual: unknownInterfaceCount > 0 ? null : knownM2Count,
          maximum: m2Slots,
          hasUnknown: unknownInterfaceCount > 0,
        });
        missing();
      } else {
        recordRule({
          id: 'ssd_board_m2_slots',
          type: 'ssd_board_m2_slots',
          slots: ['ssd', 'mainboard'],
          participants: m2Participants,
          skus: ssdSkus,
          outcome: 'pass',
          message: null,
          actual: knownM2Count,
          maximum: m2Slots,
          hasUnknown: false,
        });
      }
    }

    if (cpu && board && values(board, 'bios_update_required').some(v => /^(1|true|yes)$/i.test(v))) {
      report('warning', 'Cần cập nhật BIOS cho CPU đã chọn.', {
        warningKey: 'bios_update',
        warningType: 'bios_update',
      });
    }
    if (gpu && cooler && values(cooler, 'cooler_type').some(v => /aio|liquid|nước/i.test(v))) {
      report('warning', 'Kiểm tra khoảng trống VGA sau khi lắp radiator.', {
        warningKey: 'aio_vga_clearance',
        warningType: 'aio_vga_clearance',
      });
    }

    const cpuW = number(cpu, 'tdp_watt');
    const gpuW = number(gpu, 'tdp_watt');
    const watts = number(psu, 'psu_wattage');
    const tdp = cpuW !== null && gpuW !== null ? cpuW + gpuW : null;
    if ((cpu && cpuW === null) || (gpu && gpuW === null) || (psu && watts === null)) missing();
    if (tdp !== null && watts !== null && watts < tdp + 150) {
      report('warning', 'Nguồn ' + watts + ' W thấp hơn mức dự phòng ' + (tdp + 150) + ' W.', {
        warningKey: 'psu_headroom',
        warningType: 'psu_headroom',
      });
    }
    if (unavailableCount > 0) {
      report(
        'warning',
        'Cấu hình có ' + unavailableCount + ' linh kiện ngừng bán hoặc không còn trong danh mục hiện tại. Dùng “In báo giá” để xem đầy đủ chi tiết đã lưu.',
        {
          warningKey: 'unavailable_parts',
          warningType: 'unavailable_parts',
        }
      );
    }

    const knownParts = [];
    if (cpu && cpuW !== null) knownParts.push({ label: 'CPU', w: cpuW });
    if (gpu && gpuW !== null) knownParts.push({ label: 'GPU', w: gpuW });
    const unknownPower = Boolean((cpu && cpuW === null) || (gpu && gpuW === null));
    const knownSum = knownParts.reduce((s, p) => s + p.w, 0);
    const leftText = !cpu && !gpu
      ? '— W'
      : unknownPower && !knownParts.length
        ? 'Chưa rõ TDP'
        : unknownPower
          ? knownParts[0].label + ' ' + knownSum + ' W (thiếu thông số)'
          : knownParts.length === 1
            ? knownParts[0].label + ' ' + knownParts[0].w + ' W'
            : knownSum + ' W';
    const rightText = !psu ? 'Chưa chọn nguồn' : watts === null ? 'Chưa rõ công suất nguồn' : watts + ' W';
    const meterTdp = !unknownPower && knownParts.length ? knownSum : null;
    const complete = [cpu, board, kits.length, gpu, cooler, box, psu].every(Boolean);
    const level = issues.some(i => i.level === 'danger')
      ? 'danger'
      : issues.length
        ? 'warning'
        : complete
          ? 'success'
          : 'pending';

    return {
      level,
      issues,
      rules,
      rulesById,
      warnings,
      warningsByKey,
      tdp,
      watts,
      meterTdp,
      powerText: leftText + ' / ' + rightText,
      complete,
      unavailableCount,
    };
  }

  function mapTargetRuleId(rule, replacedSlot, replaceId, candidateId) {
    if (rule.type === 'ram_board_type' && replacedSlot === 'ram' && String(rule.ramId) === String(replaceId)) {
      return 'ram_board_type:' + String(candidateId);
    }
    return rule.id;
  }

  function mapSimRulePredecessors(simRule, originalCheck, replacedSlot, replaceId, candidateId, wasMerged) {
    if (simRule.type === 'ram_board_type' && replacedSlot === 'ram' && String(simRule.ramId) === String(candidateId)) {
      const list = [];
      const fromReplaced = originalCheck.rulesById['ram_board_type:' + String(replaceId)];
      if (fromReplaced) list.push(fromReplaced);
      if (wasMerged) {
        const fromExisting = originalCheck.rulesById['ram_board_type:' + String(candidateId)];
        if (fromExisting && fromExisting !== fromReplaced) list.push(fromExisting);
      }
      return list;
    }
    const orig = originalCheck.rulesById[simRule.id];
    return orig ? [orig] : [];
  }

  function mapWarningToOriginalKey(warning, replacedSlot, replaceId, candidateId) {
    if (warning.type === 'ram_xmp' && replacedSlot === 'ram' && String(warning.ramId) === String(candidateId)) {
      return 'ram_xmp:' + String(replaceId);
    }
    return warning.key;
  }

  function buildCandidateReason(rule, targetSlot, parts, simItems, candidatePart, mergedInfo) {
    const pick = slot => {
      for (const [id, qty] of Object.entries(simItems)) {
        const p = parts[id];
        if (p && p.slot === slot && qty > 0) return p;
      }
      return null;
    };
    const cpu = pick('cpu');
    const board = pick('mainboard');
    const gpu = pick('vga');
    const cooler = pick('cooler');
    const box = pick('case');

    const ramSummary = p => {
      const partsInfo = [];
      const t = values(p, 'ram_type')[0];
      const mod = number(p, 'ram_modules_per_kit');
      const cap = number(p, 'ram_capacity_gb');
      const spd = number(p, 'ram_speed_mt_s');
      if (t) partsInfo.push(t);
      if (mod !== null && cap !== null) partsInfo.push(mod + ' thanh · ' + cap + ' GB/kit');
      else if (cap !== null) partsInfo.push(cap + ' GB/kit');
      if (spd !== null) partsInfo.push(spd + ' MT/s');
      return partsInfo.join(' · ');
    };

    const boardSummary = p => {
      const bits = [];
      const ff = values(p, 'form_factor')[0];
      const rt = values(p, 'ram_type')[0];
      const rs = number(p, 'ram_slots');
      const rmax = number(p, 'ram_max_gb');
      const m2 = number(p, 'm2_slots');
      if (rt) bits.push('RAM ' + rt);
      if (rs !== null && rmax !== null) bits.push(rs + ' khe RAM (tối đa ' + rmax + ' GB)');
      else if (rs !== null) bits.push(rs + ' khe RAM');
      if (ff) bits.push('Chuẩn ' + ff);
      if (m2 !== null) bits.push(m2 + ' khe M.2');
      return bits.join(' · ');
    };

    let baseReason = '';
    switch (rule.type) {
      case 'cpu_board_socket':
        if (targetSlot === 'mainboard') {
          const sock = values(candidatePart, 'socket')[0] || values(cpu, 'socket')[0];
          const extra = boardSummary(candidatePart);
          baseReason = 'Hỗ trợ socket ' + sock + ' khớp ' + (cpu?.sku || 'CPU đã chọn') + (extra ? ' · ' + extra : '') + '.';
        } else {
          const sock = values(candidatePart, 'socket')[0];
          const tdp = number(candidatePart, 'tdp_watt');
          baseReason = 'Socket ' + sock + ' khớp bo mạch chủ ' + (board?.sku || '') + (tdp !== null ? ' · TDP ' + tdp + ' W' : '') + '.';
        }
        break;
      case 'cpu_cooler_socket':
        if (targetSlot === 'cooler') {
          const sock = values(cpu, 'socket')[0];
          const h = number(candidatePart, 'cooler_height_mm');
          baseReason = 'Hỗ trợ socket ' + sock + (h !== null ? ' · Cao ' + h + ' mm' : '') + '.';
        } else {
          const sock = values(candidatePart, 'socket')[0];
          const tdp = number(candidatePart, 'tdp_watt');
          baseReason = 'Socket ' + sock + ' được tản nhiệt ' + (cooler?.sku || '') + ' hỗ trợ' + (tdp !== null ? ' · TDP ' + tdp + ' W' : '') + '.';
        }
        break;
      case 'board_case_form_factor':
        if (targetSlot === 'case') {
          const ff = values(board, 'form_factor')[0];
          const gMax = number(candidatePart, 'gpu_max_length_mm');
          const cMax = number(candidatePart, 'cooler_max_height_mm');
          const extras = [];
          if (gMax !== null) extras.push('VGA tối đa ' + gMax + ' mm');
          if (cMax !== null) extras.push('Tản tối đa ' + cMax + ' mm');
          baseReason = 'Hỗ trợ chuẩn main ' + ff + (extras.length ? ' · ' + extras.join(' · ') : '') + '.';
        } else {
          const ff = values(candidatePart, 'form_factor')[0];
          const extra = boardSummary(candidatePart);
          baseReason = 'Chuẩn ' + ff + ' khớp vỏ máy ' + (box?.sku || '') + (extra ? ' · ' + extra : '') + '.';
        }
        break;
      case 'gpu_case_length':
        if (targetSlot === 'case') {
          const gLen = number(gpu, 'gpu_length_mm');
          const gMax = number(candidatePart, 'gpu_max_length_mm');
          baseReason = 'Khoang VGA dài tối đa ' + gMax + ' mm, lắp vừa VGA ' + gLen + ' mm.';
        } else {
          const gLen = number(candidatePart, 'gpu_length_mm');
          const gMax = number(box, 'gpu_max_length_mm');
          baseReason = 'Chiều dài VGA ' + gLen + ' mm vừa khoang vỏ máy (tối đa ' + gMax + ' mm).';
        }
        break;
      case 'cooler_case_height':
        if (targetSlot === 'case') {
          const cH = number(cooler, 'cooler_height_mm');
          const cMax = number(candidatePart, 'cooler_max_height_mm');
          baseReason = 'Vỏ máy hỗ trợ tản cao tối đa ' + cMax + ' mm, vừa tản ' + cH + ' mm.';
        } else {
          const cH = number(candidatePart, 'cooler_height_mm');
          const cMax = number(box, 'cooler_max_height_mm');
          baseReason = 'Chiều cao tản ' + cH + ' mm vừa khoang vỏ máy (tối đa ' + cMax + ' mm).';
        }
        break;
      case 'ram_board_type':
        if (targetSlot === 'ram') {
          const extra = ramSummary(candidatePart);
          baseReason = 'Đúng chuẩn ' + values(candidatePart, 'ram_type')[0] + ' khớp bo mạch chủ ' + (board?.sku || '') + (extra ? ' (' + extra + ')' : '') + '.';
        } else {
          const extra = boardSummary(candidatePart);
          baseReason = 'Bo mạch chủ hỗ trợ chuẩn RAM ' + values(candidatePart, 'ram_type')[0] + (extra ? ' · ' + extra : '') + '.';
        }
        break;
      case 'ram_board_slots': {
        let totalSticks = 0;
        for (const [id, rawQty] of Object.entries(simItems)) {
          const p = parts[id];
          if (p?.slot === 'ram' && rawQty > 0) {
            totalSticks += (number(p, 'ram_modules_per_kit') || 0) * rawQty;
          }
        }
        const slots = number(board, 'ram_slots');
        if (targetSlot === 'mainboard') {
          const extra = boardSummary(candidatePart);
          baseReason = 'Có ' + slots + ' khe RAM, đủ cho tổng ' + totalSticks + ' thanh đang chọn' + (extra ? ' · ' + extra : '') + '.';
        } else {
          const extra = ramSummary(candidatePart);
          baseReason = 'Tổng số thanh RAM sau khi đổi là ' + totalSticks + ' / ' + slots + ' khe' + (extra ? ' · ' + extra : '') + '.';
        }
        break;
      }
      case 'ram_board_max_gb': {
        let totalGb = 0;
        for (const [id, rawQty] of Object.entries(simItems)) {
          const p = parts[id];
          if (p?.slot === 'ram' && rawQty > 0) {
            totalGb += (number(p, 'ram_capacity_gb') || 0) * rawQty;
          }
        }
        const maxGb = number(board, 'ram_max_gb');
        if (targetSlot === 'mainboard') {
          const extra = boardSummary(candidatePart);
          baseReason = 'Hỗ trợ tối đa ' + maxGb + ' GB RAM, đủ cho tổng ' + totalGb + ' GB đang chọn' + (extra ? ' · ' + extra : '') + '.';
        } else {
          const extra = ramSummary(candidatePart);
          baseReason = 'Tổng dung lượng RAM sau khi đổi là ' + totalGb + ' / ' + maxGb + ' GB' + (extra ? ' · ' + extra : '') + '.';
        }
        break;
      }
      case 'ssd_board_m2_slots': {
        let totalM2 = 0;
        for (const [id, rawQty] of Object.entries(simItems)) {
          const p = parts[id];
          if (p?.slot === 'ssd' && rawQty > 0 && values(p, 'storage_interface').some(v => /M\.?2/i.test(v))) {
            totalM2 += rawQty;
          }
        }
        const m2 = number(candidatePart, 'm2_slots');
        const extra = boardSummary(candidatePart);
        baseReason = 'Bo mạch chủ có ' + m2 + ' khe M.2, đủ cho ' + totalM2 + ' ổ M.2 đang chọn' + (extra ? ' · ' + extra : '') + '.';
        break;
      }
      default:
        baseReason = 'Đạt tiêu chí tương thích cho cấu hình hiện tại.';
    }

    if (mergedInfo?.merged) {
      baseReason += ' Sẽ gộp vào dòng ' + candidatePart.sku + ' đang có (SL mới: ' + mergedInfo.combinedQty + ').';
    }
    return baseReason;
  }

  function simulateReplacement(parts, items, originalCheck, rule, targetSlot, replaceId, candidatePart) {
    if (!isPartActive(candidatePart) || candidatePart.slot !== targetSlot) return null;
    if (String(candidatePart.id) === String(replaceId)) return null;

    const currentQty = Number(items?.[replaceId]);
    if (!Number.isInteger(currentQty) || currentQty < 1) return null;

    const existingSameQty = Number(items?.[candidatePart.id]) || 0;
    const isSingleSlot = targetSlot !== 'ram' && targetSlot !== 'ssd' && targetSlot !== 'hdd' && targetSlot !== 'fan';
    const preserveQty = isSingleSlot ? 1 : currentQty;
    const combinedQty = isSingleSlot ? 1 : existingSameQty + preserveQty;
    const stock = Number(candidatePart.stock) || 0;

    if (combinedQty < 1 || combinedQty > MAX_QTY || stock < combinedQty) return null;

    const simItems = { ...items };
    delete simItems[replaceId];
    if (isSingleSlot) {
      for (const id of Object.keys(simItems)) {
        if (parts[id]?.slot === targetSlot) delete simItems[id];
      }
      simItems[candidatePart.id] = 1;
    } else {
      simItems[candidatePart.id] = combinedQty;
    }

    const simCheck = checkBuild(parts, simItems);

    // 1. Positive evidence target rule passes
    const targetSimRuleId = mapTargetRuleId(rule, targetSlot, replaceId, candidatePart.id);
    const targetSimRule = simCheck.rulesById[targetSimRuleId];
    if (!targetSimRule || targetSimRule.outcome !== 'pass') return null;

    // 2. Compare all structured rule identities between originalCheck and simCheck
    const simMappedOrigIds = new Set();
    for (const simRule of simCheck.rules) {
      const preds = mapSimRulePredecessors(simRule, originalCheck, targetSlot, replaceId, candidatePart.id, existingSameQty > 0);
      for (const p of preds) simMappedOrigIds.add(p.id);

      if (simRule.outcome === 'conflict') {
        if (!preds.length || preds.some(p => p.outcome !== 'conflict')) {
          return null; // New hard conflict
        }
      } else if (simRule.outcome === 'missing') {
        if (preds.some(p => p.outcome !== 'missing')) {
          return null; // Masked a previously verified (pass) or existing conflict constraint via missing data
        }
      }
    }

    // Also guard against any original rule silently disappearing without mapping
    for (const origRule of originalCheck.rules) {
      if (!simMappedOrigIds.has(origRule.id) && origRule.outcome !== 'missing') {
        return null;
      }
    }

    // 3. Count resolved red rules (only conflict -> pass, never conflict -> missing)
    let resolvedReds = 0;
    for (const origRule of originalCheck.rules) {
      if (origRule.outcome !== 'conflict') continue;
      const mappedId = mapTargetRuleId(origRule, targetSlot, replaceId, candidatePart.id);
      const after = simCheck.rulesById[mappedId];
      if (after && after.outcome === 'pass') resolvedReds++;
    }
    if (resolvedReds < 1) return null;

    // 4. Identify new warnings and relevant verification warnings
    const origWarningKeys = new Set(originalCheck.warnings.map(w => w.key));
    const newWarnings = [];
    const relevantWarnings = [];
    for (const w of simCheck.warnings) {
      const mappedKey = mapWarningToOriginalKey(w, targetSlot, replaceId, candidatePart.id);
      const isNew = !origWarningKeys.has(mappedKey);
      if (isNew) newWarnings.push(w);
      relevantWarnings.push({ ...w, isNew });
    }

    const remainingRedIssues = simCheck.issues.filter(i => i.level === 'danger');
    const origTotal = computeTotal(parts, items);
    const newTotal = computeTotal(parts, simItems);
    const priceDelta = newTotal - origTotal;
    const absPriceDelta = Math.abs(priceDelta);
    const mergedInfo = { merged: existingSameQty > 0, existingQty: existingSameQty, preserveQty, combinedQty };

    return {
      candidate: candidatePart,
      replaceId: String(replaceId),
      targetSlot,
      preserveQty,
      appliedQty: combinedQty,
      merged: existingSameQty > 0,
      simCheck,
      simItems,
      resolvedReds,
      newWarnings,
      newWarningCount: newWarnings.length,
      remainingRedIssues,
      relevantWarnings,
      buildLevel: simCheck.level,
      complete: simCheck.complete,
      origTotal,
      newTotal,
      priceDelta,
      absPriceDelta,
      reason: buildCandidateReason(rule, targetSlot, parts, simItems, candidatePart, mergedInfo),
    };
  }

  function compareCandidates(a, b) {
    if (b.resolvedReds !== a.resolvedReds) return b.resolvedReds - a.resolvedReds;
    if (a.newWarningCount !== b.newWarningCount) return a.newWarningCount - b.newWarningCount;
    if (a.absPriceDelta !== b.absPriceDelta) return a.absPriceDelta - b.absPriceDelta;
    if (a.newTotal !== b.newTotal) return a.newTotal - b.newTotal;
    const skuCmp = String(a.candidate.sku || '').localeCompare(String(b.candidate.sku || ''), 'en');
    if (skuCmp !== 0) return skuCmp;
    return Number(a.candidate.id) - Number(b.candidate.id);
  }

  function evaluateDirectionCandidates(parts, items, originalCheck, rule, direction, lineIdOverride) {
    if (direction.mode === 'manual_qty') return [];
    const targetSlot = direction.targetSlot;
    const replaceId = lineIdOverride ? String(lineIdOverride) : String(direction.activeLineId || '');
    if (!replaceId || !items?.[replaceId]) return [];

    const results = [];
    for (const part of Object.values(parts || {})) {
      const sim = simulateReplacement(parts, items, originalCheck, rule, targetSlot, replaceId, part);
      if (sim) results.push(sim);
    }
    results.sort(compareCandidates);
    return results.slice(0, MAX_CANDIDATES);
  }

  function getDirectionsForRule(parts, items, rule, slotLabels = DEFAULT_SLOT_LABELS, preferredLineId = null) {
    if (!rule || rule.outcome !== 'conflict') return [];
    const labelOf = slot => slotLabels[slot] || slot;

    switch (rule.type) {
      case 'cpu_board_socket':
        return [
          {
            id: 'replace:mainboard',
            mode: 'replace',
            isDefault: true,
            targetSlot: 'mainboard',
            preserveSlot: 'cpu',
            activeLineId: String(rule.participants.mainboard),
            label: 'Đổi ' + labelOf('mainboard') + ' (giữ CPU)',
          },
          {
            id: 'replace:cpu',
            mode: 'replace',
            isDefault: false,
            targetSlot: 'cpu',
            preserveSlot: 'mainboard',
            activeLineId: String(rule.participants.cpu),
            label: 'Đổi ' + labelOf('cpu') + ' (giữ Bo mạch chủ)',
          },
        ];

      case 'cpu_cooler_socket':
        return [
          {
            id: 'replace:cooler',
            mode: 'replace',
            isDefault: true,
            targetSlot: 'cooler',
            preserveSlot: 'cpu',
            activeLineId: String(rule.participants.cooler),
            label: 'Đổi ' + labelOf('cooler') + ' (giữ CPU)',
          },
          {
            id: 'replace:cpu',
            mode: 'replace',
            isDefault: false,
            targetSlot: 'cpu',
            preserveSlot: 'cooler',
            activeLineId: String(rule.participants.cpu),
            label: 'Đổi ' + labelOf('cpu') + ' (giữ Tản nhiệt)',
          },
        ];

      case 'board_case_form_factor':
        return [
          {
            id: 'replace:case',
            mode: 'replace',
            isDefault: true,
            targetSlot: 'case',
            preserveSlot: 'mainboard',
            activeLineId: String(rule.participants.case),
            label: 'Đổi ' + labelOf('case') + ' (giữ Bo mạch chủ)',
          },
          {
            id: 'replace:mainboard',
            mode: 'replace',
            isDefault: false,
            targetSlot: 'mainboard',
            preserveSlot: 'case',
            activeLineId: String(rule.participants.mainboard),
            label: 'Đổi ' + labelOf('mainboard') + ' (giữ Vỏ máy)',
          },
        ];

      case 'gpu_case_length':
        return [
          {
            id: 'replace:case',
            mode: 'replace',
            isDefault: true,
            targetSlot: 'case',
            preserveSlot: 'vga',
            activeLineId: String(rule.participants.case),
            label: 'Đổi ' + labelOf('case') + ' (giữ Card đồ họa)',
          },
          {
            id: 'replace:vga',
            mode: 'replace',
            isDefault: false,
            targetSlot: 'vga',
            preserveSlot: 'case',
            activeLineId: String(rule.participants.vga),
            label: 'Đổi ' + labelOf('vga') + ' (giữ Vỏ máy)',
          },
        ];

      case 'cooler_case_height':
        return [
          {
            id: 'replace:case',
            mode: 'replace',
            isDefault: true,
            targetSlot: 'case',
            preserveSlot: 'cooler',
            activeLineId: String(rule.participants.case),
            label: 'Đổi ' + labelOf('case') + ' (giữ Tản nhiệt)',
          },
          {
            id: 'replace:cooler',
            mode: 'replace',
            isDefault: false,
            targetSlot: 'cooler',
            preserveSlot: 'case',
            activeLineId: String(rule.participants.cooler),
            label: 'Đổi ' + labelOf('cooler') + ' (giữ Vỏ máy)',
          },
        ];

      case 'ram_board_type': {
        const ramPart = parts[rule.participants.ram];
        return [
          {
            id: 'replace:ram',
            mode: 'replace',
            isDefault: true,
            targetSlot: 'ram',
            preserveSlot: 'mainboard',
            activeLineId: String(rule.participants.ram),
            label: 'Đổi ' + (ramPart ? ramPart.sku : 'RAM xung đột') + ' (giữ Bo mạch chủ)',
          },
          {
            id: 'replace:mainboard',
            mode: 'replace',
            isDefault: false,
            targetSlot: 'mainboard',
            preserveSlot: 'ram',
            activeLineId: String(rule.participants.mainboard),
            label: 'Đổi ' + labelOf('mainboard') + ' (giữ RAM)',
          },
        ];
      }

      case 'ram_board_slots':
      case 'ram_board_max_gb': {
        const ramLines = (rule.participants.ramLines || []).map(line => {
          const p = parts[line.id];
          const mod = p ? number(p, 'ram_modules_per_kit') : null;
          const cap = p ? number(p, 'ram_capacity_gb') : null;
          const metric = rule.type === 'ram_board_slots'
            ? (mod !== null ? (mod * line.qty) + ' thanh' : 'chưa rõ số thanh')
            : (cap !== null ? (cap * line.qty) + ' GB' : 'chưa rõ dung lượng');
          return {
            id: String(line.id),
            sku: line.sku,
            name: p?.name || line.sku,
            qty: line.qty,
            metric,
          };
        });
        const activeRamId = ramLines.some(l => l.id === String(preferredLineId))
          ? String(preferredLineId)
          : (ramLines[0]?.id || '');
        return [
          {
            id: 'replace:mainboard',
            mode: 'replace',
            isDefault: true,
            targetSlot: 'mainboard',
            preserveSlot: 'ram',
            activeLineId: String(rule.participants.mainboard),
            label: 'Đổi ' + labelOf('mainboard') + ' (giữ các thanh RAM)',
          },
          {
            id: 'replace:ram',
            mode: 'replace',
            isDefault: false,
            targetSlot: 'ram',
            preserveSlot: 'mainboard',
            lines: ramLines,
            activeLineId: activeRamId,
            label: ramLines.length > 1 ? 'Đổi một dòng RAM (giữ Bo mạch chủ)' : 'Đổi RAM (giữ Bo mạch chủ)',
          },
        ];
      }

      case 'ssd_board_m2_slots':
        return [
          {
            id: 'replace:mainboard',
            mode: 'replace',
            isDefault: true,
            targetSlot: 'mainboard',
            preserveSlot: 'ssd',
            activeLineId: String(rule.participants.mainboard),
            label: 'Đổi ' + labelOf('mainboard') + ' (giữ ổ SSD)',
          },
          {
            id: 'manual:ssd',
            mode: 'manual_qty',
            isDefault: false,
            targetSlot: 'ssd',
            preserveSlot: 'mainboard',
            m2Limit: rule.maximum,
            m2CurrentCount: rule.actual,
            ssdLines: rule.participants.m2Lines || [],
            allSsdLines: rule.participants.ssdLines || [],
            label: 'Điều chỉnh số lượng SSD thủ công',
          },
        ];

      default:
        return [];
    }
  }

  function getRepairOptions(parts, items, ruleId, options = {}) {
    const slotLabels = options.slotLabels || DEFAULT_SLOT_LABELS;
    const originalCheck = checkBuild(parts, items);
    const rule = originalCheck.rulesById[ruleId] || null;
    if (!rule || rule.outcome !== 'conflict') {
      return { originalCheck, rule: null, directions: [], activeDirection: null, candidates: [] };
    }

    const directions = getDirectionsForRule(parts, items, rule, slotLabels, options.lineId);
    const activeDirection = directions.find(d => d.id === options.directionId)
      || directions.find(d => d.isDefault)
      || directions[0]
      || null;
    const candidates = activeDirection
      ? evaluateDirectionCandidates(parts, items, originalCheck, rule, activeDirection, options.lineId)
      : [];

    return {
      originalCheck,
      rule,
      directions,
      activeDirection,
      candidates,
    };
  }

  function verifyAndApplyCandidate(parts, items, selection) {
    const { ruleId, directionId, replaceId, candidateId, slotLabels } = selection || {};
    const check = checkBuild(parts, items);
    const rule = check.rulesById[ruleId];
    if (!rule || rule.outcome !== 'conflict') {
      return { ok: false, reason: 'Xung đột này không còn tồn tại trong cấu hình hiện tại.' };
    }
    const directions = getDirectionsForRule(parts, items, rule, slotLabels || DEFAULT_SLOT_LABELS, replaceId);
    const direction = directions.find(d => d.id === directionId);
    if (!direction || direction.mode !== 'replace') {
      return { ok: false, reason: 'Hướng thay thế không còn hợp lệ cho cấu hình hiện tại.' };
    }
    const effectiveReplaceId = String(replaceId || direction.activeLineId || '');
    if (!effectiveReplaceId || !items?.[effectiveReplaceId]) {
      return { ok: false, reason: 'Linh kiện cần thay không còn trong cấu hình.' };
    }
    if (direction.lines && !direction.lines.some(l => l.id === effectiveReplaceId)) {
      return { ok: false, reason: 'Dòng linh kiện cần thay không còn hợp lệ.' };
    }

    const candidatePart = parts?.[candidateId];
    if (!candidatePart) {
      return { ok: false, reason: 'Linh kiện gợi ý không còn khả dụng.' };
    }

    const verified = simulateReplacement(parts, items, check, rule, direction.targetSlot, effectiveReplaceId, candidatePart);
    if (!verified) {
      return { ok: false, reason: 'Linh kiện gợi ý không còn phù hợp hoặc không đủ tồn kho với cấu hình hiện tại.' };
    }

    const replacedPart = parts[effectiveReplaceId];
    const slotLabel = (slotLabels || DEFAULT_SLOT_LABELS)[direction.targetSlot] || direction.targetSlot;
    const message = verified.merged
      ? 'Đã gộp ' + verified.preserveQty + ' × ' + candidatePart.sku + ' (tổng SL ' + verified.appliedQty + ') thay cho ' + replacedPart.sku + ' ở khe ' + slotLabel + '.'
      : 'Đã đổi ' + replacedPart.sku + ' sang ' + candidatePart.sku + ' ở khe ' + slotLabel + '.';

    return {
      ok: true,
      nextItems: verified.simItems,
      replacedPart,
      candidatePart,
      targetSlot: direction.targetSlot,
      preserveQty: verified.preserveQty,
      appliedQty: verified.appliedQty,
      merged: verified.merged,
      simCheck: verified.simCheck,
      message,
    };
  }

  return {
    MAX_QTY,
    MAX_CANDIDATES,
    DEFAULT_SLOT_LABELS,
    values,
    number,
    formatMoney,
    formatDelta,
    computeTotal,
    checkBuild,
    getRepairOptions,
    verifyAndApplyCandidate,
  };
});
