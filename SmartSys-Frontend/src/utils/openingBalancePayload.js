export const toOpeningBalanceApiItem = (row) => {
  const productReference = row.productCode || row.productCodeOrBarcode
  const barcode = row.barcode || row.productCodeOrBarcode

  return {
    branch_id: row.branchId ?? null,
    product_id: row.productId ?? null,
    unit_id: row.unitId ?? null,
    branch_code: row.branchCode || undefined,
    product_code: productReference?.match(/\D/) ? productReference : undefined,
    barcode: barcode?.match(/^\d+$/) ? barcode : undefined,
    unit_code: row.unitCode || undefined,
    quantity: row.quantity,
    cost: row.cost,
    notes: row.notes || '',
  }
}
