import { downloadBlob } from 'helpers/downloadBlob'

import { QuestionExportService } from '../questionExport.service'

jest.mock('helpers/downloadBlob', () => ({
  ...jest.requireActual('helpers/downloadBlob'),
  downloadBlob: jest.fn(),
}))

describe('QuestionExportService', () => {
  const auth = {
    restHeaders: { Authorization: 'Bearer token' },
  }
  const baseUrl = 'http://localhost/rest/v1'

  let service

  beforeEach(() => {
    downloadBlob.mockClear()
    service = new QuestionExportService(auth, baseUrl)
  })

  test('downloads the file of the question with its name from the server', async () => {
    const blob = new Blob(['<document/>'])
    jest.spyOn(service.restClient, 'get').mockResolvedValue({
      data: blob,
      headers: {
        'content-disposition':
          'attachment; filename="limesurvey_question_7.lsq"',
      },
    })

    await service.exportQuestion(7)

    const [url, , , canThrowError, , config] =
      service.restClient.get.mock.calls[0]
    expect(url).toBe('/question-export/7')
    expect(canThrowError).toBe(true)
    expect(config).toEqual({ responseType: 'blob' })
    expect(downloadBlob).toHaveBeenCalledWith(blob, 'limesurvey_question_7.lsq')
  })

  test('falls back to the classic file name', async () => {
    const blob = new Blob(['<document/>'])
    jest
      .spyOn(service.restClient, 'get')
      .mockResolvedValue({ data: blob, headers: {} })

    await service.exportQuestion(7)

    expect(downloadBlob).toHaveBeenCalledWith(blob, 'limesurvey_question_7.lsq')
  })

  test('downloads nothing when the request fails', async () => {
    jest
      .spyOn(service.restClient, 'get')
      .mockRejectedValue(new Error('Access denied!'))

    await expect(service.exportQuestion(7)).rejects.toThrow('Access denied!')
    expect(downloadBlob).not.toHaveBeenCalled()
  })
})
