import { QUESTION_TYPE_RETRY_BUTTON_ID } from 'components/QuestionTypeSelector/constants'
import { getTutorialQuestionTypeClick } from './getTutorialQuestionTypeClick'

const MULTIPLE_CHOICE_ITEM_ID = 'question-type-multiplechoice-item'

/**
 * Renders question type items like the question type selector does.
 * @param {{theme: string, disabled?: boolean}[]} items
 */
const renderItems = (items) => {
  document.body.innerHTML = `
    <div id="topbar-question-inserter">
      <input id="question-type-search" />
      <button id="${QUESTION_TYPE_RETRY_BUTTON_ID}"><span>Try again</span></button>
      ${items
        .map(
          ({ theme, disabled }) => `
        <div id="question-type-${theme}-item"${disabled ? ' aria-disabled="true"' : ''}>
          <span id="question-type-${theme}-item-span">${theme}</span>
        </div>`
        )
        .join('')}
    </div>`
}

const click = (id, isMultipleChoiceOffered = true) =>
  getTutorialQuestionTypeClick(
    document.getElementById(id),
    MULTIPLE_CHOICE_ITEM_ID,
    isMultipleChoiceOffered
  )

describe('getTutorialQuestionTypeClick', () => {
  afterEach(() => {
    document.body.innerHTML = ''
  })

  test('Should continue on the multiple choice item and its label', () => {
    renderItems([{ theme: 'multiplechoice' }, { theme: 'listradio' }])

    expect(click('question-type-multiplechoice-item')).toBe('continue')
    expect(click('question-type-multiplechoice-item-span')).toBe('continue')
  })

  test('Should block other question types, the search field and empty space', () => {
    renderItems([{ theme: 'multiplechoice' }, { theme: 'listradio' }])

    expect(click('question-type-listradio-item-span')).toBe('block')
    expect(click('question-type-search')).toBe('block')
    expect(click('topbar-question-inserter')).toBe('block')
  })

  test('Should block the multiple choice item while it is disabled', () => {
    renderItems([{ theme: 'multiplechoice', disabled: true }])

    expect(click('question-type-multiplechoice-item-span')).toBe('block')
  })

  test('Should continue on any offered question type when multiple choice is hidden', () => {
    renderItems([{ theme: 'listradio' }, { theme: 'yesno', disabled: true }])

    expect(click('question-type-listradio-item-span', false)).toBe('continue')
    expect(click('question-type-yesno-item', false)).toBe('block')
  })

  test('Should block other question types when a search removed the multiple choice item', () => {
    // Multiple choice is offered, but the search left only the list question types on the page
    renderItems([{ theme: 'listradio' }])

    expect(click('question-type-listradio-item-span')).toBe('block')
  })

  test('Should let the Try again button through', () => {
    renderItems([{ theme: 'multiplechoice', disabled: true }])

    expect(
      getTutorialQuestionTypeClick(
        document.querySelector(`#${QUESTION_TYPE_RETRY_BUTTON_ID} span`),
        MULTIPLE_CHOICE_ITEM_ID,
        true
      )
    ).toBe('allow')
  })

  test('Should block a click without an element', () => {
    expect(
      getTutorialQuestionTypeClick(null, MULTIPLE_CHOICE_ITEM_ID, true)
    ).toBe('block')
  })
})
