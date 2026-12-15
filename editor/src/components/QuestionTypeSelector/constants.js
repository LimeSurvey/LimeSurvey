import { getQuestionTypeInfo } from '../QuestionTypes'
import { isPluginQuestionTheme } from '../QuestionTypes/getQuestionComponent'
import {
  TableIcon,
  QuestionInserterRankIcon,
  QuestionInserterDataIcon,
  QuestionInserterTextIcon,
  QuestionInserterNumberIcon,
  QuestionInserterSingleChoiceIcon,
  QuestionInserterMultipleChoiceIcon,
} from 'components/icons'

/** Icons a category of the question type selector can name (ReactQuestionTypeConfig::getCategories() on the PHP side) */
const CATEGORY_ICONS = {
  TableIcon,
  QuestionInserterRankIcon,
  QuestionInserterDataIcon,
  QuestionInserterTextIcon,
  QuestionInserterNumberIcon,
  QuestionInserterSingleChoiceIcon,
  QuestionInserterMultipleChoiceIcon,
}

/** Id of the "Try again" button shown when the question types could not be loaded (the editor tutorial lets it through) */
export const QUESTION_TYPE_RETRY_BUTTON_ID = 'question-type-selector-retry'

export const getQuestionGroupItem = () => ({
  value: getQuestionTypeInfo().QUESTION_GROUP.type,
  label: getQuestionTypeInfo().QUESTION_GROUP.title,
  theme: getQuestionTypeInfo().QUESTION_GROUP.theme,
})

/**
 * Returns the question types grouped by category for the question type selector.
 * Only themes the editor can render (same theme and type, or a theme a plugin shows, see isPluginQuestionTheme)
 * are offered, not the ones an administrator hid, and the dev-only ones only in dev mode.
 * The backend sends the category and sort order of every type, those of plugin types too: The config.xml of
 * a question theme declares them.
 * @param {{name: string, title: string, icon: string}[]} categories Categories from useQuestionTypes
 * @param {Object<string, Object>} questionTypes Question types from useQuestionTypes, keyed by theme name
 * @returns {{title: string, icon: ?JSX.Element, items: {value: string, label: string, theme: string}[]}[]}
 */
export const getQuestionItemsList = (categories = [], questionTypes = {}) => {
  // A custom theme can reuse the name of a core theme for another question type
  const renderableTypes = new Set(
    Object.values(getQuestionTypeInfo())
      .filter((info) => info.isQuestionType !== false)
      .map((info) => `${info.type}:${info.theme}`)
  )
  const isDevMode = !!process.env.REACT_APP_DEV_MODE
  const offeredTypes = Object.values(questionTypes).filter(
    (questionType) =>
      questionType.category &&
      questionType.visible !== false &&
      (isDevMode || !questionType.devOnly) &&
      (renderableTypes.has(`${questionType.type}:${questionType.name}`) ||
        isPluginQuestionTheme(questionType.name))
  )

  return categories.map((category) => {
    const Icon = CATEGORY_ICONS[category.icon]

    return {
      title: category.title,
      icon: Icon ? <Icon /> : null,
      items: offeredTypes
        .filter((questionType) => questionType.category === category.name)
        .sort((a, b) => a.sortOrder - b.sortOrder)
        .map((questionType) => ({
          value: questionType.type,
          label: questionType.title,
          theme: questionType.name,
        })),
    }
  })
}

/**
 * Returns the selectable themes of a question type, e.g. to tell whether the theme of a question
 * in an active survey can still be changed.
 * @param {string} type The question type, e.g. 'L'
 * @param {{name: string, title: string, icon: string}[]} categories Categories from useQuestionTypes
 * @param {Object<string, Object>} questionTypes Question types from useQuestionTypes, keyed by theme name
 * @returns {{value: string, label: string, theme: string}[]} The items of the question type selector with this type
 */
export const getQuestionThemesOfType = (
  type,
  categories = [],
  questionTypes = {}
) =>
  getQuestionItemsList(categories, questionTypes)
    .flatMap((group) => group.items)
    .filter((item) => item.value === type)

/**
 * Tells whether a question can switch to another theme of its question type, e.g. in an active survey,
 * where the type is kept. The question's own theme doesn't count, and it may be one an administrator hid,
 * which the selector leaves out.
 * @param {string} type The question type, e.g. 'L'
 * @param {string} currentTheme The theme of the question
 * @param {{name: string, title: string, icon: string}[]} categories Categories from useQuestionTypes
 * @param {Object<string, Object>} questionTypes Question types from useQuestionTypes, keyed by theme name
 * @returns {boolean} Whether the selector offers a theme of this type other than the current one
 */
export const hasOtherQuestionTheme = (
  type,
  currentTheme,
  categories = [],
  questionTypes = {}
) =>
  getQuestionThemesOfType(type, categories, questionTypes).some(
    (item) => item.theme !== currentTheme
  )
