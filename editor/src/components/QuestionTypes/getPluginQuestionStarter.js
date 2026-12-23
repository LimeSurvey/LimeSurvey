import { getPluginQuestionTypes } from './getQuestionComponent'

/**
 * Returns on how many scales a new question of a plugin question type starts with example answer options
 * and example subquestions. The numbers come from the settings of its question theme: The config.xml of a
 * plugin question type has the settings of the core type it stores its answers like, so it starts like that
 * type. Core question themes start with the examples TopBarQuestionInserter lists for them, they get 0.
 *
 * @param {string} questionThemeName The question theme name
 * @param {Object<string, {settings: ?Object}>} questionTypes The question types from useQuestionTypes, keyed by theme name
 * @returns {{answerScales: number, subquestionScales: number}} The number of scales with example answer options
 *   (the 'answerscales' setting) and with example subquestions (the 'subquestions' setting)
 */
export const getPluginQuestionStarter = (
  questionThemeName,
  questionTypes = {}
) => {
  if (!getPluginQuestionTypes()[questionThemeName]) {
    return { answerScales: 0, subquestionScales: 0 }
  }

  // The settings come from the database as strings
  const settings = questionTypes[questionThemeName]?.settings || {}

  return {
    answerScales: Number(settings.answerscales) || 0,
    subquestionScales: Number(settings.subquestions) || 0,
  }
}
