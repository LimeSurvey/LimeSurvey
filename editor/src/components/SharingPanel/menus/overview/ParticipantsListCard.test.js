import { screen } from '@testing-library/react'

import 'tests/mocks'
import { renderWithProviders, setAppState } from 'tests/testUtils'
import { STATES } from 'helpers'

import { ParticipantsListCard } from './ParticipantsListCard'

describe('ParticipantsListCard', () => {
  afterEach(async () => {
    await setAppState(STATES.HAS_PARTICIPANTS_ACCESS_PERMISSION, true)
  })

  test('shows the card with access to the participant list', async () => {
    await renderWithProviders(<ParticipantsListCard surveyId={1} />)

    expect(screen.getByText('Create participant list')).toBeInTheDocument()
  })

  test('hides the card without access to the participant list', async () => {
    await renderWithProviders(<ParticipantsListCard surveyId={1} />)
    await setAppState(STATES.HAS_PARTICIPANTS_ACCESS_PERMISSION, false)

    expect(screen.queryByText('Create participant list')).toBeNull()
  })
})
