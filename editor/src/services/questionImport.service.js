import { RestClient } from './restClient.service'

export class QuestionImportService {
  constructor(auth, baseUrl) {
    this.restClient = new RestClient(baseUrl, auth.restHeaders)
  }

  importQuestion = async ({
    autoRename,
    convertResourceLinks,
    file,
    gid,
    surveyId,
  }) => {
    const formData = new FormData()
    formData.append('file', file, file.name)
    formData.append('gid', gid)
    formData.append('autorename', autoRename ? '1' : '0')
    formData.append('translinkfields', convertResourceLinks ? '1' : '0')

    return await this.restClient.post(
      `/question-import/${surveyId}`,
      formData,
      {},
      true
    )
  }
}
