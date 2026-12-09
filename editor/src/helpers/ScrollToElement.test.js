import {
  ScrollToElement,
  SETTLE_MAX_TIME_IN_MS,
  SETTLE_QUIET_TIME_IN_MS,
} from './ScrollToElement'

let resizeCallbacks
let elementTop
let pageHeight

const resizePage = (newTop, newHeight = pageHeight + 100) => {
  elementTop = newTop
  pageHeight = newHeight
  resizeCallbacks.forEach((callback) => callback())
}

beforeEach(() => {
  jest.useFakeTimers()
  resizeCallbacks = []
  elementTop = 2000
  pageHeight = 5000

  global.ResizeObserver = class {
    constructor(callback) {
      this.callback = callback
    }
    observe() {
      resizeCallbacks.push(this.callback)
    }
    disconnect() {
      resizeCallbacks = resizeCallbacks.filter((c) => c !== this.callback)
    }
  }
  jest
    .spyOn(document.body, 'scrollHeight', 'get')
    .mockImplementation(() => pageHeight)
  window.scrollTo = jest.fn()
})

afterEach(() => {
  jest.useRealTimers()
  jest.restoreAllMocks()
  document.body.innerHTML = ''
})

const createElement = () => {
  const element = document.createElement('div')
  document.body.appendChild(element)
  element.getBoundingClientRect = () => ({
    top: elementTop,
    bottom: elementTop + 50,
  })
  return element
}

test('scrolls to the element and keeps it in place while the page grows', () => {
  const element = createElement()

  ScrollToElement(element, 125, 'instant')
  jest.advanceTimersByTime(1)
  expect(window.scrollTo).toHaveBeenLastCalledWith({
    top: 2000 - 125,
    behavior: 'instant',
  })

  // Lazily mounted content above pushes the element 300px too far down.
  resizePage(125 + 300)
  expect(window.scrollTo).toHaveBeenLastCalledWith({
    top: window.scrollY + 300,
    behavior: 'instant',
  })
})

test('does not cut a smooth scroll short when the page height is unchanged', () => {
  const element = createElement()

  ScrollToElement(element)
  jest.advanceTimersByTime(1)
  expect(window.scrollTo).toHaveBeenCalledTimes(1)

  resizePage(900, pageHeight)
  expect(window.scrollTo).toHaveBeenCalledTimes(1)
})

test('stops keeping the element in place once the user scrolls', () => {
  const element = createElement()

  ScrollToElement(element, 125, 'instant')
  jest.advanceTimersByTime(1)
  window.dispatchEvent(new Event('wheel'))

  resizePage(800)
  expect(window.scrollTo).toHaveBeenCalledTimes(1)
})

test('stops keeping the element in place once the page height is stable', () => {
  const element = createElement()

  ScrollToElement(element, 125, 'instant')
  jest.advanceTimersByTime(1 + SETTLE_QUIET_TIME_IN_MS)

  resizePage(800)
  expect(window.scrollTo).toHaveBeenCalledTimes(1)
})

test('keeps waiting while the page height keeps changing', () => {
  const element = createElement()

  ScrollToElement(element, 125, 'instant')
  jest.advanceTimersByTime(1 + SETTLE_QUIET_TIME_IN_MS - 100)
  resizePage(300)
  jest.advanceTimersByTime(SETTLE_QUIET_TIME_IN_MS - 100)
  resizePage(500)

  expect(window.scrollTo).toHaveBeenCalledTimes(3)
})

test('realigns a change the observer has not reported yet before stopping', () => {
  const element = createElement()

  ScrollToElement(element, 125, 'instant')
  jest.advanceTimersByTime(1)
  elementTop = 425
  pageHeight += 100
  jest.advanceTimersByTime(SETTLE_QUIET_TIME_IN_MS)

  expect(window.scrollTo).toHaveBeenLastCalledWith({
    top: window.scrollY + 300,
    behavior: 'instant',
  })
})

test('stops keeping the element in place after the maximum time', () => {
  const element = createElement()

  ScrollToElement(element, 125, 'instant')
  jest.advanceTimersByTime(1)
  for (let elapsed = 0; elapsed < SETTLE_MAX_TIME_IN_MS; elapsed += 1000) {
    resizePage(126)
    jest.advanceTimersByTime(1000)
  }
  const callCount = window.scrollTo.mock.calls.length

  resizePage(800)
  expect(window.scrollTo).toHaveBeenCalledTimes(callCount)
})

test('cancels the scroll and the pinning when cleaned up', () => {
  const element = createElement()

  const cleanUp = ScrollToElement(element, 125, 'instant')
  cleanUp()
  jest.advanceTimersByTime(1)

  expect(window.scrollTo).not.toHaveBeenCalled()
  expect(resizeCallbacks).toHaveLength(0)
})

test('keeps an element that is already on screen where it is', () => {
  elementTop = 400
  const element = createElement()

  ScrollToElement(element)
  jest.advanceTimersByTime(1)
  expect(window.scrollTo).not.toHaveBeenCalled()

  resizePage(650)
  expect(window.scrollTo).toHaveBeenLastCalledWith({
    top: window.scrollY + 250,
    behavior: 'instant',
  })
})
