import { RestClient } from './restClient.service'

export class SurveyArchiveService {
  constructor(auth, surveyId, baseUrl) {
    this.auth = auth
    this.surveyId = surveyId
    this.baseurl = baseUrl

    this.restClient = new RestClient(baseUrl, auth.restHeaders)
  }

  /**
   * Returns the archives of the survey.
   * @param {number|string} sid The survey's id.
   * @param {AbortSignal} [signal] Cancels the request.
   * @param {boolean} [canThrowError] Whether a failed request throws, instead of returning the error.
   * @returns {Promise<Object[]|Object>} The archives, or the error of a failed request.
   */
  getSurveyArchives = async (sid, signal, canThrowError = false) => {
    return await this.restClient.get(
      `survey-archives/${sid}`,
      {},
      signal,
      canThrowError
    )
  }

  getSurveyArchivesByBaseTable = async (sid, basetable, signal) => {
    let result = await this.restClient.get(`survey-archives/${sid}`, {}, signal)
    return result.filter((item) => item.types.indexOf(basetable) >= 0)
  }
}
