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
    await act(async () => i18n.mock.calls[0][5]())

    mockAuth = { isLoggedIn: false }
    rerender(getProvider())

    expect(i18n).toHaveBeenCalledTimes(1)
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

  test('renders the editor while the user language is still loading', () => {
    mockGetUserDetail.mockImplementation(() => new Promise(() => {}))
    renderProvider()

    expect(screen.getByText('editor content')).toBeInTheDocument()
  })
})
