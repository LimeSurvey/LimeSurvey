// Dictation and assistive tools only send input and click
const ACTIVITY_EVENTS = [
  'click',
  'input',
  'keydown',
  'pointerdown',
  'pointermove',
  'touchstart',
  'visibilitychange',
  'wheel',
]
const REPORT_INTERVAL_MILLISECONDS = 1000

// Whether this tab was used since the server was last told
let isUsed = false

export const isEditorUsed = () => isUsed

export const markEditorUsed = () => {
  isUsed = true
}

export const clearEditorUse = () => {
  isUsed = false
}

/**
 * Calls back when the user uses this tab, at most once a second.
 *
 * @param {Function} callback The callback.
 * @returns {Function} Stops the calls.
 */
export const onUserActivity = (callback) => {
  let reportedAt = -Infinity
  let mousePosition = null

  // Browsers also send the event when the page changes under a resting mouse
  const isMouseMoved = ({ screenX, screenY }) => {
    const previous = mousePosition
    mousePosition = { screenX, screenY }
    return (
      !!previous &&
      (previous.screenX !== screenX || previous.screenY !== screenY)
    )
  }

  const handleEvent = (event) => {
    if (
      (event.type === 'pointermove' && !isMouseMoved(event)) ||
      (event.type === 'visibilitychange' &&
        document.visibilityState !== 'visible') ||
      Math.abs(Date.now() - reportedAt) < REPORT_INTERVAL_MILLISECONDS
    ) {
      return
    }
    reportedAt = Date.now()
    callback()
  }

  // Before the editor can stop the event
  const options = { capture: true, passive: true }
  ACTIVITY_EVENTS.forEach((type) =>
    window.addEventListener(type, handleEvent, options)
  )
  return () =>
    ACTIVITY_EVENTS.forEach((type) =>
      window.removeEventListener(type, handleEvent, options)
    )
}
