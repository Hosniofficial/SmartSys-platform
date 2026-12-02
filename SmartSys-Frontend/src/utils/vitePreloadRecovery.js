const recoveryKey = 'smartsys:vite-preload-recovery-url'

export function installVitePreloadRecovery(router, targetWindow = window) {
  targetWindow.addEventListener('vite:preloadError', (event) => {
    const currentUrl = targetWindow.location.href
    if (targetWindow.sessionStorage.getItem(recoveryKey) === currentUrl) {
      targetWindow.sessionStorage.removeItem(recoveryKey)
      return
    }

    event.preventDefault()
    targetWindow.sessionStorage.setItem(recoveryKey, currentUrl)
    targetWindow.location.reload()
  })

  router.afterEach(() => {
    targetWindow.sessionStorage.removeItem(recoveryKey)
  })
}
