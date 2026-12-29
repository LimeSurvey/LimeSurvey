import React, { useState, useMemo, useEffect } from 'react'
import classNames from 'classnames'
import { Button } from 'react-bootstrap'

import {
  STATES,
  getQuestionAttributesTitles,
  createBufferOperation,
  getDisabledQuestionTypes,
  errorToast,
  getQuestionById,
  isTempId,
} from 'helpers'
import {
  useAppState,
  useBuffer,
  useCloseConditionPopups,
  useFocused,
  useQuestionAttributes,
  useQuestionTypes,
  useSurvey,
} from 'hooks'
import { SideBarHeader } from 'components/SideBar'
import { CloseIcon } from 'components/icons'
import { ToggleButtons } from 'components/UIComponents'
import { ConfirmModal } from 'components/Modals'
import { TooltipContainer } from 'components/TooltipContainer/TooltipContainer'
import { hasOtherQuestionTheme } from 'components/QuestionTypeSelector'

import { Setting } from './Setting'
import { getQuestionSettings } from './getQuestionSettings'
import { buildSettingsFromAttributes } from './dynamic'
import { typeChangeKeepsAnswerOptions } from './typeChangeKeepsAnswerOptions'
import { getSubquestionsOfType } from './getSubquestionsOfType'
import { getQuestionTypeInfo } from '../QuestionTypes'
import { ConditionDesigner } from 'components/ConditionDesigner/ConditionDesigner'

import { ExpressionScript } from '../ConditionDesigner/ExpressionScript'

import { ConditionDesignerSection } from '../ConditionDesigner/ConditionDesignerSection'

// The confirmation text for a type change that deletes answer options or subquestions
const getTypeChangeWarning = ({
  deletesAnswerOptions,
  deletesSubquestions,
  deletesAllSubquestions,
}) => {
  if (deletesAllSubquestions && deletesAnswerOptions) {
    return t(
      'Changing the question type will delete its subquestions, answer options and any conditions on them.'
    )
  }
  if (deletesAllSubquestions) {
    return t(
      'Changing the question type will delete its subquestions and any conditions on them.'
    )
  }
  if (deletesSubquestions) {
    return t(
      'Changing the question type will delete its columns and any conditions on them.'
    )
  }
  return t(
    'Changing the question type will delete its answer options and any conditions on them.'
  )
}

export const QuestionSettings = ({ surveyId }) => {
  const [questionSettingsOptions, setQuestionSettingsOptions] = useAppState(
    STATES.QUESTION_SETTINGS_OPTIONS,
    { isAdvanced: false }
  )
  const { survey, update, language } = useSurvey(surveyId)
  const { addToBuffer, removeAnswersFromBuffer } = useBuffer()
  const [conditionDesignerPanels, setConditionDesignerPanels] = useState({
    isConditionPanelOpen: false,
    isExpressionScriptPanelOpen: false,
  })
  const [scenarioToPatch, setScenarioToPatch] = useState(null)
  const [activeLanguage] = useAppState(STATES.ACTIVE_LANGUAGE)
  const [, setSurveyRefreshRequired] = useAppState(
    STATES.SURVEY_REFRESH_REQUIRED
  )

  // holds the scenario ID currently has a new conditions (waiting for temp condition IDs to be replaced)
  const [pendingScenarioName, setPendingScenarioName] = useState(null)
  const [expandedAdvancedSections, setExpandedAdvancedSections] = useState({})
  // Type change waiting for confirmation: { qid, value }
  const [pendingTypeChange, setPendingTypeChange] = useState(null)

  const { focused = {}, unFocus, setFocused } = useFocused()
  const { categories, questionTypes } = useQuestionTypes()
  // Once for all setting sections, only the theme setting needs it: In an active survey the question type is
  // kept, so its theme can only be changed if the selector offers another theme of that type
  const canSwitchQuestionTheme = useMemo(
    () =>
      hasOtherQuestionTheme(
        focused.type,
        focused.questionThemeName,
        categories,
        questionTypes
      ),
    [focused.type, focused.questionThemeName, categories, questionTypes]
  )

  // The survey is the source of truth; `focused` is only a snapshot. Its qid
  // can be missing from the survey, and its stored indices are only corrected
  // by EditorContextController in an effect after the survey changes. Resolve
  // the question and its position from the qid instead.
  // Not memoized: survey updates mutate the question groups in place, so the
  // survey reference can stay the same while the question object is replaced.
  const isSurveyLoaded = Array.isArray(survey?.questionGroups)
  const { question, groupIndex, questionIndex, questionNumber } =
    focused?.qid != null && isSurveyLoaded
      ? getQuestionById(focused.qid, survey)
      : {}
  // When it is missing, this panel renders nothing. Removing the focus is left
  // to EditorContextController, which waits for the deep link to be handled.
  const isFocusedQuestionMissing =
    focused?.qid != null && isSurveyLoaded && !question

  useEffect(() => {
    closeConditionDesignerPanels()
    setPendingTypeChange(null)
  }, [focused?.qid])

  const {
    attributes: { attributesDetails = {} },
  } = useQuestionAttributes()
  const themeAttributes =
    attributesDetails[focused?.questionThemeName]?.attributes

  // Close the condition popups when the question changes, is gone, or this
  // panel unmounts. Condition actions also look the question up when they run.
  useCloseConditionPopups(focused?.qid, isFocusedQuestionMissing)

  const questionSettings = useMemo(() => {
    if (!focused?.qid) {
      return []
    }

    const settings = buildSettingsFromAttributes(themeAttributes)
    if (settings.length) {
      return settings
    }

    // Falls back to the hardcoded settings when the backend config isn't available.
    return getQuestionSettings()[focused.questionThemeName]
  }, [focused?.qid, focused?.questionThemeName, themeAttributes])

  const allQuestionAttributes = useMemo(
    () => (questionSettings || []).flatMap((setting) => setting.attributes),
    [questionSettings]
  )

  const advancedQuestionSettings = useMemo(() => {
    const simpleSettingsTitle = getQuestionAttributesTitles().SIMPLE

    return (questionSettings || []).filter(
      (setting) =>
        setting.title !== simpleSettingsTitle && setting.title !== ' '
    )
  }, [questionSettings])

  const areAllAdvancedSectionsExpanded =
    advancedQuestionSettings.length > 0 &&
    advancedQuestionSettings.every(
      (setting) => !!expandedAdvancedSections[setting.title]
    )

  useEffect(() => {
    if (!questionSettingsOptions?.isAdvanced) {
      return
    }

    setExpandedAdvancedSections((previousState) => {
      const nextSections = advancedQuestionSettings.reduce((acc, setting) => {
        acc[setting.title] =
          typeof previousState[setting.title] === 'boolean'
            ? previousState[setting.title]
            : false

        return acc
      }, {})

      return {
        ...previousState,
        ...nextSections,
      }
    })
  }, [questionSettingsOptions?.isAdvanced, advancedQuestionSettings])

  const handleOnQuestionCodeClick = () => {
    if (!question) {
      return
    }
    setFocused(focused, groupIndex, questionIndex)
  }

  const toggleConditionDesignerPanels = (
    scenario = null,
    isConditionPanelOpen = false,
    isExpressionScriptPanelOpen = false
  ) => {
    setScenarioToPatch(scenario)
    setConditionDesignerPanels({
      isConditionPanelOpen,
      isExpressionScriptPanelOpen,
    })
  }

  const closeConditionDesignerPanels = () => {
    toggleConditionDesignerPanels(null, false, false)
  }

  const handleSectionToggle = (sectionTitle, isExpanded) => {
    setExpandedAdvancedSections((previousState) => ({
      ...previousState,
      [sectionTitle]: isExpanded,
    }))
  }

  const handleToggleAllSections = () => {
    const shouldExpandAll = !areAllAdvancedSectionsExpanded

    const nextExpandedSections = advancedQuestionSettings.reduce(
      (acc, setting) => {
        acc[setting.title] = shouldExpandAll
        return acc
      },
      {}
    )

    setExpandedAdvancedSections((previousState) => ({
      ...previousState,
      ...nextExpandedSections,
    }))
  }

  const handleUpdate = (question) => {
    const updatedQuestionGroups = [...survey.questionGroups]
    updatedQuestionGroups[groupIndex].questions[questionIndex] = question

    update({
      questionGroups: updatedQuestionGroups,
    })

    setFocused(question, groupIndex, questionIndex)
  }

  /**
   * Updates saved defaults for the given question type.
   * @param {string} questionType Question type code.
   * @param {boolean} hasDefaults Whether saved defaults exist.
   * @param {Object} attributes Saved attribute values.
   * @returns {void}
   */
  const updateDefaultValuesAvailability = (
    questionType,
    hasDefaults,
    attributes
  ) => {
    const questionTypeDefaultAttributeValues = {
      ...(survey.questionTypeDefaultAttributeValues ?? {}),
    }
    if (hasDefaults) {
      questionTypeDefaultAttributeValues[questionType] = attributes
    } else {
      delete questionTypeDefaultAttributeValues[questionType]
    }

    update({
      questionTypeDefaultAttributeValues,
    })
  }

  // Updates the question and queues the patch
  const updateAttribute = (
    value,
    isAttribute = true,
    isTypeChangeConfirmed = false
  ) => {
    const question =
      survey?.questionGroups?.[groupIndex]?.questions?.[questionIndex]

    if (!question) {
      errorToast('Invalid question group or question')
      return
    }

    const isTypeChange =
      !isAttribute && !!value.type && value.type !== question.type
    const hasAnswerOptions = question.answers?.length > 0
    const keepsAnswerOptions = typeChangeKeepsAnswerOptions(
      survey.answerOptionLayouts,
      question.type,
      value.type
    )
    const deletesAnswerOptions =
      isTypeChange && hasAnswerOptions && !keepsAnswerOptions
    const subquestions = question.subquestions ?? []
    const keptSubquestions = isTypeChange
      ? getSubquestionsOfType(
          survey.subquestionScales,
          value.type,
          subquestions
        )
      : subquestions
    const deletesSubquestions = keptSubquestions.length < subquestions.length
    // A type without subquestions loses all of them, the others only the columns
    const deletesAllSubquestions =
      deletesSubquestions && survey.subquestionScales?.[value.type] === 0

    if (
      (deletesAnswerOptions || deletesSubquestions) &&
      !isTypeChangeConfirmed
    ) {
      setPendingTypeChange({
        qid: question.qid,
        value,
        deletesAnswerOptions,
        deletesSubquestions,
        deletesAllSubquestions,
      })
      return
    }

    const updatedQuestion = { ...question }

    if (isAttribute) {
      updatedQuestion.attributes = {
        ...updatedQuestion.attributes,
        ...value,
      }

      handleUpdate(updatedQuestion)
      const operation = createBufferOperation(updatedQuestion.qid)
        .questionAttribute()
        .update({
          ...value,
        })

      addToBuffer(operation)
    } else {
      if (value.saveAsDefault || value.clearDefault) {
        updateDefaultValuesAvailability(
          updatedQuestion.type,
          Boolean(value.saveAsDefault),
          updatedQuestion.attributes
        )
        setSurveyRefreshRequired(true)
      } else if (deletesAnswerOptions || deletesSubquestions) {
        // The server deletes the answer options or the subquestions and the conditions on
        // them: Drop queued answer changes, and reload after saving so other questions'
        // conditions are current
        if (deletesAnswerOptions) {
          removeAnswersFromBuffer(updatedQuestion.qid)
        }
        handleUpdate({
          ...updatedQuestion,
          ...value,
          ...(deletesAnswerOptions && { answers: [] }),
          ...(deletesSubquestions && { subquestions: keptSubquestions }),
        })
        setSurveyRefreshRequired(true)
      } else {
        handleUpdate({ ...updatedQuestion, ...value })
      }

      const operation = createBufferOperation(updatedQuestion.qid)
        .question()
        .update({
          ...value,
          ...(value.saveAsDefault || value.clearDefault
            ? { type: updatedQuestion.type }
            : {}),
        })

      addToBuffer(operation)
    }
  }

  // Applies the confirmed type change if its question is still focused
  const confirmTypeChange = () => {
    if (!pendingTypeChange) {
      return
    }
    const { qid, value } = pendingTypeChange
    setPendingTypeChange(null)
    const question =
      survey?.questionGroups?.[groupIndex]?.questions?.[questionIndex]
    if (question?.qid === qid) {
      updateAttribute(value, false, true)
    }
  }

  if (!focused.qid) {
    return <></>
  }

  const isQuestionDisabled =
    getDisabledQuestionTypes().includes(focused.questionThemeName) ||
    !Object.values(getQuestionTypeInfo())
      .map((q) => q.theme)
      .includes(focused.questionThemeName)

  const shouldShowExpandCollapseAll =
    !isQuestionDisabled &&
    !!questionSettingsOptions?.isAdvanced &&
    advancedQuestionSettings.length > 0

  if (isFocusedQuestionMissing) {
    return null
  }

  if (question && typeof focused.qid === 'number') {
    if (conditionDesignerPanels.isConditionPanelOpen || scenarioToPatch) {
      return (
        <ConditionDesigner
          key={`condition-designer-${focused.qid}`}
          question={question}
          groupIndex={groupIndex}
          questionIndex={questionIndex}
          isFirstQuestion={questionNumber === 1}
          survey={survey}
          update={update}
          language={language}
          onNavigateBack={closeConditionDesignerPanels}
          scenarioToPatch={scenarioToPatch}
          setPendingScenarioName={setPendingScenarioName}
        />
      )
    }
    if (
      question.relevance != null &&
      conditionDesignerPanels.isExpressionScriptPanelOpen
    ) {
      return (
        <ExpressionScript
          key={`expression-script-${focused.qid}`}
          question={question}
          onNavigateBack={closeConditionDesignerPanels}
        />
      )
    }
  }

  return (
    <div
      className={classNames('right-sidebar-settings')}
      data-testid="question-settings"
      id="sidebar-question-settings"
    >
      <ConfirmModal
        show={!!pendingTypeChange}
        onHide={() => setPendingTypeChange(null)}
        onConfirm={confirmTypeChange}
        title={t('Change question type')}
        description={getTypeChangeWarning(pendingTypeChange ?? {})}
      />
      <SideBarHeader className="right-side-bar-header primary">
        <div
          onClick={handleOnQuestionCodeClick}
          className="focused-question-code"
        >
          {t('Question settings')}
        </div>
        <div className="d-flex align-items-center gap-2">
          {shouldShowExpandCollapseAll && (
            <TooltipContainer
              tip={
                areAllAdvancedSectionsExpanded
                  ? t('Collapse all')
                  : t('Expand all')
              }
              placement="left"
            >
              <Button
                variant=""
                className="p-0 d-flex btn-header-icon"
                data-testid="btn-toggle-all-sections"
                aria-label={
                  areAllAdvancedSectionsExpanded
                    ? t('Collapse all sections')
                    : t('Expand all sections')
                }
                onClick={handleToggleAllSections}
              >
                <i
                  className={classNames(
                    'fs-5 lh-1',
                    areAllAdvancedSectionsExpanded
                      ? 'ri-contract-up-down-line'
                      : 'ri-expand-up-down-line'
                  )}
                />
              </Button>
            </TooltipContainer>
          )}

          <Button
            variant=""
            className="p-0 d-flex btn-header-icon"
            data-testid="btn-close-question-settings"
            aria-label={t('Close question settings')}
            onClick={unFocus}
          >
            <CloseIcon className="fill-current" />
          </Button>
        </div>
      </SideBarHeader>
      {!isQuestionDisabled && (
        <>
          <div className="mb-3 advanced-toggle">
            <ToggleButtons
              toggleOptions={[
                { name: t('Simple'), value: false },
                { name: t('Advanced'), value: true },
              ]}
              value={!!questionSettingsOptions?.isAdvanced}
              onChange={(value) =>
                setQuestionSettingsOptions({ isAdvanced: value })
              }
              isSecondary
              theme=""
            />
          </div>

          {questionSettings?.map((setting, index) => {
            const isSimpleSettings =
              getQuestionAttributesTitles().SIMPLE === setting.title

            return (
              <Setting
                key={`${setting.title}-${index}`}
                question={focused}
                isAdvanced={!!questionSettingsOptions?.isAdvanced}
                simpleSettings={isSimpleSettings}
                handleUpdate={updateAttribute}
                title={setting.title}
                attributes={setting.attributes}
                allAttributes={allQuestionAttributes}
                language={activeLanguage}
                hasDefaultAttributeValues={
                  Object.keys(
                    survey.questionTypeDefaultAttributeValues?.[focused.type] ??
                      {}
                  ).length > 0
                }
                sectionExpanded={expandedAdvancedSections[setting.title]}
                onSectionToggle={handleSectionToggle}
                canSwitchQuestionTheme={canSwitchQuestionTheme}
              />
            )
          })}
        </>
      )}
      {isQuestionDisabled && (
        <>
          <p style={{ paddingLeft: '18px' }}>
            {t(
              "This question type isn't supported in the new editor yet, but your responses will still be collected. If you want to make edits you can switch to a similar question type or edit it in the classic editor."
            )}
          </p>
        </>
      )}
      <div id="condition-designer">
        {!question || isTempId(focused.qid) ? null : (
          <ConditionDesignerSection
            key={`condition-designer-${focused.qid}`}
            question={question}
            onShowPanel={toggleConditionDesignerPanels}
            onNavigateBack={closeConditionDesignerPanels}
            setScenarioToPatch={setScenarioToPatch}
            pendingScenarioName={pendingScenarioName}
            setPendingScenarioName={setPendingScenarioName}
          />
        )}
      </div>
    </div>
  )
}
