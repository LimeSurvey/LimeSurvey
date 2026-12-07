import { screen } from '@testing-library/react'

import 'tests/mocks'
import { renderWithProviders, setSurveyUpdatePermission } from 'tests/testUtils'

import { QuestionCodeAttribute } from './QuestionCodeAttribute'

describe('QuestionCodeAttribute', () => {
  afterEach(async () => {
    await setSurveyUpdatePermission(true)
  })

  test('Should lock the question code without survey update permission', async () => {
    await renderWithProviders(
      <QuestionCodeAttribute value="Q1" noPermissionDisabled={true} />
    )
    await setSurveyUpdatePermission(false)

    // Read-only keeps the code selectable, so it can be copied
    expect(screen.getByTestId('question-code')).toHaveAttribute('readonly')
    expect(screen.getByTestId('question-code')).toBeEnabled()
  })

  test('Should keep the question code editable with survey update permission', async () => {
    await renderWithProviders(
      <QuestionCodeAttribute value="Q1" noPermissionDisabled={true} />
    )
    await setSurveyUpdatePermission(true)

    expect(screen.getByTestId('question-code')).toBeEnabled()
    expect(screen.getByTestId('question-code')).not.toHaveAttribute('readonly')
  })
})
