import { screen } from '@testing-library/react'

import 'tests/mocks'
import { renderWithProviders } from 'tests/testUtils'
import { getQuestionTypeInfo } from '../getQuestionTypeInfo'

import { OptionQuestionEditMode } from './OptionQuestionEditMode'

jest.mock('components/UIComponents/ContentEditor/TinyMCE/TinyMCE', () => ({
  TinyMCE: () => null,
}))

const answers = [
  { aid: 1, code: 'A1', sortOrder: 0, l10ns: { en: { answer: 'One' } } },
  { aid: 2, code: 'A2', sortOrder: 1, l10ns: { en: { answer: 'Two' } } },
]

// isFocused is only true when the question is focused and the user may
// update the survey content (see QuestionBody)
const renderEditMode = (isFocused) =>
  renderWithProviders(
    <OptionQuestionEditMode
      question={{
        questionThemeName: getQuestionTypeInfo().SINGLE_CHOICE_LIST_RADIO.theme,
      }}
      isFocused={isFocused}
      language="en"
      _children={answers}
      handleChildLUpdate={jest.fn()}
      handleChildAdd={jest.fn()}
      handleOnChildDragEnd={jest.fn()}
      handleChildDelete={jest.fn()}
      handleChildCodeUpdate={jest.fn()}
      handleChildAssessmentValueUpdate={jest.fn()}
    />
  )

describe('OptionQuestionEditMode add button', () => {
  test('Should be hidden without survey content update permission', async () => {
    await renderEditMode(false)

    expect(screen.queryByTestId('add-child-button')).toBeNull()
  })

  test('Should be shown with survey content update permission', async () => {
    await renderEditMode(true)

    expect(screen.getByRole('button', { name: 'Add answer' })).toBeEnabled()
  })
})
