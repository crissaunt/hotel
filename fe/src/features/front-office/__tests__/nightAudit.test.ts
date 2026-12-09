import { describe, expect, it } from 'vitest'
import type { ApiChecklist, ApiNightAuditSummary } from '@/api/types'
import { buildAuditRunCsv, buildCurrentAuditCsv, summarizeAuditRun, type NightAuditRun } from '../stores/nightAudit'

const sampleRun: NightAuditRun = {
  id: '12',
  apiId: 12,
  businessDate: '2026-12-08',
  nextBusinessDate: '2026-12-09',
  roomCharges: 1200,
  otherCharges: 250,
  policyFees: 150,
  tax: 336,
  payments: 900,
  noShows: ['RES-101'],
  noShowDetails: [{ reservationId: 5, confirmationNumber: 'RES-101', guestName: 'Maria Santos' }],
  checklist: [
    { step: 'Room status matches housekeeping', result: 'Done' },
    { step: 'Arrivals checked in, marked no-show, or cancelled', result: 'Done' },
  ],
  completedAt: '2026-12-08T23:45:00Z',
  completedBy: 'Ana Cruz',
}

describe('nightAudit helpers', () => {
  it('summarizes a completed audit run accurately', () => {
    expect(summarizeAuditRun(sampleRun)).toEqual({
      roomCharges: 1200,
      otherCharges: 250,
      policyFees: 150,
      otherAndFees: 400,
      tax: 336,
      totalCharges: 1936,
      payments: 900,
      netDay: 1036,
    })
  })

  it('builds a CSV report for a historical night audit run', () => {
    const csv = buildAuditRunCsv(sampleRun)
    expect(csv).toContain('"Header","Business date","2026-12-08",""')
    expect(csv).toContain('"Revenue","Total charges","Room + other + fees + tax","1936.00"')
    expect(csv).toContain('"Checklist","Room status matches housekeeping","Done",""')
    expect(csv).toContain('"No-show","RES-101","Maria Santos",""')
  })

  it('builds a pre-close CSV reconciliation report from summary and checklist', () => {
    const summary: ApiNightAuditSummary = {
      business_date: '2026-12-09',
      currency: 'PHP',
      vat_rate: 0.21,
      previous_close_at: '2026-12-08T23:45:00Z',
      revenue: {
        posted_room_charges: '0.00',
        pending_room_charges: '500.00',
        pending_room_count: 2,
        total_room_charges: '500.00',
        other_charges: '100.00',
        charges_by_category: { 'Food & beverage': '100.00' },
        discounts: '0.00',
        policy_fees: '0.00',
        existing_tax: '21.00',
        pending_room_tax: '105.00',
        projected_tax: '126.00',
        projected_total_charges: '726.00',
        payments_received: '300.00',
        net_for_day: '426.00',
      },
      pending_room_nights: [],
      no_shows: [{ reservation_id: 9, confirmation_number: 'RES-202', guest: 'Juan Dela Cruz', guaranteed: true, fee_posted: '250.00' }],
      cashier: {
        tills: [{
          id: 1,
          business_date: '2026-12-09',
          name: 'Front desk 1',
          shift: 'Morning',
          status: 'Closed',
          opened_by: 'Ana Cruz',
          opened_at: '2026-12-09T08:00:00Z',
          closed_by: 'Ana Cruz',
          closed_at: '2026-12-09T16:00:00Z',
          opening_amount: '1000.00',
          closing_amount: '1300.00',
          expected_amount: '1300.00',
          variance: '0.00',
          variance_note: null,
          payment_count: 1,
          takings: '300.00',
          petty_outflow: '0.00',
        }],
        payments_by_method: [{ method: 'Cash', count: 1, total: '300.00' }],
        transactions: [{
          id: 1,
          receipt_number: 'OR-001',
          method: 'Cash',
          amount: '300.00',
          received_at: '2026-12-09T12:00:00Z',
          cashier: 'Ana Cruz',
          till_session_id: 1,
          till_name: 'Front desk 1',
          confirmation_number: 'RES-201',
          guest: 'Carla Reyes',
          window: 'A',
        }],
        payments_total: '300.00',
        petty_expenses: [],
        petty_expenses_total: '0.00',
      },
      folios: {
        guest_ledger: '426.00',
        in_house_company_ledger: '0.00',
        city_ledger: '150.00',
        items: [],
      },
    }
    const checklist: ApiChecklist = {
      business_date: '2026-12-09',
      can_close: true,
      steps: [{ key: 'tills', title: 'All tills counted and closed', blocking: true, done: true, items: [] }],
    }

    const csv = buildCurrentAuditCsv(summary, checklist)
    expect(csv).toContain('"Revenue","Projected total charges","Charges + tax","726.00"')
    expect(csv).toContain('"Payment method","Cash","1 transaction(s)","300.00"')
    expect(csv).toContain('"No-show","RES-202","Juan Dela Cruz","250.00"')
  })
})
