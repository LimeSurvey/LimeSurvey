import { UNSAVED_CHANGES_LOST_KEY } from 'helpers/constants/constants'
import { handleAxiosError } from 'helpers/network/axiosErrorHandler'
import { queryClient } from 'queryClient'

import { FileService } from './file.service'
import { ResponseService } from './responses.service'

describe('a request that saves something', () => {
  const auth = { restHeaders: { 'X-Auth-Token': 'stored' } }
  const refusal = {
    status: 401,
    data: { error: { code: 'INVALID_SESSION_KEY' } },
  }
  let answer

  const withAdapter = (service) => {
    service.restClient.client.defaults.adapter = (config) =>
      new Promise((resolve, reject) => {
        answer = {
          accept: () => resolve({ config, status: 200, data: {} }),
          refuse: () => reject({ config, response: refusal }),
        }
      })
    return service
  }

  const uploadImage = () =>
    withAdapter(new FileService(auth, 'http://localhost', 1)).uploadSurveyImage(
      new FormData()
    )

  const saveResponse = () =>
    withAdapter(
      new ResponseService(auth, 1, 'http://localhost')
    ).patchResponses([])

  // E.g. the check of the login after a logout in another tab
  const refuseOtherRequest = () =>
    handleAxiosError({
      config: { method: 'put', headers: { 'X-Auth-Token': 'stored' } },
      response: refusal,
    })

  const areChangesLost = () =>
    queryClient.getQueryData([UNSAVED_CHANGES_LOST_KEY]) === true

  beforeEach(() => {
    jest.spyOn(console, 'error').mockImplementation(() => {})
    queryClient.setQueryData(['authCheck'], true)
    queryClient.setQueryData(['auth'], { userId: 1, token: 'stored' })
  })

  afterEach(() => {
    queryClient.clear()
    jest.restoreAllMocks()
  })

  describe.each([
    ['the upload of an image', uploadImage],
    ['a change of a response', saveResponse],
  ])('%s', (_, save) => {
    it('is lost when it is refused after a logout', async () => {
      const request = save().catch(() => {})
      await new Promise((resolve) => setTimeout(resolve))
      answer.refuse()
      await request

      expect(areChangesLost()).toBe(true)
    })

    it('is lost when the login ends while it is running', async () => {
      const request = save().catch(() => {})
      await new Promise((resolve) => setTimeout(resolve))
      refuseOtherRequest()

      expect(areChangesLost()).toBe(true)
      answer.refuse()
      await request
    })

    it('is not lost when the login ends afterwards', async () => {
      const request = save().catch(() => {})
      await new Promise((resolve) => setTimeout(resolve))
      answer.accept()
      await request
      refuseOtherRequest()

      expect(areChangesLost()).toBe(false)
    })
  })
})
