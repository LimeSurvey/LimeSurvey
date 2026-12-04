import React from 'react'
import { act, renderHook } from '@testing-library/react'
import { QueryClientProvider } from '@tanstack/react-query'

import { queryClient } from 'queryClient'
import { NEW_OBJECT_ID_PREFIX, STATES } from 'helpers'
import { useOperationCallback } from 'hooks'

import { useSaveQuestionScripts } from './useSaveQuestionScripts'

// The real buffer and operation callbacks, only the server is left out:
// The test reports the patch result like useSurvey does after a save.
const renderSaveScripts = (question, handleUpdate = jest.fn()) =>
  renderHook(
    () => ({
      saveScripts: useSaveQuestionScripts(question, handleUpdate),
      ...useOperationCallback(),
    }),
    {
      wrapper: ({ children }) => (
        <QueryClientProvider client={queryClient}>
          {children}
        </QueryClientProvider>
      ),
    }
  )

const getBuffer = () => queryClient.getQueryData([STATES.BUFFER])

describe('useSaveQuestionScripts', () => {
  beforeEach(() => {
    queryClient.clear()
    // addToBuffer only runs with a loaded survey
    queryClient.setQueryData([STATES.SURVEY], { survey: { sid: 1 } })
    // An empty buffer, as in the editor: Without data, the buffer query would
    // load [] and drop the queued operations
    queryClient.setQueryData([STATES.BUFFER], [])
  })

  test('puts the changed scripts in the buffer and resolves once they are saved', async () => {
    const question = { qid: 12, l10ns: { en: { script: 'old' } } }
    const handleUpdate = jest.fn()
    const { result } = renderSaveScripts(question, handleUpdate)

    let saved = false
    let savePromise
    act(() => {
      savePromise = result.current
        .saveScripts({ en: 'new', de: 'neu' })
        .then(() => (saved = true))
    })

    expect(question.l10ns).toEqual({
      en: { script: 'new' },
      de: { script: 'neu' },
    })
    expect(handleUpdate).toHaveBeenCalledWith({ question })
    expect(getBuffer()).toEqual([
      expect.objectContaining({
        id: 12,
        entity: 'questionL10n',
        op: 'update',
        props: { en: { script: 'new' }, de: { script: 'neu' } },
      }),
    ])
    expect(saved).toBe(false)

    await act(async () => {
      result.current.triggerCallbacks(getBuffer(), { operationsApplied: 1 })
      await savePromise
    })
    expect(saved).toBe(true)
  })

  test('rejects and restores the old script when the server refuses the scripts', async () => {
    const question = { qid: 12, l10ns: { en: { script: 'old' } } }
    const { result } = renderSaveScripts(question)

    let outcome
    act(() => {
      outcome = result.current.saveScripts({ en: 'alert(1)' }).then(
        () => 'saved',
        () => 'failed'
      )
    })

    const operations = getBuffer()
    await act(async () => {
      result.current.triggerCallbacks(operations, {
        operationsApplied: 0,
        validationErrors: [{ ...operations[0] }],
      })
    })
    await expect(outcome).resolves.toBe('failed')
    expect(question.l10ns.en.script).toBe('old')
  })

  test('a title update of the question that finishes first does not count', async () => {
    const question = { qid: 12, l10ns: { en: { script: '' } } }
    const { result } = renderSaveScripts(question)

    let saved = false
    act(() => {
      result.current.saveScripts({ en: 'new' }).then(() => (saved = true))
    })

    // The title was sent before the script: Its patch finishes first
    await act(async () => {
      result.current.triggerCallbacks(
        [
          {
            id: 12,
            entity: 'questionL10n',
            op: 'update',
            props: { en: { question: 'Title' } },
          },
        ],
        { operationsApplied: 1 }
      )
    })
    expect(saved).toBe(false)

    await act(async () => {
      result.current.triggerCallbacks(getBuffer(), { operationsApplied: 1 })
    })
    expect(saved).toBe(true)
  })

  test('a new question is saved under its real id', async () => {
    const question = {
      qid: `${NEW_OBJECT_ID_PREFIX}1`,
      l10ns: { en: { script: '' } },
    }
    const { result } = renderSaveScripts(question)

    let saved = false
    act(() => {
      result.current.saveScripts({ en: 'new' }).then(() => (saved = true))
    })

    // Once the question is created, its operations carry the real id
    await act(async () => {
      result.current.triggerCallbacks([{ ...getBuffer()[0], id: 345 }], {
        operationsApplied: 1,
      })
    })
    expect(saved).toBe(true)
  })
})
