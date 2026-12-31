// Import shared mocks
import 'tests/mocks'

import { screen } from '@testing-library/react'
import { renderWithProviders } from 'tests/testUtils'

import { SurveyLogicModal } from './SurveyLogicModal'

describe('SurveyLogicModal', () => {
  test('Should have a name for screen readers', async () => {
    renderWithProviders(<SurveyLogicModal show sid={123} language="en" />)

    expect(
      await screen.findByRole('dialog', { name: 'Survey logic overview' })
    ).toBeInTheDocument()
  })
})
