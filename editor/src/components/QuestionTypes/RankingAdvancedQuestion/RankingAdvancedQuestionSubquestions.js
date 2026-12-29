import { useEffect, useRef } from 'react'
import { Draggable } from '@hello-pangea/dnd'
import classNames from 'classnames'
import { CodeInput } from '../codeComponents'
import { ChildDragIcon } from '../ChildDragIcon'
import {
  SubquestionRelevanceHeader,
  SubquestionRelevanceInput,
} from '../SubquestionRelevance'
import {
  useToggleQuestionCodes,
  useToggleSubquestionRelevance,
  useAppState,
} from 'hooks'
import { canUpdateChildren, Entities, hasTempId, STATES } from 'helpers'
import { ContentEditor } from 'components/UIComponents'
import { CloseCircleFillIcon } from 'components/icons'
import { L10ns } from 'helpers'

export const RankingAdvancedQuestionSubquestions = ({
  handleSubquestionUpdate = () => {},
  handleRemoveSubquestion = () => {},
  isFocused,
  setSubQuestionsHeight,
  subquestions = [],
  qid,
  language,
  handleCodeUpdate,
  handleRelevanceUpdate = () => {},
  isTitleFocused,
  participantMode,
}) => {
  const subquestionsRef = useRef(null)
  const { areCodesVisible } = useToggleQuestionCodes()
  const { isRelevanceVisible } = useToggleSubquestionRelevance()
  const [isSurveyActive] = useAppState(STATES.IS_SURVEY_ACTIVE)
  const isChildUpdateAllowed = canUpdateChildren(
    Entities.subquestion,
    isSurveyActive
  )
  const isDragLocked = !participantMode && !isChildUpdateAllowed

  useEffect(() => {
    if (!setSubQuestionsHeight) {
      return
    }

    const subquestionsHeight = []
    const observer = new ResizeObserver(() => {
      if (!subquestionsRef.current) {
        return
      }

      subquestionsRef.current
        .querySelectorAll('.ranking-advanced-subquestion-content-editor')
        .forEach((item, index) => {
          subquestionsHeight[index] = item.offsetHeight
        })

      setSubQuestionsHeight([...subquestionsHeight])
    })

    if (subquestionsRef.current) {
      subquestionsRef.current
        .querySelectorAll('.ranking-advanced-subquestion-content-editor')
        .forEach((item) => {
          observer.observe(item)
        })
      observer.observe(subquestionsRef.current)
    }

    return () => {
      observer.disconnect()
    }
  }, [])

  return (
    <div>
      {isFocused && isRelevanceVisible && subquestions.length > 0 && (
        <SubquestionRelevanceHeader />
      )}
      {subquestions.map((subquestion, index) => {
        return (
          // Keyed by the subquestion, not its position: A reorder moves the
          // existing rows instead of rebuilding them.
          <Draggable
            key={`advanced-subquestion${subquestion.appKey || subquestion.qid}`}
            draggableId={`advanced-subquestion${subquestion.appKey || subquestion.qid}`}
            index={index}
            isDragDisabled={isDragLocked}
          >
            {(provided, snapshot) => {
              return (
                <div {...provided.draggableProps} ref={provided.innerRef}>
                  <div
                    className={classNames(
                      'position-relative ranking-advanced-subquestion w-100 ps-0 p-1 d-flex align-items-center question-body-content remove-option-button-parent'
                    )}
                  >
                    <div
                      className={classNames(
                        'cursor-pointer remove-option-button me-3',
                        {
                          'd-none disabled':
                            !isFocused || !isChildUpdateAllowed,
                        }
                      )}
                      onClick={() => handleRemoveSubquestion(subquestion)}
                    >
                      <CloseCircleFillIcon
                        className={classNames(
                          'text-danger fill-current d-block'
                        )}
                        style={{ height: 14 }}
                      />
                    </div>
                    <div className="d-flex align-items-center w-100 ranking-advanced-subquestion-main gap-4">
                      {isFocused && areCodesVisible && (
                        <CodeInput
                          isEditable={isChildUpdateAllowed}
                          code={subquestion.title}
                          onChange={(e) =>
                            handleCodeUpdate({
                              newCode: e.target.value,
                              childIndex: index,
                              childArray: subquestions,
                              entityType: Entities.subquestion,
                              entityTitleKey: 'question',
                            })
                          }
                        />
                      )}
                      <div className="ranking-advanced-subquestion-editor position-relative d-flex align-items-center">
                        <ContentEditor
                          id={`subquestion-${subquestion.parentQid}${index}`}
                          key={`Ranking-Advanced-Subquestion-${qid}`}
                          value={L10ns({
                            l10ns: subquestion.l10ns,
                            language,
                            prop: 'question',
                          })}
                          update={(value) =>
                            handleSubquestionUpdate(value, index)
                          }
                          placeholder={t('Subquestion option')}
                          className={classNames(
                            'choice ranking-advanced-subquestion-content-editor',
                            {
                              'focus-element': snapshot.isDragging,
                            }
                          )}
                          // Focus the child if it's a new child and also if the question is not a new question.
                          focus={
                            hasTempId(subquestion.qid) &&
                            !hasTempId(qid) &&
                            !isTitleFocused
                          }
                          testId="ranking-advanced-subquestion-content-editor"
                          showToolbar={true}
                        />
                        <div
                          {...provided.dragHandleProps}
                          className={classNames({
                            'cursor-not-allowed': isDragLocked,
                          })}
                          style={{
                            position: 'absolute',
                            right: '0',
                            transform: 'translate(-50%, -50%)',
                            height: '14px',
                            width: '14px',
                          }}
                          onClick={(e) => e.stopPropagation()}
                        >
                          <ChildDragIcon isLocked={isDragLocked} />
                        </div>
                      </div>
                      {isFocused && isRelevanceVisible && (
                        <SubquestionRelevanceInput
                          className="ms-auto"
                          questionId={qid}
                          code={subquestion.title}
                          label={L10ns({
                            l10ns: subquestion.l10ns,
                            language,
                            prop: 'question',
                          })}
                          relevance={subquestion.relevance}
                          onUpdate={(value) =>
                            handleRelevanceUpdate({
                              newRelevance: value,
                              childIndex: index,
                              childArray: subquestions,
                            })
                          }
                        />
                      )}
                    </div>
                  </div>
                </div>
              )
            }}
          </Draggable>
        )
      })}
    </div>
  )
}
