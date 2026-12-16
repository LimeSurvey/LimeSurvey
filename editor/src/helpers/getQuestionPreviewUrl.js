import { getSiteUrl } from './getSiteUrl'

/**
 * The URL of the survey's preview of a single question.
 *
 * @param {Object} params
 * @param {number|string} params.surveyId the survey id
 * @param {Object} params.question the question, with qid and gid
 * @param {string} params.language the language code to preview
 * @returns {string}
 */
export const getQuestionPreviewUrl = ({ surveyId, question, language }) =>
  getSiteUrl(
    `/survey/index/action/previewquestion/sid/${surveyId}/gid/${question.gid}/qid/${question.qid}/lang/${language}`
  )
