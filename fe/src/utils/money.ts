/** Philippine peso with thousands separators: peso(2271.17) → "₱2,271.17". */
export function peso(value: number | null | undefined): string {
  const amount = Number(value) || 0
  return `₱${amount.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`
}
