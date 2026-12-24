import { act, render, screen, waitFor } from '@testing-library/react'

import { I18Provider } from './I18nextProvider'

const mockGetUserDetail = jest.fn()
const mockSetUserDetail = jest.fn()

const mockLogin = { isLoggedIn: true, userId: 1, token: 'token' }
let mockAuth = mockLogin

jest.mock('hooks', () => ({
  useAuth: () => mockAuth,
  useAppState: (key) =>
    key === 'userDetail' ? [{}, mockSetUserDetail] : [[], jest.fn()],
  useUserService: () => ({ getUserDetail: mockGetUserDetail }),
}))

jest.mock('../helpers', () => ({
  STATES: {
    USER_DETAIL: 'userDetail',
    ALL_AVAILABLE_LANGUAGES: 'allLanguages',
  },
  loadDayjsLocale: jest.fn(async () => 'en'),
}))

// auth, setLanguages, languages, isSurveyTranslation and onReady, passed through to the i18n factory
const extraArgs = [
  expect.anything(),
  expect.anything(),
  expect.anything(),
  undefined,
  expect.any(Function),
]

const renderProvider = () => {
  const i18n = jest.fn(() => ({}))
  render(
    <I18Provider i18n={i18n}>
      <div>editor content</div>
    </I18Provider>
  )
  return i18n
}

describe('I18Provider', () => {
  afterEach(() => {
    jest.clearAllMocks()
    mockAuth = mockLogin
  })

  test('keeps the language of the user when the login ends', async () => {
    mockGetUserDetail.mockResolvedValue({ lang: 'de' })
    const i18n = jest.fn((language) => ({ language }))
    const getProvider = () => (
      <I18Provider i18n={i18n}>
        <div>editor content</div>
      </I18Provider>
    )
    const { rerender } = render(getProvider())
    await waitFor(() => expect(i18n).toHaveBeenCalledWith('de', ...extraArgs))
    // The translations are loaded
    await act(async () => i18n.mock.lastCall[5]())
    i18n.mockClear()

    mockAuth = { isLoggedIn: false }
    rerender(getProvider())

    expect(i18n).not.toHaveBeenCalled()
    expect(screen.getByText('editor content')).toBeInTheDocument()
  })

  test('uses English without a login', async () => {
    mockAuth = { isLoggedIn: false }
    const i18n = renderProvider()

    await waitFor(() => expect(i18n).toHaveBeenCalledWith('en', ...extraArgs))
  })

  test('uses the language of the user', async () => {
    mockGetUserDetail.mockResolvedValue({ lang: 'de' })
    const i18n = renderProvider()

    await waitFor(() => expect(i18n).toHaveBeenCalledWith('de', ...extraArgs))
    expect(mockSetUserDetail).toHaveBeenCalledWith({ lang: 'de' })
  })

  test.each([
    ['the request throws', () => Promise.reject(new Error('network'))],
    ['the request returns nothing', () => Promise.resolve(undefined)],
    [
      'the request returns an error object',
      () => Promise.resolve({ code: 'SERVER_ERROR', httpStatus: 500 }),
    ],
  ])('falls back to English when %s', async (_, response) => {
    mockGetUserDetail.mockImplementation(response)
    const i18n = renderProvider()

    await waitFor(() => expect(i18n).toHaveBeenCalledWith('en', ...extraArgs))
  })

  // Otherwise the labels of the editor are empty until then
  test('renders the editor in English while the user language is still loading', () => {
    mockGetUserDetail.mockImplementation(() => new Promise(() => {}))
    const i18n = renderProvider()

    expect(screen.getByText('editor content')).toBeInTheDocument()
    expect(i18n).toHaveBeenCalledTimes(1)
    expect(i18n).toHaveBeenCalledWith('en', ...extraArgs)
  })

  test('keeps the input of the editor when the user language is English', async () => {
    mockGetUserDetail.mockResolvedValue({ lang: 'en' })
    const i18n = jest.fn((language, ...args) => {
      args[4]()
      return { language }
    })
    render(
      <I18Provider i18n={i18n}>
        <input aria-label="Title" />
      </I18Provider>
    )
    const input = screen.getByLabelText('Title')
    await waitFor(() =>
      expect(mockSetUserDetail).toHaveBeenCalledWith({ lang: 'en' })
    )
    await act(async () => {})

    expect(screen.getByLabelText('Title')).toBe(input)
  })
})
