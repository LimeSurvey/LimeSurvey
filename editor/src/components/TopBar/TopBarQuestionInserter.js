import React from 'react'
import { mapValues, pick } from 'lodash'

import { QuestionTypeSelector } from 'components/QuestionTypeSelector'
import { getQuestionTypeInfo } from 'components/QuestionTypes'
import { getPluginQuestionStarter } from 'components/QuestionTypes/getPluginQuestionStarter'
import {
  RandomNumber,
  SCALE_2,
  STATES,
  NEW_OBJECT_ID_PREFIX,
  createQuestionGroup,
  createBufferOperation,
  getAnswerExample,
  getNextAnswerCode,
  getQuestionExample,
  getNextQuestionCode,
  getNextSubQuestionCode,
  isTrue,
} from 'helpers'
import {
  useAppState,
  useBuffer,
  useFocused,
  useQuestionTypes,
  useSurvey,
} from 'hooks'

export const TopBarQuestionInserter = ({ surveyID }) => {
  const [, setIsAddingQuestionOrGroup] = useAppState(
    STATES.IS_ADDING_QUESTION_OR_GROUP,
    false
  )
  const [codeToQuestion] = useAppState(STATES.CODE_TO_QUESTION, {})

  const [clickedQuestionGroupIndex, setClickedQuestionGroupIndex] = useAppState(
    STATES.CLICKED_QUESTION_GROUP_INDEX,
    null
  )
  const { survey, update, language } = useSurvey(surveyID)
  const { questionTypes } = useQuestionTypes()
  const { addToBuffer } = useBuffer()
  const { setFocused, groupIndex } = useFocused()
  // The survey has no question groups until it is loaded: Adding questions stays disabled until then
  const questionGroupToAddQuestion = clickedQuestionGroupIndex
    ? survey?.questionGroups?.[clickedQuestionGroupIndex]
    : groupIndex
      ? survey?.questionGroups?.[groupIndex]
      : survey?.questionGroups?.[0]

  const [isSurveyActive] = useAppState(STATES.IS_SURVEY_ACTIVE, false)
  const [hasSurveyUpdatePermission] = useAppState(
    STATES.HAS_SURVEY_UPDATE_PERMISSION
  )

  const handleAddQuestionGroup = (newQuestionGroup, index) => {
    if (isSurveyActive || !hasSurveyUpdatePermission) {
      return
    }

    if (!survey.questionGroups) {
      survey.questionGroups = []
    }

    const newQuestionGroupIndex = index
      ? index + 1
      : survey.questionGroups.length

    const updatedQuestionGroups = [
      ...survey.questionGroups.slice(0, newQuestionGroupIndex),
      newQuestionGroup,
      ...survey.questionGroups.slice(newQuestionGroupIndex),
    ].map((questionGroup, index) => {
      questionGroup.sortOrder = index + 1
      return questionGroup
    })

    survey.questionGroups = updatedQuestionGroups

    const operation = createBufferOperation(newQuestionGroup.gid)
      .questionGroup()
      .create({
        questionGroup: {
          ...newQuestionGroup,
          sortOrder: 1,
          gRelevance: '',
          sid: surveyID,
          tempId: newQuestionGroup.gid,
        },
        questionGroupL10n: newQuestionGroup.l10ns,
      })

    update({ ...survey })
    addToBuffer(operation)
    setFocused(newQuestionGroup, newQuestionGroupIndex)
  }

  const addQuestionGroup = () => {
    const questionGroupTypeInfo = getQuestionTypeInfo().QUESTION_GROUP
    const newQuestionGroup = createQuestionGroup({
      sid: surveyID,
      language,
      type: questionGroupTypeInfo.type,
      theme: questionGroupTypeInfo.theme,
    })

    handleAddQuestionGroup(newQuestionGroup)
    setIsAddingQuestionOrGroup(false)
  }

  const handleAddQuestion = (question) => {
    const _groupIndex = clickedQuestionGroupIndex
      ? clickedQuestionGroupIndex
      : groupIndex
        ? groupIndex
        : 0

    const updatedQuestionGroups = [...survey.questionGroups]
    updatedQuestionGroups[_groupIndex] = {
      ...updatedQuestionGroups[_groupIndex],
      questions: [...updatedQuestionGroups[_groupIndex].questions, question],
    }

    survey.questionGroups = updatedQuestionGroups
    update({ ...survey })

    setFocused(
      question,
      _groupIndex,
      updatedQuestionGroups[_groupIndex].questions.length - 1
    )

    setClickedQuestionGroupIndex(null)

    const operation = createBufferOperation(question.qid)
      .question()
      .create({
        question: { ...question, tempId: question.qid },
        questionL10n: mapValues(question.l10ns, (l10n) =>
          pick(l10n, ['question', 'help'])
        ),
        attributes: { ...question.attributes },
        answers: [...(question.answers || [])],
        subquestions: [...(question.subquestions || [])],
      })
    addToBuffer(operation)
  }

  const addNewQuestion = (questionTypeInfo) => {
    const questionId = `${NEW_OBJECT_ID_PREFIX}${RandomNumber()}`
    const questionThemeName = questionTypeInfo.questionThemeName

    // Nothing can be added to the empty survey object used while the survey is loading
    if (!survey?.sid) {
      return
    }

    if (
      (!questionGroupToAddQuestion &&
        questionTypeInfo.type !== getQuestionTypeInfo().QUESTION_GROUP.type) ||
      !questionTypeInfo.type
    ) {
      return
    } else if (
      questionTypeInfo.type === getQuestionTypeInfo().QUESTION_GROUP.type
    ) {
      addQuestionGroup()
      return
    }

    const questionWithAnswersTheme = [
      getQuestionTypeInfo().SINGLE_CHOICE_LIST_RADIO.theme,
      getQuestionTypeInfo().SINGLE_CHOICE_LIST_RADIO_WITH_COMMENT.theme,
      getQuestionTypeInfo().SINGLE_CHOICE_BUTTONS.theme,
      getQuestionTypeInfo().SINGLE_CHOICE_DROPDOWN.theme,
      getQuestionTypeInfo().SINGLE_CHOICE_IMAGE_SELECT.theme,
      getQuestionTypeInfo().ARRAY.theme,
      getQuestionTypeInfo().ARRAY_DUAL_SCALE.theme,
      getQuestionTypeInfo().ARRAY_COLUMN.theme,
    ]

    const questionWithSubquestionsTheme = [
      getQuestionTypeInfo().RANKING.theme,
      getQuestionTypeInfo().RANKING_ADVANCED.theme,
      getQuestionTypeInfo().ARRAY_TEXT.theme,
      getQuestionTypeInfo().ARRAY.theme,
      getQuestionTypeInfo().ARRAY_NUMBERS.theme,
      getQuestionTypeInfo().ARRAY_COLUMN.theme,
      getQuestionTypeInfo().ARRAY_DUAL_SCALE.theme,
      getQuestionTypeInfo().MULTIPLE_CHOICE.theme,
      getQuestionTypeInfo().MULTIPLE_CHOICE_WITH_COMMENTS.theme,
      getQuestionTypeInfo().MULTIPLE_SHORT_TEXTS.theme,
      getQuestionTypeInfo().MULTIPLE_NUMERICAL_INPUTS.theme,
      getQuestionTypeInfo().MULTIPLE_CHOICE_BUTTONS.theme,
      getQuestionTypeInfo().MULTIPLE_CHOICE_IMAGE_SELECT.theme,
    ]

    const questionWithAnswersDualScale2Theme = [
      getQuestionTypeInfo().ARRAY_DUAL_SCALE.theme,
    ]

    const questionWithSubquestionsDualScale2Theme = [
      getQuestionTypeInfo().ARRAY_TEXT.theme,
      getQuestionTypeInfo().ARRAY_NUMBERS.theme,
    ]

    // A plugin question type isn't in the lists above: The settings of its question theme say with what it starts
    const { answerScales, subquestionScales } = getPluginQuestionStarter(
      questionThemeName,
      questionTypes
    )
    const withAnswers =
      questionWithAnswersTheme.includes(questionThemeName) || answerScales >= 1
    const withSubquestions =
      questionWithSubquestionsTheme.includes(questionThemeName) ||
      subquestionScales >= 1
    const withAnswersOnScale2 =
      questionWithAnswersDualScale2Theme.includes(questionThemeName) ||
      answerScales >= 2
    const withSubquestionsOnScale2 =
      questionWithSubquestionsDualScale2Theme.includes(questionThemeName) ||
      subquestionScales >= 2

    let answers = []
    let subQuestions = []

    if (withAnswers) {
      answers.push(
        getAnswerExample({
          qid: questionId,
          code: getNextAnswerCode(null, 0),
          language,
          sortOrder: 1,
          languages: survey.languages,
        }),
        getAnswerExample({
          qid: questionId,
          code: getNextAnswerCode(null, 1),
          sortOrder: 2,
          languages: survey.languages,
        })
      )
    }

    if (withSubquestions) {
      subQuestions.push(
        getQuestionExample({
          sortOrder: 1,
          parentQid: questionId,
          type: getQuestionTypeInfo().LONG_TEXT.type,
          title: getNextSubQuestionCode(null, 0),
          questionThemeName: getQuestionTypeInfo().LONG_TEXT.theme,
          gid: questionGroupToAddQuestion.gid,
          sid: questionGroupToAddQuestion.sid,
          languages: survey.languages,
        }),
        getQuestionExample({
          sortOrder: 2,
          languages: survey.languages,
          parentQid: questionId,
          type: getQuestionTypeInfo().LONG_TEXT.type,
          title: getNextSubQuestionCode(null, 1),
          questionThemeName: getQuestionTypeInfo().LONG_TEXT.theme,
          gid: questionGroupToAddQuestion.gid,
          sid: questionGroupToAddQuestion.sid,
        })
      )
    }

    if (withAnswersOnScale2) {
      answers.push(
        getAnswerExample({
          qid: questionId,
          code: getNextAnswerCode(null, 2),
          languages: survey.languages,
          sortOrder: 3,
          scaleId: SCALE_2,
        }),
        getAnswerExample({
          qid: questionId,
          code: getNextAnswerCode(null, 3),
          languages: survey.languages,
          sortOrder: 4,
          scaleId: SCALE_2,
        })
      )
    }

    if (withSubquestionsOnScale2) {
      subQuestions.push(
        getQuestionExample({
          sortOrder: 3,
          languages: survey.languages,
          parentQid: questionId,
          type: getQuestionTypeInfo().LONG_TEXT.type,
          title: getNextSubQuestionCode(null, 2),
          questionThemeName: getQuestionTypeInfo().LONG_TEXT.theme,
          gid: questionGroupToAddQuestion.gid,
          sid: questionGroupToAddQuestion.sid,
          scaleId: SCALE_2,
        }),
        getQuestionExample({
          sortOrder: 4,
          languages: survey.languages,
          parentQid: questionId,
          type: getQuestionTypeInfo().LONG_TEXT.type,
          title: getNextSubQuestionCode(null, 3),
          questionThemeName: getQuestionTypeInfo().LONG_TEXT.theme,
          gid: questionGroupToAddQuestion.gid,
          sid: questionGroupToAddQuestion.sid,
          scaleId: SCALE_2,
        })
      )
    }

    const newQuestion = getQuestionExample({
      qid: questionId,
      gid: questionGroupToAddQuestion.gid,
      sid: questionGroupToAddQuestion.sid,
      type: questionTypeInfo.type,
      questionThemeName: questionThemeName,
      title: getNextQuestionCode(codeToQuestion),
      answers: answers,
      subquestions: subQuestions,
      sortOrder: questionGroupToAddQuestion.questions.length + 1,
      attributes: getQuestionAttributeDefaults(
        questionThemeName,
        questionTypeInfo.type
      ),
      languages: survey.languages,
      showAssessmentValue: isTrue(survey.assessments) && withAnswers,
    })

    handleAddQuestion(newQuestion)
    setIsAddingQuestionOrGroup(false)
  }

  /**
   * Returns built-in defaults for a question theme.
   * @param {string} questionThemeName Question theme name.
   * @returns {Object} Built-in attribute defaults.
   */
  const getDefaultAttributes = (questionThemeName) => {
    if (questionThemeName === getQuestionTypeInfo().MAP.theme) {
      return { location_mapservice: { '': '100' } }
    }

    // Fix height has a default in the question theme's config.xml (200), but the Input
    // setting can't show defaults, so store it. The other image settings show their
    // default via defaultValue in getDisplayAttributes.js, and fix_width's default (-1) means "not set".
    if (
      [
        getQuestionTypeInfo().SINGLE_CHOICE_IMAGE_SELECT.theme,
        getQuestionTypeInfo().MULTIPLE_CHOICE_IMAGE_SELECT.theme,
      ].includes(questionThemeName)
    ) {
      return {
        fix_height: { '': '200' },
      }
    }

    return {}
  }

  /**
   * Combines built-in and user defaults for a new question.
   * @param {string} questionThemeName Question theme name.
   * @param {string} questionType Question type code.
   * @returns {Object} Combined attribute defaults.
   */
  const getQuestionAttributeDefaults = (questionThemeName, questionType) => {
    const userDefaults =
      survey.questionTypeDefaultAttributeValues?.[questionType] ?? {}

    return {
      ...getDefaultAttributes(questionThemeName),
      ...userDefaults,
    }
  }

  return (
    <div
      data-testid="topbar-question-inserter"
      id="topbar-question-inserter"
      className="mt-4 question-type-selector-container topbar-question-inserter"
    >
      <QuestionTypeSelector
        disableAddingQuestions={!questionGroupToAddQuestion}
        callBack={addNewQuestion}
      />
    </div>
  )
}
