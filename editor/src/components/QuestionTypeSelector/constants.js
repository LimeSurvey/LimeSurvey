import { getQuestionTypeInfo } from '../QuestionTypes'
import {
  getPluginQuestionTypes,
  isPluginQuestionTheme,
} from '../QuestionTypes/getQuestionComponent'
import {
  TableIcon,
  QuestionInserterRankIcon,
  QuestionInserterDataIcon,
  QuestionInserterTextIcon,
  QuestionInserterNumberIcon,
  QuestionInserterSingleChoiceIcon,
  QuestionInserterMultipleChoiceIcon,
} from 'components/icons'

/** Icons a category of react/questiontypes.xml can name */
const CATEGORY_ICONS = {
  TableIcon,
  QuestionInserterRankIcon,
  QuestionInserterDataIcon,
  QuestionInserterTextIcon,
  QuestionInserterNumberIcon,
  QuestionInserterSingleChoiceIcon,
  QuestionInserterMultipleChoiceIcon,
}

export const getQuestionGroupItem = () => ({
  value: getQuestionTypeInfo().QUESTION_GROUP.type,
  label: getQuestionTypeInfo().QUESTION_GROUP.title,
  theme: getQuestionTypeInfo().QUESTION_GROUP.theme,
})

/** @type {number} Sort order of a plugin question type whose editor entry doesn't set one: After the others */
const PLUGIN_DEFAULT_SORT_ORDER = 1000

/**
 * Returns the question types grouped by category for the question type selector.
 * Only themes the editor can render (same theme and type, or a theme a plugin shows, see isPluginQuestionTheme)
 * are offered, not the ones an administrator hid, and the dev-only ones only in dev mode.
 * react/questiontypes.xml doesn't list the question types of plugins: Their editor entry
 * (PLUGIN_SLOTS.QUESTION_TYPES) names their category and sort order.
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
  const pluginQuestionTypes = getPluginQuestionTypes()
  const isDevMode = !!process.env.REACT_APP_DEV_MODE
  const offeredTypes = Object.values(questionTypes)
    .map((questionType) => {
      const pluginQuestionType = pluginQuestionTypes[questionType.name]
      if (!pluginQuestionType || questionType.category) {
        return questionType
      }

      return {
        ...questionType,
        category: pluginQuestionType.category,
        sortOrder: pluginQuestionType.sortOrder ?? PLUGIN_DEFAULT_SORT_ORDER,
      }
    })
    .filter(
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
export const getQuestionThemesOfType = (type, categories, questionTypes) =>
  getQuestionItemsList(categories, questionTypes)
    .flatMap((group) => group.items)
    .filter((item) => item.value === type)
