import classNames from 'classnames'
import { useEffect, useMemo, useRef, useState } from 'react'
import { Button } from 'react-bootstrap'

import { useAppState, useErrors, useFocused } from 'hooks'
import {
  getDisabledQuestionTypes,
  Entities,
  getAttributeValue,
  isTrue,
  ScrollToElement,
  STATES,
} from 'helpers'
import { getTooltipMessages } from 'helpers/options'
import { getImageObjectFromJsonData } from 'helpers/surveyImage'
import { ArrowDownIcon, ArrowUpIcon } from 'components/icons'
import { QuestionSkeleton, TooltipContainer } from 'components'
import { useIsInViewport } from 'hooks/useInViewport'

import { QuestionHeader } from './QuestionHeader'
import { QuestionBody } from './QuestionBody'
import { QuestionFooter } from './QuestionFooter'
import { getQuestionTypeInfo } from '../../QuestionTypes'
import { QuestionContainer } from './QuestionContainer'
import { AssessmentValueBadge } from '../../QuestionTypes/AssessmentValueBadge'
import { PlaceholderArea, PLACEHOLDER_AREAS } from 'providers/PlaceholderArea'

const isInTestMode = process.env.STORYBOOK_DEV === 'true'

export const Question = ({
  language,
  question: { attributes = {} },
  question,
  handleRemove,
  handleDuplicate,
  update,
  questionNumber,
  groupIndex,
  questionIndex,
  lastQuestionIndex,
  questionGroupIsOpen,
  handleSwapQuestionPosition,
  isTestMode = false,
  surveySettings,
}) => {
  const questionRef = useRef(null)
  const questionBodyRef = useRef(null)
  const [, isInView] = useIsInViewport(questionRef)
  const [virtualHeight, setVirtualHeight] = useState(0)

  const { focused = {}, setFocused } = useFocused()
  const [hasSurveyUpdatePermission] = useAppState(
    STATES.HAS_SURVEY_UPDATE_PERMISSION
  )
  const { getError } = useErrors()
  const [isTitleFocused, setIsTitleFocused] = useState(false)
  const questionImageObject = useMemo(
    () => getImageObjectFromJsonData(attributes?.image),
    [attributes?.image]
  )

  const isQuestionDisabled = useMemo(() => {
    const filteredThemeName = Object.values(getQuestionTypeInfo()).map(
      (q) => q.theme
    )

    return (
      (getDisabledQuestionTypes().includes(question.questionThemeName) ||
        !filteredThemeName.includes(question.questionThemeName)) &&
      !isInTestMode
    )
  }, [question.questionThemeName])

  const [, setHasErrors] = useState(false)

  const handleFocusQuestion = () => {
    const questionIsNotFocused = question.qid !== focused.qid
    if (questionIsNotFocused) {
      setFocused(question, groupIndex, questionIndex)
    }
  }

  useEffect(() => {
    if (isTitleFocused && focused.qid !== question.qid) {
      setFocused(question, groupIndex, questionIndex)
    }
  }, [isTitleFocused])

  const handleOnErrors = (errors) => setHasErrors(errors)

  useEffect(() => {
    const questionIsFocused =
      focused.type === question.type && question.title === focused.title

    if (!questionIsFocused) {
      return
    }

    if (questionGroupIsOpen) {
      ScrollToElement(questionRef.current)
    }
  }, [focused.qid, question.qid, question.sortOrder])

  const handleUpdate = (change) => {
    setFocused({ ...question, ...change }, groupIndex, questionIndex, false)
    update({ ...question, ...change })
  }

  /**
   * Saves question changes without focusing the question, e.g. when an image
   * upload finishes after another question was focused.
   *
   * @param {Object} change the changed question properties
   * @returns {void}
   */
  const handleUpdateWithoutFocus = (change) => {
    update({ ...question, ...change })
  }

  if (!question?.qid) {
    return <></>
  }

  const isFocused = useMemo(
    () => focused.qid === question.qid,
    [focused.qid, question.qid]
  )

  useEffect(() => {
    if (!isInView) {
      return
    }

    if (questionBodyRef.current) {
      setVirtualHeight(questionBodyRef.current.clientHeight)
    }
  }, [])

  return (
    <div
      data-error={getError(question.qid, Entities.question)}
      onClick={handleFocusQuestion}
      id={`${question.qid}-question`}
      data-testid={`question`}
      className={classNames(
        'question position-relative',
        getAttributeValue(attributes.cssclass),
        {
          'focus-element': isFocused,
          'hover-element': !isFocused,
          'opacity-25': isTrue(getAttributeValue(attributes.hide_question)),
          'p-0': questionImageObject.hasImageAsBackground,
        }
      )}
      ref={questionRef}
    >
      {isInView || isInTestMode ? (
        <QuestionContainer questionImageObject={questionImageObject}>
          <div
            className="question-content w-100"
            data-testid="question-container"
            ref={questionBodyRef}
          >
            {/* Only the texts are locked without the update permission:
                  The footer's actions check their own permissions */}
            <TooltipContainer
              as="div"
              tip={getTooltipMessages().NO_PERMISSION}
              showTip={!hasSurveyUpdatePermission}
              placement="left"
            >
              <div
                className={classNames({
                  'cursor-not-allowed': !hasSurveyUpdatePermission,
                })}
                data-testid="question-locked-content"
              >
                <PlaceholderArea
                  type={PLACEHOLDER_AREAS.QUESTION}
                  questionNumber={questionNumber}
                >
                  <div>
                    <QuestionHeader
                      handleUpdate={handleUpdate}
                      language={language}
                      question={question}
                      questionNumber={questionNumber}
                      onError={(errors) => handleOnErrors(errors)}
                      isFocused={focused.qid === question.qid}
                      setIsTitleFocused={setIsTitleFocused}
                    />
                  </div>
                  {focused.qid === question.qid &&
                    question.showAssessmentValue && (
                      <div className="assessment-value-label-row">
                        <AssessmentValueBadge />
                      </div>
                    )}
                  <div className="question-body-container">
                    <QuestionBody
                      language={language}
                      question={question}
                      handleUpdate={handleUpdate}
                      handleUpdateWithoutFocus={handleUpdateWithoutFocus}
                      questionNumber={questionNumber}
                      isFocused={focused.qid === question.qid}
                      isQuestionDisabled={isQuestionDisabled}
                      surveySettings={surveySettings}
                      isTitleFocused={isTitleFocused}
                    />
                  </div>
                </PlaceholderArea>
              </div>
            </TooltipContainer>
            <div>
              {/* Each action checks its own permission: E.g. deleting
                    needs the delete permission, not the update one */}
              <div>
                <QuestionFooter
                  question={question}
                  isFocused={focused.qid === question.qid}
                  handleUpdate={handleUpdate}
                  handleRemove={handleRemove}
                  handleDuplicate={handleDuplicate}
                />
              </div>
            </div>
          </div>
        </QuestionContainer>
      ) : (
        <QuestionSkeleton height={virtualHeight} />
      )}
      {!isTestMode && isFocused && hasSurveyUpdatePermission && (
        <div className="position-absolute question-scroll">
          <div>
            <Button
              variant="secondary"
              onClick={() => handleSwapQuestionPosition(-1)}
              size="sm"
              disabled={questionIndex === 0}
              className="question-scroll-button"
              data-testid="question-arrow-up-button"
              aria-label={t('Move up')}
            >
              <ArrowUpIcon className="text-white fill-current" />
            </Button>
          </div>
          <div className="mt-1">
            <Button
              onClick={() => handleSwapQuestionPosition(+1)}
              variant="secondary"
              size="sm"
              disabled={questionIndex === lastQuestionIndex}
              className="question-scroll-button"
              data-testid="question-arrow-down-button"
              aria-label={t('Move down')}
            >
              <ArrowDownIcon className="text-white fill-current" />
            </Button>
          </div>
        </div>
      )}
    </div>
  )
}
