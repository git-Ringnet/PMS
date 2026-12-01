// Dòng 550 (note 01/12): dòng chi tiết hóa đơn buồng phòng ở màn Tìm kiếm hóa đơn buồng phòng.
// - Đơn giá = giá bán sản phẩm sau thuế (giá trên bill lúc post, thiếu thì giá sản phẩm), cùng cách màn Hóa đơn (dòng 456/536).
// - Giảm giá = số tiền giảm; bill miễn phí chưa ghi tiền giảm thì giảm toàn bộ dòng.
// - Số tiền = đơn giá x số lượng - giảm giá + tăng giá.
const hasValue = value => value !== undefined && value !== null && value !== ''
const round2 = value => Math.round(value * 100) / 100

export function hkInvoiceDetailRows(details, { isFree = false } = {}) {
  return (Array.isArray(details) ? details : []).map(item => {
    const quantity = Number(item.Quantity || 0)
    const productPrice = hasValue(item.product_unit_price) ? item.product_unit_price : item.product_original_price
    const rate = hasValue(productPrice)
      ? Number(productPrice)
      : (quantity ? Number(item.Amount || 0) / quantity : Number(item.Amount || 0))
    const lineTotal = round2(rate * quantity)
    let discount = Number(item.Discount || 0)
    let discountAmount = Number(item.DiscountAmount || 0)
    if (isFree && !discountAmount) {
      discountAmount = lineTotal
      discount = 100
    }
    const increase = Number(item.Increase || 0)
    const increaseAmount = Number(item.IncreaseAmount || 0)
    return {
      name: item.DescriptionServive || item.Product || '',
      quantity,
      rate,
      discount,
      discountAmount,
      increase,
      increaseAmount,
      amount: round2(lineTotal - discountAmount + increaseAmount),
    }
  })
}
