export function getFinancialSourceRoute(source) {
  const id = Number(source?.id ?? source?.sourceId ?? source?.source_id)
  const type = source?.type ?? source?.sourceType ?? source?.source_type
  if (!Number.isSafeInteger(id) || id <= 0) return null

  switch (type) {
    case 'sale':
      return { name: 'SalesHistory', query: { id: String(id) } }
    case 'purchase':
      return { name: 'PurchaseHistory', query: { id: String(id) } }
    case 'sales_return':
      return { name: 'ReturnsHistory', query: { id: String(id), type: 'sales' } }
    case 'purchase_return':
      return { name: 'ReturnsHistory', query: { id: String(id), type: 'purchases' } }
    case 'cash_voucher':
      return { name: 'CashVouchers', query: { id: String(id) } }
    default:
      return null
  }
}
