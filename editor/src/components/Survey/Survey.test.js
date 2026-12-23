import { screen } from '@testing-library/react'

import { renderWithProviders, setAppState } from 'tests/testUtils'
import { STATES } from 'helpers'
import { queryClient } from 'queryClient'
import surveyData from 'helpers/data/survey-detail.json'

import { Survey } from './Survey'

jest.mock('./SurveyHeader', () => ({
  SurveyHeader: () => <div data-testid="welcome-screen" />,
}))
jest.mock('./SurveyFooter', () => ({
  SurveyFooter: () => <div data-testid="end-screen" />,
}))
jest.mock('./SurveyBody', () => ({
  SurveyBody: () => <div data-testid="questions" />,
}))

const renderWith = async (surveyPermissions) => {
  queryClient.setQueryData([STATES.SURVEY], surveyData)
  await setAppState(STATES.USER_PERMISSIONS, {
    global: {},
    survey: {},
    effective: { surveyRead: true, surveyPermissions },
    surveyId: surveyData.surveyId,
  })
  await renderWithProviders(<Survey id={surveyData.surveyId} />)
}

describe('Survey', () => {
  test('Should show the questions with the survey content read permission', async () => {
    await renderWith({
      surveycontent: { read: true },
      surveylocale: { read: true },
    })

    expect(screen.getByTestId('questions')).toBeInTheDocument()
    expect(screen.getByTestId('welcome-screen')).toBeInTheDocument()
    expect(screen.getByTestId('end-screen')).toBeInTheDocument()
  })

  // As on the classic text elements page: The texts, but not the questions
  test('Should show only the welcome and end screens with the texts permission alone', async () => {
    await renderWith({
      surveycontent: { read: false },
      surveylocale: { read: true },
    })

    expect(screen.queryByTestId('questions')).toBeNull()
    expect(screen.getByTestId('welcome-screen')).toBeInTheDocument()
    expect(screen.getByTestId('end-screen')).toBeInTheDocument()
  })
})
