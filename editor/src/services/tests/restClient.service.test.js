/* eslint-disable no-console */
import axios from 'axios'

import { RestClient } from '../restClient.service'

describe('RestClient', () => {
  const baseUrl = 'https://api.example.com'
  const restHeaders = {
    'Authorization': 'Bearer token',
    'Content-Type': 'application/json',
  }

  let restClient
  let axiosInstance

  beforeAll(() => {
    axiosInstance = axios.create({
      baseURL: baseUrl,
      headers: restHeaders,
    })

    jest.spyOn(axios, 'create').mockReturnValue(axiosInstance)

    restClient = new RestClient(baseUrl, restHeaders)
  })

  afterAll(() => {
    jest.clearAllMocks()
  })

  test('should make a GET request and return data', async () => {
    const mockData = { data: 'test data' }
    jest.spyOn(axiosInstance, 'get').mockResolvedValueOnce({ data: mockData })

    const data = await restClient.get('/test-endpoint')

    expect(axiosInstance.get).toHaveBeenCalledWith('/test-endpoint', {
      headers: restHeaders,
    })

    expect(data).toEqual(mockData)
  })

  test('should make a POST request with data and return response', async () => {
    const mockData = { data: 'test data' }
    const postData = { key: 'value' }
    jest.spyOn(axiosInstance, 'post').mockResolvedValueOnce({ data: mockData })

    const data = await restClient.post('/test-endpoint', postData)

    expect(axiosInstance.post).toHaveBeenCalledWith(
      '/test-endpoint',
      postData,
      {
        headers: restHeaders,
      }
    )

    expect(data).toEqual(mockData)
  })

  test('should merge additional headers with default headers in GET request', async () => {
    const mockData = { data: 'test data' }
    const additionalHeaders = { 'X-Custom-Header': 'custom-value' }
    jest.spyOn(axiosInstance, 'get').mockResolvedValueOnce({ data: mockData })

    const data = await restClient.get('/test-endpoint', additionalHeaders)

    expect(axiosInstance.get).toHaveBeenCalledWith('/test-endpoint', {
      headers: { ...restHeaders, ...additionalHeaders },
    })
    expect(data).toEqual(mockData)
  })

  test('should handle error in GET request', async () => {
    const errorMessage = 'Network Error'
    const originalConsoleError = console.error
    console.error = jest.fn()

    jest
      .spyOn(axiosInstance, 'get')
      .mockRejectedValueOnce(new Error(errorMessage))

    await expect(
      restClient.get('/test-endpoint', {}, undefined, true)
    ).rejects.toThrow(errorMessage)

    console.error = originalConsoleError
  })

  test('returns the whole response of a GET request for a blob', async () => {
    const response = { data: new Blob(['file']), headers: {} }
    jest.spyOn(axiosInstance, 'get').mockResolvedValueOnce(response)

    const result = await restClient.get(
      '/test-endpoint',
      {},
      undefined,
      true,
      undefined,
      { responseType: 'blob' }
    )

    expect(axiosInstance.get).toHaveBeenCalledWith('/test-endpoint', {
      headers: restHeaders,
      responseType: 'blob',
    })
    expect(result).toBe(response)
  })

  test('reads the error message of a failed GET request for a blob', async () => {
    const originalConsoleError = console.error
    console.error = jest.fn()
    const error = new Error('Request failed')
    const data = new Blob()
    data.text = async () =>
      JSON.stringify({ error: { code: 'FORBIDDEN', message: 'Denied' } })
    error.response = { status: 403, data }
    jest.spyOn(axiosInstance, 'get').mockRejectedValueOnce(error)

    await expect(
      restClient.get('/test-endpoint', {}, undefined, true, undefined, {
        responseType: 'blob',
      })
    ).rejects.toMatchObject({ message: 'Denied' })

    console.error = originalConsoleError
  })

  test('gives the general error when a failed blob request is not JSON', async () => {
    const originalConsoleError = console.error
    console.error = jest.fn()
    const error = new Error('Request failed')
    const data = new Blob()
    data.text = async () => '<!DOCTYPE html><html>Server error</html>'
    error.response = { status: 500, data }
    jest.spyOn(axiosInstance, 'get').mockRejectedValueOnce(error)

    await expect(
      restClient.get('/test-endpoint', {}, undefined, true, undefined, {
        responseType: 'blob',
      })
    ).rejects.toMatchObject({
      message: 'An unknown error occurred',
      httpStatus: 500,
    })

    console.error = originalConsoleError
  })

  test('should make a DELETE request and return response', async () => {
    const mockData = { success: true }
    jest
      .spyOn(axiosInstance, 'delete')
      .mockResolvedValueOnce({ data: mockData })

    const data = await restClient.delete('/test-endpoint')

    expect(axiosInstance.delete).toHaveBeenCalledWith('/test-endpoint', {
      headers: restHeaders,
    })
    expect(data).toEqual(mockData)
  })
})
