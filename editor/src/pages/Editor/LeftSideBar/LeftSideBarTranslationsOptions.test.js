// Import shared mocks
import 'tests/mocks'

import { waitFor } from '@testing-library/react'

import { renderWithProviders, setAppState } from 'tests/testUtils'
import { STATES } from 'helpers'
import { translationsPanelOptions } from 'shared/translationPanelOptions'

import { LeftSideBar } from './LeftSideBar'

jest.mock('shared/translationPanelOptions', () => ({
  translationsPanelOptions: jest.fn(() => []),
}))

// Overrides, e.g. the cloud's translation files, show entries by permission
describe('LeftSideBar translations options', () => {
  test('Should pass the effective permissions to the translations options', async () => {
    const effective = { surveyContentImport: true, surveyExport: false }
    await renderWithProviders(<LeftSideBar surveyId={1} />)

    await setAppState(STATES.USER_PERMISSIONS, { effective })

    await waitFor(() =>
      expect(translationsPanelOptions).toHaveBeenLastCalledWith(
        1,
        expect.anything(),
        effective
      )
    )
  })
})
