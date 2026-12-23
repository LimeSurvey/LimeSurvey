import { useEffect, useState } from 'react'

import { useAppState, useFocused } from 'hooks'
import { useFieldLock } from 'hooks/useFieldLock'
import { TestValidation } from '../../Survey/Questions/QuestionCodeSchema'
import { STATES } from '../../../helpers'
import { Form, FormControl } from 'react-bootstrap'
import { showErrorMessage } from '../../ConditionDesigner/utils/conditionAlertHelpers'
import { ExclamationMark } from '../../icons'
import { TooltipContainer } from '../../TooltipContainer/TooltipContainer'
// note: make it faster using debounce ... read about it.
/**
 * Renders the question code field with its uniqueness and format validation.
 * @param {Object} props Component properties.
 * @param {string} props.value The question code.
 * @param {Function} props.update Saves the changed question code.
 * @param {boolean} props.disabled Whether the field is disabled for another reason.
 * @param {boolean} props.activeDisabled Whether the field is locked because the survey is active.
 * @param {boolean} props.noPermissionDisabled Whether the field is locked without survey update permission.
 * @param {boolean} props.noAccessDisabled Whether the field is locked because the user has no access to it.
 * @returns {JSX.Element} The question code field.
 */
export const QuestionCodeAttribute = ({
  value,
  update,
  disabled = false,
  activeDisabled = false,
  noPermissionDisabled = false,
  noAccessDisabled = false,
}) => {
  const { isDisabled, isReadOnly, toolTip } = useFieldLock({
    activeDisabled,
    disabled,
    noPermissionDisabled,
    noAccessDisabled,
  })
  const [codeToQuestion, setCodeToQuestion] = useAppState(
    STATES.CODE_TO_QUESTION,
    {}
  )
  const [errorMessage, setErrorMessage] = useState('')
  const [inputValue, setInputValue] = useState(value)
  const { focused } = useFocused()

  useEffect(() => {
    setInputValue(value)
    validateCode(value)
  }, [focused?.qid])

  const validateCode = (value) => {
    const matchingKey = codeToQuestion
      ? Object.keys(codeToQuestion).find(
          (key) => key.toUpperCase() === value?.toUpperCase()
        )
      : null
    const { question } = matchingKey
      ? codeToQuestion[matchingKey]
      : { question: null }
    const questionIsNotFocused = question?.title !== focused?.title
    const codeExist = question && questionIsNotFocused

    let newErrorMessage = ''
    if (value) {
      newErrorMessage = TestValidation(value).error
        ? t('Only letters and numbers are allowed.')
        : ''
    }
    if (codeExist) {
      newErrorMessage = t('Question codes must be unique.')
    }

    setErrorMessage(newErrorMessage)
    return newErrorMessage
  }

  const updateCodeToQuestion = (newValue) => {
    const newCodeToQuestion = { ...codeToQuestion }
    // find question using focused qid
    const keyToUpdate = Object.keys(newCodeToQuestion).find(
      (key) => newCodeToQuestion[key].question?.qid === focused?.qid
    )

    if (!keyToUpdate || keyToUpdate === newValue) {
      return
    }

    newCodeToQuestion[newValue] = {
      ...newCodeToQuestion[keyToUpdate],
      question: { ...newCodeToQuestion[keyToUpdate].question, title: newValue },
    }
    delete newCodeToQuestion[keyToUpdate]
    setCodeToQuestion(newCodeToQuestion)
  }

  const handleOnChange = ({ target: { value } }) => {
    const oldValue = inputValue
    setInputValue(value)
    const currentErrorMessage = validateCode(value)
    if (currentErrorMessage === '') {
      update(value)
      if (oldValue !== value) {
        updateCodeToQuestion(value)
      }
    } else {
      showErrorMessage(currentErrorMessage, 'top-center')
    }
  }

  return (
    <div>
      <Form.Group className="d-flex qe-input-group align-content-center align-items-center">
        <div className="ui-label w-50 flex-grow-1 align-items-end">
          {t('Question code')}
          {errorMessage && (
            <ExclamationMark className="m-1 question-code-icon-error" />
          )}
        </div>
        <TooltipContainer tip={toolTip} showTip={isDisabled && !!toolTip}>
          <FormControl
            key={`${focused?.qid}-question-code-attribute`}
            onChange={handleOnChange}
            value={inputValue}
            data-testid="question-code"
            className="d-flex justify-content-between align-items-center w-100"
            aria-label={t('Question code')}
            disabled={isDisabled && !isReadOnly}
            readOnly={isReadOnly}
          />
        </TooltipContainer>
      </Form.Group>
    </div>
  )
}

// Shows the lock tooltip itself, so Setting doesn't add a second one
QuestionCodeAttribute.handlesLockTooltip = true
