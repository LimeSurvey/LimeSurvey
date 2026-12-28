import { fireEvent } from '@testing-library/react'

import { onUserActivity } from '../userActivity'

describe('onUserActivity', () => {
  let callback
  let stop

  beforeEach(() => {
    jest.useFakeTimers()
    callback = jest.fn()
    stop = onUserActivity(callback)
  })

  afterEach(() => {
    stop()
    jest.restoreAllMocks()
    jest.useRealTimers()
  })

  // Dictation and assistive tools only send input and click
  it.each(['keyDown', 'pointerDown', 'wheel', 'touchStart', 'input', 'click'])(
    'notices %s, also when the editor stops the event',
    (event) => {
      const button = document.body.appendChild(document.createElement('button'))
      button.addEventListener(event.toLowerCase(), (e) => e.stopPropagation())
      fireEvent[event](button)
      button.remove()

      expect(callback).toHaveBeenCalledTimes(1)
    }
  )

  it('notices the switch to the tab, but not away from it', () => {
    const state = jest.spyOn(document, 'visibilityState', 'get')
    state.mockReturnValue('hidden')
    fireEvent(document, new Event('visibilitychange', { bubbles: true }))
    expect(callback).not.toHaveBeenCalled()

    state.mockReturnValue('visible')
    fireEvent(document, new Event('visibilitychange', { bubbles: true }))
    expect(callback).toHaveBeenCalledTimes(1)
  })

  // Browsers also send the event when the page changes under a resting mouse
  it('only notices a mouse that really moved', () => {
    const move = (screenX) => {
      window.dispatchEvent(new MouseEvent('pointermove', { screenX }))
      jest.advanceTimersByTime(5000)
    }
    move(10)
    move(10)
    expect(callback).not.toHaveBeenCalled()
    move(11)
    expect(callback).toHaveBeenCalledTimes(1)
  })

  it('reports continuous use at most once a second', () => {
    for (let i = 0; i < 20; i++) {
      fireEvent.keyDown(document.body)
      jest.advanceTimersByTime(100)
    }
    expect(callback).toHaveBeenCalledTimes(2)
  })

  it('can be stopped', () => {
    stop()
    fireEvent.keyDown(document.body)
    expect(callback).not.toHaveBeenCalled()
  })
})
