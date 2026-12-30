import { renderHook, waitFor } from '@testing-library/react'
import { QueryClientProvider } from '@tanstack/react-query'

import { queryClient } from 'queryClient'

import { useSurveyUpdatePermission } from './index'

const wrapper = ({ children }) => (
  <QueryClientProvider client={queryClient}>{children}</QueryClientProvider>
)

// The cloud editor imports the hook from the hooks index
describe('useSurveyUpdatePermission', () => {
  afterEach(() => {
    queryClient.removeQueries({
      queryKey: ['appState', 'sharing_update_permission'],
    })
  })

  test.each([true, false])(
    'Should report the survey update permission %s of the survey',
    async (hasSurveyUpdatePermission) => {
      const { result } = renderHook(
        () => useSurveyUpdatePermission({ sid: 1, hasSurveyUpdatePermission }),
        { wrapper }
      )

      await waitFor(() =>
        expect(result.current).toBe(hasSurveyUpdatePermission)
      )
    }
  )

  test('Should follow a change of the survey', async () => {
    const { result, rerender } = renderHook(
      ({ survey }) => useSurveyUpdatePermission(survey),
      {
        wrapper,
        initialProps: { survey: { sid: 1, hasSurveyUpdatePermission: true } },
      }
    )

    await waitFor(() => expect(result.current).toBe(true))

    rerender({ survey: { sid: 2, hasSurveyUpdatePermission: false } })

    await waitFor(() => expect(result.current).toBe(false))
  })
})
