import {
  downloadBlob,
  getFilenameFromContentDisposition,
} from 'helpers/downloadBlob'
import { RestClient } from './restClient.service'

export class QuestionExportService {
  constructor(auth, baseUrl) {
    this.restClient = new RestClient(baseUrl, auth.restHeaders)
  }

  exportQuestion = async (qid) => {
    const response = await this.restClient.get(
      `/question-export/${qid}`,
      {},
      undefined,
      true,
      undefined,
      { responseType: 'blob' }
    )

    downloadBlob(
      response.data,
      getFilenameFromContentDisposition(
        response.headers?.['content-disposition'],
        `limesurvey_question_${qid}.lsq`
      )
    )
  }
}
