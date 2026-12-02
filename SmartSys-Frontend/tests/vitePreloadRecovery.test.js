import assert from 'node:assert/strict'
import test from 'node:test'
import { installVitePreloadRecovery } from '../src/utils/vitePreloadRecovery.js'

function createBrowserWindow() {
  const listeners = new Map()
  const storage = new Map()
  let reloadCount = 0

  return {
    targetWindow: {
      addEventListener: (name, listener) => listeners.set(name, listener),
      location: {
        href: 'https://smart-sys.pages.dev/sales/quotations',
        reload: () => { reloadCount += 1 }
      },
      sessionStorage: {
        getItem: (key) => storage.get(key) ?? null,
        setItem: (key, value) => storage.set(key, value),
        removeItem: (key) => storage.delete(key)
      }
    },
    getListener: (name) => listeners.get(name),
    getStorage: (key) => storage.get(key),
    getReloadCount: () => reloadCount
  }
}

test('stale Vite chunks trigger one page reload per failed navigation', () => {
  const browser = createBrowserWindow()
  const afterEachHooks = []
  installVitePreloadRecovery(
    { afterEach: (hook) => afterEachHooks.push(hook) },
    browser.targetWindow
  )

  let prevented = false
  browser.getListener('vite:preloadError')({ preventDefault: () => { prevented = true } })
  assert.equal(prevented, true)
  assert.equal(browser.getReloadCount(), 1)

  prevented = false
  browser.getListener('vite:preloadError')({ preventDefault: () => { prevented = true } })
  assert.equal(prevented, false)
  assert.equal(browser.getReloadCount(), 1)
  assert.equal(browser.getStorage('smartsys:vite-preload-recovery-url'), undefined)

  afterEachHooks[0]()
  browser.getListener('vite:preloadError')({ preventDefault: () => { prevented = true } })
  assert.equal(browser.getReloadCount(), 2)
})
