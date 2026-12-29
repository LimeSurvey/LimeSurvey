import React from 'react'
import classNames from 'classnames'
import { CodeInput } from '../../codeComponents'
import { SubquestionRelevanceInput } from '../../SubquestionRelevance'
import { AssessmentValueInput } from '../../AssessmentValueInput'
import { DragIcon, CloseCircleFillIcon } from 'components/icons'
import { useAppState, useToggleQuestionCodes } from 'hooks'
import {
  TooltipContainer,
  ContentEditor,
  getQuestionTypeInfo,
} from 'components'
import { canUpdateChildren, Entities, hasTempId, STATES } from 'helpers'
import { getTooltipMessages } from 'helpers/options'
import { ArraySubQuestionRadioAnswers } from './ArraySubQuestionRadioAnswers'
import { ArraySubQuestionTextAnswers } from './ArraySubQuestionTextAnswers'
import { ArraySubQuestionNumberAnswers } from './ArraySubQuestionNumberAnswers'
import { ARRAY_ROW_GAP, ARRAY_ROW_LABEL_INSET } from '../arrayLayout'

export const ArrayRow = ({
  questionThemeName,
  isFocused,
  highestWidth,
  subQuestionsHeight,
  arrayAnswersWidth,
  dragIconSize,
  provided = {},
  index,
  handleUpdateL10ns,
  handleCodeUpdate,
  removeItem,
  showContentEditor,
  showQuestionCode,
  titleValue = '',
  numberOfHorizontalEntities,
  qid,
  placeholder,
  itemsKey,
  isNoAnswer = false,
  code,
  scaleId,
  showAssessmentValue = false,
  assessmentValue,
  handleAssessmentValueUpdate = () => {},
  showRelevance = false,
  relevance,
  handleRelevanceUpdate = () => {},
  isTitleFocused,
  id = '',
}) => {
  const [isSurveyActive] = useAppState(STATES.IS_SURVEY_ACTIVE)
  const isAnswer = itemsKey === 'answers'
  const isChildUpdateAllowed = canUpdateChildren(
    isAnswer ? Entities.answer : Entities.subquestion,
    isSurveyActive
  )
  const { areCodesVisible } = useToggleQuestionCodes()
  const isArrayByColumn =
    questionThemeName === getQuestionTypeInfo().ARRAY_COLUMN.theme
  const showCode =
    isFocused && showQuestionCode && areCodesVisible && scaleId < 1

  return (
    <div>
      <div
        className={classNames(
          'position-relative d-flex align-items-center array-question-item text-secondary remove-option-button-parent',
          {
            'bg-grey': !(index % 2) && !isArrayByColumn,
          }
        )}
      >
        {isChildUpdateAllowed && (
          <div
            className="cursor-pointer remove-option-button action-item-button remove row"
            onClick={removeItem}
            data-testid="remove-vertical-option-button"
          >
            <CloseCircleFillIcon
              className={classNames('text-danger fill-current', {
                'd-none disabled':
                  !isFocused || !showContentEditor || isNoAnswer,
              })}
            />
          </div>
        )}
        <div className="array-question-code">
          {showCode && (
            <CodeInput
              isAnswerCode={isAnswer}
              isEditable={isChildUpdateAllowed}
              code={code}
              onChange={(e) => handleCodeUpdate(e.target.value, index)}
            />
          )}
        </div>

        <TooltipContainer
          showTip={!isChildUpdateAllowed}
          tip={getTooltipMessages().ACTIVE_DISABLED}
        >
          <div
            className={classNames('action-item-button drag row', {
              'cursor-not-allowed': !isChildUpdateAllowed,
            })}
          >
            <div
              {...provided.dragHandleProps}
              className={classNames({
                'd-none': !isFocused || !showContentEditor || isNoAnswer,
                'disabled': !isChildUpdateAllowed,
              })}
            >
              <DragIcon className="text-secondary fill-current" />
            </div>
          </div>
        </TooltipContainer>
        <div
          style={{
            minWidth: showContentEditor
              ? highestWidth +
                ARRAY_ROW_LABEL_INSET +
                (isNoAnswer && isFocused && areCodesVisible ? 90 : 0)
              : '100px',
            maxWidth: !showContentEditor && '100px',
            display: showContentEditor ? 'flex' : 'none',
            // The code tag (when shown) already reserves the drag handle.
            paddingLeft: showCode ? ARRAY_ROW_GAP : ARRAY_ROW_LABEL_INSET,
          }}
          className="flex-row justify-content-start"
        >
          <ContentEditor
            placeholder={placeholder ?? t('Subquestion')}
            value={titleValue}
            update={(value) => handleUpdateL10ns(value, index)}
            className="array-subquestion-content-editor choice"
            style={{
              width: 'fit-content',
            }}
            disabled={isNoAnswer}
            showToolbar={true}
            // Focus the child if it's a new child and also if the question is not a new question.
            focus={hasTempId(id) && !hasTempId(qid) && !isTitleFocused}
          />
        </div>
        <div className="d-flex">
          {Array(numberOfHorizontalEntities)
            .fill(1)
            .map((_, _index) => (
              <React.Fragment key={`array-verticalTitle${_index}${qid}`}>
                {questionThemeName === getQuestionTypeInfo().ARRAY.theme && (
                  <ArraySubQuestionRadioAnswers
                    subQuestionindex={index}
                    arrayAnswersWidth={arrayAnswersWidth}
                    dragIconSize={dragIconSize}
                    subQuestionsHeight={subQuestionsHeight}
                    index={_index}
                    qid={qid}
                    isFocused={isFocused}
                  />
                )}
                {questionThemeName ===
                  getQuestionTypeInfo().ARRAY_TEXT.theme && (
                  <ArraySubQuestionTextAnswers
                    arrayAnswersWidth={arrayAnswersWidth}
                    dragIconSize={dragIconSize}
                    subQuestionindex={_index}
                    subQuestionsHeight={subQuestionsHeight}
                    index={_index}
                    isFocused={isFocused}
                  />
                )}
                {questionThemeName ===
                  getQuestionTypeInfo().ARRAY_NUMBERS.theme && (
                  <ArraySubQuestionNumberAnswers
                    arrayAnswersWidth={arrayAnswersWidth}
                    dragIconSize={dragIconSize}
                    subQuestionindex={_index}
                    subQuestionsHeight={subQuestionsHeight}
                    index={_index}
                    isFocused={isFocused}
                  />
                )}
                {questionThemeName ===
                  getQuestionTypeInfo().ARRAY_COLUMN.theme && (
                  <ArraySubQuestionRadioAnswers
                    qid={qid}
                    arrayAnswersWidth={arrayAnswersWidth}
                    dragIconSize={dragIconSize}
                    subQuestionindex={_index}
                    subQuestionsHeight={subQuestionsHeight}
                    index={_index}
                    subQuestionIndex={index}
                    showBackgroundUnderSubQuestion={
                      !(_index % 2) && isArrayByColumn
                    }
                    isFocused={isFocused}
                  />
                )}
                {questionThemeName ===
                  getQuestionTypeInfo().ARRAY_DUAL_SCALE.theme && (
                  <ArraySubQuestionRadioAnswers
                    qid={qid}
                    arrayAnswersWidth={arrayAnswersWidth}
                    dragIconSize={dragIconSize}
                    subQuestionindex={_index}
                    subQuestionsHeight={subQuestionsHeight}
                    index={_index}
                    isFocused={isFocused}
                  />
                )}
              </React.Fragment>
            ))}
        </div>
        {showRelevance && !isNoAnswer && (
          <SubquestionRelevanceInput
            className="array-row-relevance"
            questionId={qid}
            code={code}
            label={titleValue}
            relevance={relevance}
            onUpdate={handleRelevanceUpdate}
          />
        )}
        {showAssessmentValue && !isNoAnswer && (
          <div className="array-row-assessment-value">
            <AssessmentValueInput
              assessmentValue={assessmentValue}
              answerCode={code}
              onChange={(e) => handleAssessmentValueUpdate(e.target.value)}
            />
          </div>
        )}
      </div>
    </div>
  )
}
