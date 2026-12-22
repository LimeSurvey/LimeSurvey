import { DragDropContext, Droppable } from '@hello-pangea/dnd'
import classNames from 'classnames'
import { PlusLg } from 'react-bootstrap-icons'
import { Button } from 'react-bootstrap'
import { useState } from 'react'
import { cloneDeep } from 'lodash'

import {
  canUpdateChildren,
  Entities,
  getInfoFromObjectByIndex,
  getTooltipMessages,
  runWithSyncQueryNotifications,
  STATES,
  Toast,
} from 'helpers'
import { useAppState } from 'hooks'
import { TooltipContainer } from 'components'

import { RankingAdvancedQuestionSubquestionsPlaceholder } from './RankingAdvancedQuestionSubquestionsPlaceholder'
import { RankingAdvancedQuestionSubquestions } from './RankingAdvancedQuestionSubquestions'
import { findFieldname } from 'components/ConditionDesigner/handlers/previousQuestions/utils'

const SUBQUESTIONS_DROPPALE_ID = 'ranking-advanced-subquestions'
const PLACEHOLDERS_DROPPALE_ID = 'ranking-advanced-placeholders'

export const RankingAdvancedQuestion = ({
  question: { subquestions: rankingSubquestions = [], qid } = {},
  isFocused,
  handleChildLUpdate,
  handleChildAdd,
  handleChildDelete,
  handleOnChildDragEnd,
  values = [],
  participantMode,
  language,
  onValueChange = () => {},
  isTitleFocused,
  handleChildCodeUpdate,
  handleChildRelevanceUpdate,
}) => {
  const [isSurveyActive] = useAppState(STATES.IS_SURVEY_ACTIVE)
  const isChildUpdateAllowed = canUpdateChildren(
    Entities.subquestion,
    isSurveyActive
  )

  const [subquestionsHeight, setSubquestionsHeight] = useState([])
  const [subquestionsValue, setSubquestionsValue] = useState(cloneDeep(values))
  const fieldname = findFieldname({ qid })

  const handleOnDragEnd = (dropResult) => {
    if (participantMode) {
      handleResponseAnswer(dropResult)
      return
    }

    runWithSyncQueryNotifications(() =>
      handleOnChildDragEnd(
        dropResult,
        rankingSubquestions,
        Entities.subquestion
      )
    )
  }

  const handleResponseAnswer = (dropResult) => {
    const sourceIndex = +dropResult.source.index
    const destinationIndex = +dropResult.destination.droppableId
    const newSubquestionValue = { ...rankingSubquestions[sourceIndex] }

    let subquestionAlreadyExists = false
    subquestionsValue.forEach((subquestion) => {
      if (subquestion.qid === newSubquestionValue.qid) {
        subquestionAlreadyExists = true
      }
    })

    if (subquestionAlreadyExists) {
      Toast({
        message: t('Subquestion already exists'),
        position: 'bottom-center',
        duration: 3000,
      })

      return
    }

    subquestionsValue[destinationIndex] = {
      ...subquestionsValue[destinationIndex],
      qid: newSubquestionValue.qid,
      value: newSubquestionValue.title,
      answerTitle: newSubquestionValue.title,
      subquestionTitle: newSubquestionValue.l10ns[language].question,
    }

    setSubquestionsValue([...subquestionsValue])
    const newRankings = subquestionsValue.map(
      (subquestion) => subquestion.value
    )
    const newRankingsJson = JSON.stringify(newRankings)
    onValueChange(newRankingsJson, fieldname)
  }

  const clearSubquestion = (index) => {
    const subquestionInfo = getInfoFromObjectByIndex(subquestionsValue[index])
    subquestionsValue[index][subquestionInfo.key] = ''

    subquestionsValue[index] = {
      ...subquestionsValue[index],
      qid: '',
      value: '',
      answerTitle: '',
      subquestionTitle: '',
    }

    setSubquestionsValue([...subquestionsValue])
    const newRankings = subquestionsValue.map(
      (subquestion) => subquestion.value
    )
    const newRankingsJson = JSON.stringify(newRankings)
    onValueChange(newRankingsJson, fieldname)
  }

  const handleSubquestionUpdate = (value, index) => {
    handleChildLUpdate(value, index, rankingSubquestions, Entities.subquestion)
  }

  const handleRemoveSubquestion = (subquestion) => {
    handleChildDelete(
      subquestion.qid,
      rankingSubquestions,
      Entities.subquestion
    )
  }

  return (
    <DragDropContext onDragEnd={handleOnDragEnd}>
      <div
        data-testid="ranking-advanced-question"
        className={classNames(
          'ranking-advanced-question gap-3 d-flex flex-wrap w-100',
          { 'is-editing': isFocused }
        )}
      >
        <Droppable
          key={SUBQUESTIONS_DROPPALE_ID}
          droppableId={SUBQUESTIONS_DROPPALE_ID}
        >
          {(provided) => (
            <div
              className="ranking-advanced-column"
              ref={provided.innerRef}
              {...provided.droppableProps}
            >
              <RankingAdvancedQuestionSubquestions
                isFocused={isFocused}
                handleSubquestionUpdate={handleSubquestionUpdate}
                handleRemoveSubquestion={handleRemoveSubquestion}
                subquestions={rankingSubquestions}
                qid={qid}
                setSubQuestionsHeight={setSubquestionsHeight}
                language={language}
                handleCodeUpdate={handleChildCodeUpdate}
                handleRelevanceUpdate={handleChildRelevanceUpdate}
                isTitleFocused={isTitleFocused}
                participantMode={participantMode}
              />
              {provided.placeholder}
            </div>
          )}
        </Droppable>
        <Droppable droppableId={PLACEHOLDERS_DROPPALE_ID}>
          {(provided) => (
            <div
              className="ranking-advanced-placeholder-column"
              ref={provided.innerRef}
              {...provided.droppableProps}
            >
              {!isFocused && (
                <RankingAdvancedQuestionSubquestionsPlaceholder
                  isFocused={isFocused}
                  subquestions={rankingSubquestions}
                  subquestionsHeight={subquestionsHeight}
                  subquestionsValue={subquestionsValue}
                  clearSubquestion={clearSubquestion}
                />
              )}
              {provided.placeholder}
            </div>
          )}
        </Droppable>
      </div>
      <div className="add-child-button-container">
        <TooltipContainer
          tip={getTooltipMessages().ACTIVE_DISABLED}
          showTip={!isChildUpdateAllowed}
        >
          <Button
            onClick={() =>
              handleChildAdd(rankingSubquestions, Entities.subquestion)
            }
            variant={'outline'}
            className={classNames(
              'text-primary add-choice-button gap-2 p-0 mt-4 border-none',
              {
                'd-none disabled': !isFocused,
              }
            )}
            data-testid="single-choice-add-subquestion-button"
            disabled={!isChildUpdateAllowed}
          >
            <PlusLg /> {t('Add subquestion')}
          </Button>
        </TooltipContainer>
      </div>
    </DragDropContext>
  )
}
