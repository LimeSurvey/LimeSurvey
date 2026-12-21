// Import shared mocks
import 'tests/mocks'

import { renderWithProviders } from 'tests/testUtils'
import { SurveyFooter } from './SurveyFooter'
import { fireEvent, screen } from '@testing-library/react'
import { queryClient } from 'queryClient'
import { Entities, STATES } from 'helpers'
import surveyData from 'helpers/data/survey-detail.json'

describe('SurveyFooter', () => {
  beforeEach(async () => {})

  test('Survey footer should render the finish button', async () => {
    await renderWithProviders(
      <SurveyFooter
        language="en"
        update={() => {}}
        isEmpty={!surveyData.survey.questionGroups?.length}
        survey={surveyData.survey}
      />
    )

    const finishButton = await screen.findByTestId(
      'survey-footer-finish-button'
    )

    expect(finishButton).toBeInTheDocument()
  })

  test('Survey footer end text editor should use rich text toolbar mode', async () => {
    await renderWithProviders(
      <SurveyFooter
        language="en"
        update={() => {}}
        isEmpty={!surveyData.survey.questionGroups?.length}
        survey={surveyData.survey}
      />
    )

    const endTextEditor = await screen.findByTestId(
      'survey-footer-end-text-content-editor'
    )

    expect(endTextEditor.getAttribute('data-show-toolbar')).toBe('true')
    expect(endTextEditor.getAttribute('data-use-rich-text-editor')).toBe('true')
  })

  test('Editing the end text queues only the end text', async () => {
    queryClient.setQueryData([STATES.SURVEY], surveyData)
    queryClient.setQueryData([STATES.BUFFER], [])
    await renderWithProviders(
      <SurveyFooter
        language="en"
        update={() => {}}
        isEmpty={!surveyData.survey.questionGroups?.length}
        survey={surveyData.survey}
      />
    )

    fireEvent.input(
      await screen.findByTestId('survey-footer-end-text-content-editor'),
      { target: { textContent: 'Edited text' } }
    )

    const operations = queryClient.getQueryData([STATES.BUFFER])
    expect(operations).toHaveLength(1)
    expect(operations[0].entity).toBe(Entities.languageSetting)
    expect(operations[0].props).toEqual({ en: { endText: 'Edited text' } })
  })
})
