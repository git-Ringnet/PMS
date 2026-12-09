/** Task 577: ô nhập tiền hiện dấu , ngăn cách hàng nghìn (650,000) nhưng giá trị bên trong vẫn là số. */
export function formatThousands(value) {
  const n = Number(value)
  if (value === '' || value == null || !Number.isFinite(n)) return ''
  return n.toLocaleString('en-US', { maximumFractionDigits: 2 })
}

export function parseMoneyInput(text) {
  const cleaned = String(text ?? '').replace(/[^0-9.]/g, '')
  const n = parseFloat(cleaned)
  return Number.isFinite(n) ? n : 0
}

/** Thông số DefaultBreakfast (0/1, thiếu -> bật) -> true/false cho công tắc Ăn sáng. */
export function defaultBreakfastOn(settings) {
  const raw = settings?.DefaultBreakfast ?? settings?.default_breakfast
  if (raw === undefined || raw === null || raw === '') return true
  return !(String(raw) === '0' || String(raw).toLowerCase() === 'false')
}
