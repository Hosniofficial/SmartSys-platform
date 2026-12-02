import assert from 'node:assert/strict'
import test from 'node:test'
import { stripPreviewScripts } from '../src/utils/stripPreviewScripts.js'

test('removes inline and external scripts while preserving preview markup', () => {
  const html = '<html><body><h1>Preview</h1><script>window.print()</script><script src="/print.js"></script></body></html>'

  assert.equal(
    stripPreviewScripts(html),
    '<html><body><h1>Preview</h1></body></html>'
  )
})

test('removes scripts with mixed-case tags and multiline contents', () => {
  const html = '<div>Before</div><ScRiPt type="text/javascript">\nwindow.print()\n</sCrIpT><div>After</div>'

  assert.equal(
    stripPreviewScripts(html),
    '<div>Before</div><div>After</div>'
  )
})
