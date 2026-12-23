import { describe, expect, it } from 'vitest'
import { label, money, withOffset } from '../../resources/js/api'

describe('workspace formatting', () => {
    it('displays tools and event names without API separators', () => {
        expect(label('checkContractorAvailability')).toBe('Check Contractor Availability')
        expect(label('approval.expired')).toBe('Approval expired')
    })
    it('converts usage micros to dollars and normalizes appointment timestamps', () => {
        expect(money(15000)).toBe('$0.015')
        expect(withOffset('2026-12-24T10:30:00.000Z')).toBe('2026-12-24T10:30:00+00:00')
    })
})
