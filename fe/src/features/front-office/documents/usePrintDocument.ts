import { nextTick, ref } from 'vue'
import type { GuestDocument } from './guestDocuments'

/** Builds a guest document, mounts it in <GuestDocumentPrint>, then opens the browser's print dialog. */
export function usePrintDocument() {
  const printDocument = ref<GuestDocument | null>(null)
  const printError = ref('')

  async function printGuestDocument(build: () => GuestDocument) {
    printError.value = ''
    try {
      printDocument.value = build()
    } catch (error) {
      printError.value = error instanceof Error ? error.message : 'This document could not be prepared.'
      return
    }
    await nextTick()
    // Unmount once printing is over, so a later folio or registration-card print shows only that page.
    // Some browsers return from print() before printing, so wait for 'afterprint' rather than clearing now.
    window.addEventListener('afterprint', () => { printDocument.value = null }, { once: true })
    window.print()
  }

  return { printDocument, printError, printGuestDocument }
}
