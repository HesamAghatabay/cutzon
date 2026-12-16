const numberFormat = new Intl.NumberFormat('fa-IR')
const persianDigits = '۰۱۲۳۴۵۶۷۸۹'

export function toFaDigits (value) {
  return String(value).replace(/\d/g, (digit) => persianDigits[digit])
}

export function money (amount) {
  return `${numberFormat.format(amount ?? 0)} تومان`
}

export function toIsoDate (date) {
  const month = String(date.getMonth() + 1).padStart(2, '0')
  const day = String(date.getDate()).padStart(2, '0')
  return `${date.getFullYear()}-${month}-${day}`
}

const weekdayShort = new Intl.DateTimeFormat('fa-IR-u-ca-persian', { weekday: 'short' })
const dayNumber = new Intl.DateTimeFormat('fa-IR-u-ca-persian', { day: 'numeric' })
const monthShort = new Intl.DateTimeFormat('fa-IR-u-ca-persian', { month: 'short' })
const fullDay = new Intl.DateTimeFormat('fa-IR-u-ca-persian', { weekday: 'long', day: 'numeric', month: 'long' })

export function nextDays (count) {
  const days = []
  const today = new Date()

  for (let i = 0; i < count; i++) {
    const date = new Date(today.getFullYear(), today.getMonth(), today.getDate() + i, 12)
    days.push({
      iso: toIsoDate(date),
      weekday: weekdayShort.format(date),
      day: dayNumber.format(date),
      month: monthShort.format(date)
    })
  }

  return days
}

/** "2026-12-15T09:30:00+03:30" -> "۰۹:۳۰" (the time in the salon's own timezone) */
export function timeOf (iso) {
  return toFaDigits(iso.slice(11, 16))
}

/** "2026-12-15T09:30:00+03:30" -> "سه‌شنبه ۲۴ آذر - ۰۹:۳۰" */
export function dateTimeLabel (iso) {
  const date = new Date(`${iso.slice(0, 10)}T12:00:00`)
  return `${fullDay.format(date)} - ${timeOf(iso)}`
}

const statuses = {
  pending: { label: 'در انتظار', color: 'warning' },
  confirmed: { label: 'تأییدشده', color: 'primary' },
  completed: { label: 'انجام‌شده', color: 'positive' },
  no_show: { label: 'عدم حضور', color: 'negative' },
  cancelled_by_customer: { label: 'لغوشده توسط شما', color: 'grey' },
  cancelled_by_barber: { label: 'لغوشده توسط آرایشگر', color: 'grey' }
}

export function bookingStatus (status) {
  return statuses[status] ?? { label: status, color: 'grey' }
}
