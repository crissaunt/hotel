import { afterEach, expect, test, vi } from 'vitest'
import { usePrintDocument } from '../usePrintDocument'
import type { GuestDocument } from '../guestDocuments'

const doc: GuestDocument = { kind: 'voucher', title: 'Accommodation voucher', number: 'VCH-RES-1', issuedOn: '2026-11-23', hotelName: 'H', addressee: 'A', lines: [], notes: [] }

afterEach(() => { vi.unstubAllGlobals() })

test('keeps the document mounted until the browser has finished printing', async () => {
  // Browsers whose print() returns before printing (Safari, some previews) must still get the page.
  const fakeWindow = Object.assign(new EventTarget(), { print: vi.fn() })
  vi.stubGlobal('window', fakeWindow)
  const { printDocument, printGuestDocument } = usePrintDocument()

  await printGuestDocument(() => doc)
  expect(fakeWindow.print).toHaveBeenCalledOnce()
  expect(printDocument.value?.number).toBe('VCH-RES-1')

  fakeWindow.dispatchEvent(new Event('afterprint'))
  expect(printDocument.value).toBeNull()
})

test('shows the builder error and does not print', async () => {
  const fakeWindow = Object.assign(new EventTarget(), { print: vi.fn() })
  vi.stubGlobal('window', fakeWindow)
  const { printError, printGuestDocument } = usePrintDocument()

  await printGuestDocument(() => { throw new Error('A cancelled booking has no voucher.') })
  expect(printError.value).toBe('A cancelled booking has no voucher.')
  expect(fakeWindow.print).not.toHaveBeenCalled()
})
