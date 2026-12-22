import { QuestionImportService } from '../questionImport.service'

describe('QuestionImportService', () => {
  const auth = {
    restHeaders: { Authorization: 'Bearer token' },
  }
  const baseUrl = 'http://localhost/rest/v1'

  let service

  beforeEach(() => {
    service = new QuestionImportService(auth, baseUrl)
  })

  test('imports a question into a group through the REST endpoint', async () => {
    const result = { newqid: 42, gid: 7, importwarnings: [] }
    const file = new File(['question'], 'question.lsq')

    jest.spyOn(service.restClient, 'post').mockResolvedValue(result)

    await expect(
      service.importQuestion({
        autoRename: true,
        convertResourceLinks: false,
        file,
        gid: 7,
        surveyId: 123456,
      })
    ).resolves.toEqual(result)

    const [url, formData, headers, canThrowError] =
      service.restClient.post.mock.calls[0]

    expect(url).toBe('/question-import/123456')
    expect(formData.get('file')).toEqual(file)
    expect(formData.get('gid')).toBe('7')
    expect(formData.get('autorename')).toBe('1')
    expect(formData.get('translinkfields')).toBe('0')
    expect(headers).toEqual({})
    expect(canThrowError).toBe(true)
  })

  test('passes on an error returned by the REST endpoint', async () => {
    jest
      .spyOn(service.restClient, 'post')
      .mockRejectedValue(new Error('Invalid question file.'))

    await expect(
      service.importQuestion({
        autoRename: false,
        convertResourceLinks: true,
        file: new File(['invalid'], 'question.lsq'),
        gid: 7,
        surveyId: 123456,
      })
    ).rejects.toThrow('Invalid question file.')
  })
})
