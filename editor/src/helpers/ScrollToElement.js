import { IsElementOnScreen } from './IsElementOnScreen'

export const SETTLE_QUIET_TIME_IN_MS = 2000
export const SETTLE_MAX_TIME_IN_MS = 10000
const USER_SCROLL_EVENTS = ['wheel', 'touchstart', 'keydown', 'mousedown']

/**
 * Keeps an element in place while lazily mounted questions change the page
 * height, until the height is stable, the time limit passes or the user scrolls.
 *
 * @param {HTMLElement} element The element to keep in place.
 * @param {number} top The distance from the viewport top to keep, in pixels.
 * @returns {Function} Stops keeping the element in place.
 */
const keepElementInPlace = (element, top) => {
  let pageHeight = document.body.scrollHeight
  let quietTimeout

  // Ignore the observer's initial call so a running smooth scroll is not cut short.
  const realignIfPageChanged = () => {
    if (document.body.scrollHeight === pageHeight) return false
    pageHeight = document.body.scrollHeight

    const drift = element.getBoundingClientRect().top - top
    if (Math.abs(drift) > 1) {
      window.scrollTo({ top: window.scrollY + drift, behavior: 'instant' })
    }
    return true
  }

  const waitForQuiet = () => {
    clearTimeout(quietTimeout)
    quietTimeout = setTimeout(() => {
      // The observer may not have reported the last change yet.
      if (element.isConnected && realignIfPageChanged()) {
        waitForQuiet()
        return
      }
      stop()
    }, SETTLE_QUIET_TIME_IN_MS)
  }

  const observer = new ResizeObserver(() => {
    if (!element.isConnected) return stop()
    if (realignIfPageChanged()) waitForQuiet()
  })
  const maxTimeout = setTimeout(() => stop(), SETTLE_MAX_TIME_IN_MS)

  function stop() {
    observer.disconnect()
    clearTimeout(quietTimeout)
    clearTimeout(maxTimeout)
    USER_SCROLL_EVENTS.forEach((event) =>
      window.removeEventListener(event, stop, true)
    )
  }

  waitForQuiet()
  observer.observe(document.body)
  USER_SCROLL_EVENTS.forEach((event) =>
    window.addEventListener(event, stop, { capture: true, passive: true })
  )

  return stop
}

/**
 * Scrolls the element below the sticky top bar unless it is already on screen,
 * then keeps it in place.
 *
 * @param {HTMLElement|null} element The element to scroll to.
 * @param {number} offset The distance to leave above the element, in pixels.
 * @param {ScrollBehavior} behavior How to scroll: 'smooth', 'instant' or 'auto'.
 * @returns {Function|undefined} Cancels the pending scroll and stops keeping
 *   the element in place, or nothing when there is no element.
 */
export const ScrollToElement = (element, offset = 125, behavior = 'smooth') => {
  if (!element) return

  let stopKeepingInPlace = () => {}

  const timeout = setTimeout(() => {
    if (!element.isConnected) return

    if (IsElementOnScreen(element)) {
      stopKeepingInPlace = keepElementInPlace(
        element,
        element.getBoundingClientRect().top
      )
      return
    }

    window.scrollTo({
      top: element.getBoundingClientRect().top + window.scrollY - offset,
      behavior,
    })
    stopKeepingInPlace = keepElementInPlace(element, offset)
  }, 1)

  return () => {
    clearTimeout(timeout)
    stopKeepingInPlace()
  }
}
