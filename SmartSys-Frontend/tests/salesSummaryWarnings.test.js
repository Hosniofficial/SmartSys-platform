import assert from 'node:assert/strict'
import test from 'node:test'
import { shouldWarnAboutMissingCogs } from '../src/utils/salesSummaryWarnings.js'

test('fully returned sales do not trigger a missing COGS warning', () => {
  assert.equal(shouldWarnAboutMissingCogs({ netSales: 0, cogsTotal: 0 }), false)
})

test('positive net sales without recorded COGS trigger a warning', () => {
  assert.equal(shouldWarnAboutMissingCogs({ netSales: 1, cogsTotal: 0 }), true)
})
