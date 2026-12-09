/** Required advance payment when the balance is payable at the hotel. */
export function reservationDeposit(nights: number, roomSubtotal: number, discount: number, total: number, vatRate: number) {
  if (nights <= 0) return 0
  if (nights === 1) return total
  const firstNight = Math.max(0, roomSubtotal - discount) / nights
  return Math.min(total, Math.round(firstNight * (1 + vatRate) * 100) / 100)
}
