import { IsElementOnScreen } from './IsElementOnScreen'

// Questions mount lazily near the viewport and replace placeholders of a
// different height, so the page keeps shifting for a while after a jump. On a
// large survey the first editors can mount seconds later, so keep the element
// in place until the page height has been stable for a while.
export const SETTLE_QUIET_TIME_IN_MS = 2000
export const SETTLE_MAX_TIME_IN_MS = 10000
const USER_SCROLL_EVENTS = ['wheel', 'touchstart', 'keydown', 'mousedown']

/**
 * Keeps an element at the same distance from the top of the viewport while
 * the page height changes, until the height has been stable for a while, the
 * maximum time has passed or the user takes over.
 *
 * @param {HTMLElement} element The element to keep in place.
 * @param {number} top The distance from the viewport top to keep, in pixels.
 * @returns {Function} Stops keeping the element in place.
 */
const keepElementInPlace = (element, top) => {
  if (typeof ResizeObserver === 'undefined') return () => {}

  let pageHeight = document.body.scrollHeight
  let quietTimeout

  // Returns whether the page height changed since the last check. The
  // observer also fires once when it starts: Only reacting to real changes
  // keeps a smooth scroll that is still running from being cut short.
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
      // A busy main thread can run this timer before the observer reports a
      // change that already happened, so check once more before stopping.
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
 * Scrolls the window so the element sits below the sticky top bar, unless it
 * is already on screen, then keeps it there while lazily loaded content
 * around it changes the page height.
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
