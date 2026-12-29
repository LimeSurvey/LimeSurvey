import { useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react'
import { Draggable } from '@hello-pangea/dnd'
import classNames from 'classnames'
import { max } from 'lodash'

import {
  canUpdateChildren,
  Entities,
  getAttributeValue,
  L10ns,
  getNoAnswerLabel,
  SCALE_1,
  SCALE_2,
  STATES,
  hasTempId,
} from 'helpers'
import {
  useAppState,
  useToggleQuestionCodes,
  useToggleSubquestionRelevance,
} from 'hooks'
import { ContentEditor, DragAndDrop } from 'components'
import { getDisplayAttributes } from 'components/QuestionSettings/attributes'
import { getQuestionTypeInfo } from 'components/QuestionTypes/getQuestionTypeInfo'
import { ARRAY_ROW_LABEL_INSET } from '../arrayLayout'
import { SubquestionRelevanceHeader } from '../../SubquestionRelevance'

import { ArrayColumnTitle } from './ArrayColumnTitle'

/** Header row of an array question showing the draggable answer (column) titles. */
export const ArrayColumnsTitles = ({
  question: {
    answers = [],
    subquestions = [],
    attributes = {},
    qid,
    questionThemeName,
  } = {},
  onDragEndCallback,
  highestSubquestionWidth,
  isFocused,
  arrayAnswersWidth,
  setArrayAnswersWidth,
  dragIconSize,
  scaleId,
  highestHeight,
  setHighestHeight = () => {},
  setNumberOfHorizontalEntities,
  setHorizontalInfo = () => {},
  handleUpdateL10ns = () => {},
  removeItem = () => {},
  handleHeaderUpdate = () => {},
  isArrayDualScale = false,
  handleHeaderHeightChange = () => {},
  headersHeight,
  showNoAnswer = false,
  handleChildCodeUpdate = () => {},
  handleChildAssessmentValueUpdate = () => {},
  handleChildRelevanceUpdate = () => {},
  showAssessmentValue = false,
  isTitleFocused,
}) => {
  const { isRelevanceVisible } = useToggleSubquestionRelevance()
  const [isReorderingAnswers, setIsReorderingAnswers] = useState(false)
  const [headerValue, setHeaderValue] = useState('')
  const answersContainerRef = useRef(null)
  const relevanceHeaderRef = useRef(null)
  const [relevanceHeaderOffset, setRelevanceHeaderOffset] = useState(0)

  const [activeLanguage] = useAppState(STATES.ACTIVE_LANGUAGE)
  const [isSurveyActive] = useAppState(STATES.IS_SURVEY_ACTIVE)
  const { areCodesVisible } = useToggleQuestionCodes()

  const isArrayByColumn =
    questionThemeName === getQuestionTypeInfo().ARRAY_COLUMN.theme
  const isArrayByText =
    questionThemeName === getQuestionTypeInfo().ARRAY_TEXT.theme
  const isArrayByNumbers =
    questionThemeName === getQuestionTypeInfo().ARRAY_NUMBERS.theme
  const isArrayPointChoice =
    questionThemeName === getQuestionTypeInfo().ARRAY.theme
  const showRelevanceHeader =
    isRelevanceVisible &&
    isFocused &&
    scaleId === (isArrayDualScale ? SCALE_2 : SCALE_1)

  const handleHeaderChange = (value) => {
    setHeaderValue(value)
    handleHeaderUpdate(value, scaleId)
  }

  useEffect(() => {
    const attributeName =
      scaleId === SCALE_1
        ? getDisplayAttributes().SCALE_HEADER_A.attributeName
        : getDisplayAttributes().SCALE_HEADER_B.attributeName
    setHeaderValue(getAttributeValue(attributes[attributeName], activeLanguage))
  }, [activeLanguage])

  const entitiesInfo = useMemo(() => {
    let info = {}

    if (isArrayByText || isArrayByNumbers || isArrayByColumn) {
      const items = Array.isArray(subquestions)
        ? subquestions.filter(
            (subquestion) => subquestion.scaleId === SCALE_2 || isArrayByColumn
          )
        : []

      info = {
        items,
        itemsKey: 'subquestions',
        idKey: 'qid',
        sortKey: 'sortOrder',
        titleKey: 'question',
        codeKey: 'title',
        rowName: 'subquestion',
        placeholder: t('Subquestion'),
        scaleId: isArrayByColumn ? undefined : SCALE_2,
        entity: Entities.subquestion,
      }
    } else {
      const items =
        questionThemeName === getQuestionTypeInfo().ARRAY_DUAL_SCALE.theme
          ? answers.filter((answer) => answer.scaleId === scaleId)
          : answers

      info = {
        items,
        itemsKey: 'answers',
        idKey: 'aid',
        sortKey: 'sortOrder',
        titleKey: 'answer',
        codeKey: 'code',
        rowName: 'answer option',
        placeholder: t('Answer option'),
        scaleId: scaleId ? scaleId : SCALE_1,
        entity: Entities.answer,
      }
    }

    setTimeout(() => {
      setNumberOfHorizontalEntities(info.items?.length || 0)
      setHorizontalInfo(info)
    }, 0)

    return info
  }, [
    answers,
    subquestions,
    isArrayByText,
    isArrayByNumbers,
    isArrayByColumn,
    questionThemeName,
  ])

  const handleSizeUpdate = () => {
    let highestHeight = 0
    if (!answersContainerRef.current) {
      return
    }

    answersContainerRef.current
      .querySelectorAll('.array-answer-content-editor')
      .forEach((item, index) => {
        const height = item.offsetHeight
        arrayAnswersWidth[index] = item.clientWidth
        if (height > highestHeight) {
          highestHeight = height
        }
      })

    if (isArrayDualScale) {
      const header = answersContainerRef.current.querySelector(
        '.array-dual-scale-header-input'
      )

      handleHeaderHeightChange(header?.clientHeight, scaleId)
    }

    setArrayAnswersWidth([...arrayAnswersWidth])
    setHighestHeight(highestHeight, scaleId)
  }

  useLayoutEffect(() => {
    const header = relevanceHeaderRef.current
    const field = header?.parentElement?.querySelector(
      '.subquestion-relevance-container'
    )
    if (!field || isReorderingAnswers) {
      return
    }

    const offset = Math.round(
      field.getBoundingClientRect().left - header.getBoundingClientRect().left
    )
    if (offset !== relevanceHeaderOffset) {
      setRelevanceHeaderOffset(offset)
    }
  })

  const handleOnDragEnd = (dragResult) => {
    setIsReorderingAnswers(false)

    onDragEndCallback(dragResult, entitiesInfo)

    setTimeout(() => {
      handleSizeUpdate()
    }, 1)
  }

  useEffect(() => {
    const heightObserver = new ResizeObserver(() => {
      handleSizeUpdate()
    })

    if (answersContainerRef.current) {
      answersContainerRef.current
        .querySelectorAll(
          '.array-answer-content-editor, .array-dual-scale-header-input'
        )
        .forEach((item) => {
          heightObserver.observe(item)
        })

      heightObserver.observe(answersContainerRef.current)
    }

    return () => {
      heightObserver.disconnect()
    }
  }, [])

  const getAnswerStyle = (draggableStyle) => ({
    userSelect: 'none',
    ...draggableStyle,
  })

  return (
    <div ref={answersContainerRef}>
      <DragAndDrop
        onDragEnd={handleOnDragEnd}
        onDragStart={() => {
          setIsReorderingAnswers(true)
        }}
        droppableId={'droppable-subquestions-answers'}
        surveyActiveDisable={!canUpdateChildren(entitiesInfo.entity, true)}
        className={classNames('d-flex')}
        direction="horizontal"
      >
        <div
          style={{
            minWidth:
              scaleId === SCALE_1
                ? highestSubquestionWidth +
                  ARRAY_ROW_LABEL_INSET +
                  (isFocused && areCodesVisible ? 90 : 0)
                : 0,
          }}
        ></div>
        <div style={{ marginTop: '20px' }}>
          {showRelevanceHeader && isArrayByColumn && (
            <div
              ref={relevanceHeaderRef}
              style={{ paddingLeft: relevanceHeaderOffset }}
            >
              <SubquestionRelevanceHeader className="justify-content-start array-column-relevance-header" />
            </div>
          )}
          {isArrayDualScale && (
            <div
              style={{ minHeight: max(headersHeight) }}
              className="d-flex justify-content-center"
            >
              <ContentEditor
                id={`subquestion-header-${qid}${scaleId}`}
                placeholder={
                  scaleId === SCALE_1 ? t('Header A') : t('Header B')
                }
                value={headerValue}
                update={(value) => handleHeaderChange(value, scaleId)}
                style={{ width: 'max-content' }}
                className={'array-dual-scale-header-input'}
              />
            </div>
          )}
          <div className="d-flex position-relative">
            {entitiesInfo?.items?.map((entity, index) => {
              return (
                <Draggable
                  key={`${entity.appKey || entity[entitiesInfo.idKey]}-subQuestionAnswerTitle`}
                  draggableId={`${entity.appKey || entity[entitiesInfo.idKey]}-subQuestionAnswerTitle`}
                  index={index}
                  isDragDisabled={
                    !canUpdateChildren(entitiesInfo.entity, isSurveyActive)
                  }
                >
                  {(provided, snapshot) => (
                    <div
                      ref={provided.innerRef}
                      {...provided.draggableProps}
                      style={getAnswerStyle(provided.draggableProps.style)}
                      className={classNames('text-center text-secondary', {
                        'focus-element':
                          snapshot.isDragging || isReorderingAnswers,
                        'bg-grey': !(index % 2) && isArrayByColumn,
                      })}
                    >
                      <ArrayColumnTitle
                        id={`${entitiesInfo.rowName}-${entity[entitiesInfo.idKey]}${index}`}
                        qid={qid}
                        dragIconSize={dragIconSize}
                        removeItem={() => removeItem(entitiesInfo, entity)}
                        highestHeight={highestHeight}
                        index={index}
                        isFocused={isFocused}
                        provided={provided}
                        title={L10ns({
                          prop: entitiesInfo.titleKey,
                          language: activeLanguage,
                          l10ns: entity.l10ns,
                        })}
                        code={entity[entitiesInfo.codeKey]}
                        handleUpdateL10ns={(value, index) =>
                          handleUpdateL10ns(value, entitiesInfo, index)
                        }
                        focusContentEditor={
                          hasTempId(entity[entitiesInfo.idKey]) &&
                          !hasTempId(qid) &&
                          !isTitleFocused
                        }
                        placeholder={entitiesInfo.placeholder}
                        itemsKey={entitiesInfo.itemsKey}
                        entity={entity}
                        showAssessmentValue={
                          showAssessmentValue &&
                          entitiesInfo.entity === Entities.answer
                        }
                        showRelevance={
                          isRelevanceVisible && isFocused && isArrayByColumn
                        }
                        relevance={entity.relevance}
                        handleRelevanceUpdate={(value) =>
                          handleChildRelevanceUpdate({
                            newRelevance: value,
                            childIndex: 0,
                            childArray: [entity],
                          })
                        }
                        assessmentValue={entity.assessmentValue}
                        assessmentScaleNumber={
                          isArrayDualScale ? scaleId + 1 : undefined
                        }
                        handleAssessmentValueUpdate={(value) => {
                          const childIndex = answers.findIndex(
                            (answer) =>
                              answer[entitiesInfo.idKey] ===
                              entity[entitiesInfo.idKey]
                          )
                          handleChildAssessmentValueUpdate({
                            newAssessmentValue: value,
                            childIndex,
                            childArray: answers,
                          })
                        }}
                        handleChildCodeUpdate={(value, index) => {
                          const childIndex = { answers, subquestions }[
                            entitiesInfo.itemsKey
                          ].findIndex(
                            (questionItem) =>
                              entitiesInfo.items[index][entitiesInfo.idKey] ===
                              questionItem[entitiesInfo.idKey]
                          )
                          // Pass the whole list: The index is taken from it, and a dual scale save has to keep the other scale
                          handleChildCodeUpdate({
                            newCode: value,
                            childIndex: childIndex,
                            childArray: { answers, subquestions }[
                              entitiesInfo.itemsKey
                            ],
                            entityType: entitiesInfo.entity,
                            entityTitleKey: entitiesInfo.titleKey,
                          })
                        }}
                      />
                    </div>
                  )}
                </Draggable>
              )
            })}
            {showNoAnswer && (isArrayDualScale || isArrayPointChoice) && (
              <div className={classNames('question-body-content')}>
                <ArrayColumnTitle
                  dragIconSize={dragIconSize}
                  removeItem={() => {}}
                  highestHeight={highestHeight}
                  index={answers.length}
                  isFocused={isFocused}
                  title={getNoAnswerLabel(true)}
                  handleUpdateL10ns={() => {}}
                  itemsKey={entitiesInfo.itemsKey}
                  isNoAnswer={true}
                  handleChildCodeUpdate={(value, index) =>
                    handleChildCodeUpdate({
                      newCode: value,
                      childIndex: index,
                      childArray: entitiesInfo.items,
                      entityType: entitiesInfo.entity,
                      entityTitleKey: entitiesInfo.titleKey,
                    })
                  }
                />
              </div>
            )}
            {showRelevanceHeader && !isArrayByColumn && (
              <SubquestionRelevanceHeader className="array-relevance-header align-self-end" />
            )}
          </div>
        </div>
      </DragAndDrop>
    </div>
  )
}
