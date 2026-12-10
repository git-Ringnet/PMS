export function normalizeRateMatrix(period, planCode, roomTypes = [], occupancies = []) {
  if (!period || typeof period !== 'object') return {}

  const normalizedPlanCode = String(planCode || 'DEFAULT')
  const suffixes = roomTypes.flatMap(roomType =>
    occupancies.map(occupancy => `_${roomType.code}_${occupancy}`)
  ).sort((a, b) => b.length - a.length)

  const normalized = {}
  const priorities = {}

  Object.entries(period).forEach(([key, value]) => {
    const suffix = suffixes.find(candidate => key.endsWith(candidate))
    const canonicalKey = suffix ? `${normalizedPlanCode}${suffix}` : key
    const priority = key === canonicalKey ? 2 : 1

    if (priorities[canonicalKey] === undefined || priority >= priorities[canonicalKey]) {
      normalized[canonicalKey] = value
      priorities[canonicalKey] = priority
    }
  })

  return normalized
}

/**
 * Task 526 (Th note 4/12): ngày trước lần điều chỉnh giá giữ bảng giá đã chụp (daily mapping .Period).
 * Trả về { 'YYYY-MM-DD': matrix chuẩn hóa } cho các ngày có giá chụp.
 */
export function buildSnapshotMatrices(mappings = [], roomTypes = [], occupancies = []) {
  const out = {}
  for (const mapping of mappings || []) {
    if (!mapping?.Period || !mapping.Date || !mapping.Code || mapping.Code === '-') continue
    let period = mapping.Period
    if (typeof period === 'string') {
      try { period = JSON.parse(period) } catch { continue }
    }
    out[String(mapping.Date).slice(0, 10)] = normalizeRateMatrix(period, mapping.Code, roomTypes, occupancies)
  }
  return out
}

/** Giá một ô của lưới giá theo ngày: giá chụp của ngày đó nếu có, không thì bảng giá hiện tại của loại giá. */
export function dailyMappingCellPrice(mapping, rateMatrix, snapshotMatrices, roomTypeCode, occupancy) {
  if (!mapping || !mapping.Code || mapping.Code === '-') return null
  const key = `${mapping.Code}_${roomTypeCode}_${occupancy}`
  const snapshot = snapshotMatrices?.[String(mapping.Date || '').slice(0, 10)]
  if (snapshot) return snapshot[key] ?? null
  return rateMatrix?.[key] ?? null
}
