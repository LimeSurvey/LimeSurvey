import { QUESTION_TYPE_RETRY_BUTTON_ID } from 'components/QuestionTypeSelector/constants'

/**
 * Tells what a click in the question inserter means for the tutorial step "Select a question type".
 * The step asks for a multiple choice question: Clicking that item adds it and continues the tutorial.
 * An administrator can hide the multiple choice theme, then any offered question type continues it.
 * A disabled item (the question types are still loading) adds nothing, so it doesn't continue.
 * @param {EventTarget} target The clicked element
 * @param {string} multipleChoiceItemId Id of the multiple choice item of the selector
 * @returns {'continue'|'allow'|'block'} continue: a question is added, go to the next step;
 *   allow: let the click through without going on (e.g. "Try again"); block: ignore the click
 */
export const getTutorialQuestionTypeClick = (target, multipleChoiceItemId) => {
  const element = target instanceof Element ? target : null
  if (element?.closest(`#${QUESTION_TYPE_RETRY_BUTTON_ID}`)) {
    return 'allow'
  }

  // The items have the id question-type-<theme>-item, their label question-type-<theme>-item-span
  const item = element?.closest('[id^="question-type-"][id$="-item"]')
  if (!item || item.getAttribute('aria-disabled') === 'true') {
    return 'block'
  }

  const multipleChoiceItem = document.getElementById(multipleChoiceItemId)
  return !multipleChoiceItem || item === multipleChoiceItem
    ? 'continue'
    : 'block'
}
