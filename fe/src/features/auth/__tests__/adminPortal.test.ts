import { describe, expect, it } from 'vitest'
import { ADMIN_HOME, adminPortalRedirect, depositMethods, isAdminPortalPath } from '@/features/auth/adminPortal'

describe('adminPortalRedirect', () => {
  it('lets an admin stay in the admin portal', () => {
    for (const path of ['/admin', '/admin/', '/admin/overview', '/admin/room-rates', '/admin/reservations'])
      expect(adminPortalRedirect(path, true)).toBeNull()
  })

  it('sends an admin back to the admin overview from every other portal', () => {
    for (const path of ['/', '/rooms', '/desk', '/calendar', '/reservations', '/cashiering', '/night-audit', '/messages', '/no-access', '/housekeeping/floor', '/restaurant/pos', '/events/management'])
      expect(adminPortalRedirect(path, true)).toBe(ADMIN_HOME)
  })

  it('does not treat look-alike paths as the admin portal', () => {
    expect(isAdminPortalPath('/administrator')).toBe(false)
    expect(isAdminPortalPath('/admin-tools')).toBe(false)
    expect(adminPortalRedirect('/administrator', true)).toBe(ADMIN_HOME)
  })

  it('never redirects someone who is not an admin', () => {
    expect(adminPortalRedirect('/desk', false)).toBeNull()
    expect(adminPortalRedirect('/admin/overview', false)).toBeNull()
  })
})

describe('depositMethods', () => {
  it('leaves out cash for admins, who have no till to take it into', () => {
    expect(depositMethods(true)).toEqual(['Card', 'Mobile money', 'Bank transfer'])
  })

  it('keeps cash for front office staff', () => {
    expect(depositMethods(false)).toEqual(['Card', 'Cash', 'Mobile money', 'Bank transfer'])
  })
})
