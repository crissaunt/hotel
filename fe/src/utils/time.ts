export const HOTEL_TIME_ZONE = 'Asia/Manila'

export function hotelDateKey(date = new Date()) {
  const parts = new Intl.DateTimeFormat('en-CA', {
    timeZone: HOTEL_TIME_ZONE,
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).formatToParts(date)
  const part = (type: Intl.DateTimeFormatPartTypes) => parts.find((item) => item.type === type)?.value || ''
  return `${part('year')}-${part('month')}-${part('day')}`
}

export function addHotelDays(value: string, days: number) {
  const [year, month, day] = value.split('-').map(Number)
  const date = new Date(Date.UTC(year || 2000, (month || 1) - 1, day || 1))
  date.setUTCDate((day || 1) + days)
  return `${date.getUTCFullYear()}-${String(date.getUTCMonth() + 1).padStart(2, '0')}-${String(date.getUTCDate()).padStart(2, '0')}`
}

function dateFromHotelValue(value: string) {
  return /^\d{4}-\d{2}-\d{2}$/.test(value) ? new Date(`${value}T12:00:00+08:00`) : new Date(value)
}

export function formatHotelDate(value: string, options: Intl.DateTimeFormatOptions = {}) {
  return new Intl.DateTimeFormat('en-PH', { timeZone: HOTEL_TIME_ZONE, ...options }).format(dateFromHotelValue(value))
}

export function formatHotelTime(value: string, options: Intl.DateTimeFormatOptions = {}) {
  const date = /^\d{2}:\d{2}(:\d{2})?$/.test(value)
    ? new Date(`2000-01-01T${value.length === 5 ? `${value}:00` : value}+08:00`)
    : new Date(value)
  return new Intl.DateTimeFormat('en-PH', { timeZone: HOTEL_TIME_ZONE, ...options }).format(date)
}

export function hotelTimeKey(date = new Date()) {
  return new Intl.DateTimeFormat('en-GB', {
    timeZone: HOTEL_TIME_ZONE,
    hour: '2-digit',
    minute: '2-digit',
    hourCycle: 'h23',
  }).format(date)
}

export function hotelHour(date = new Date()) {
  return Number(new Intl.DateTimeFormat('en-GB', { timeZone: HOTEL_TIME_ZONE, hour: '2-digit', hourCycle: 'h23' }).format(date))
}
