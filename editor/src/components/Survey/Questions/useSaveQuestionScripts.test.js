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
      ...useSaveQuestionScripts(question, handleUpdate),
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
    // The buffer only takes changes the user may make
    queryClient.setQueryData(
      ['appState', STATES.HAS_SURVEY_UPDATE_PERMISSION],
      true
    )
  })

  test('without permission, refuses at once and leaves the question unchanged', async () => {
    queryClient.setQueryData(
      ['appState', STATES.HAS_SURVEY_UPDATE_PERMISSION],
      false
    )
    const question = {
      qid: 12,
      sameScript: false,
      l10ns: { en: { script: 'old' } },
    }
    const handleUpdate = jest.fn()
    const { result } = renderSaveScripts(question, handleUpdate)

    let outcome
    act(() => {
      outcome = result.current.saveScripts({
        scripts: { en: 'new' },
        sameScript: true,
      })
    })

    await expect(outcome).resolves.toEqual({
      scripts: false,
      sameScript: false,
    })
    expect(question).toEqual({
      qid: 12,
      sameScript: false,
      l10ns: { en: { script: 'old' } },
    })
    expect(handleUpdate).not.toHaveBeenCalled()
    expect(getBuffer()).toEqual([])
    expect(result.current.getServerScript('en')).toBe('old')
  })

  test('puts the changed scripts in the buffer and resolves once they are saved', async () => {
    const question = { qid: 12, l10ns: { en: { script: 'old' } } }
    const handleUpdate = jest.fn()
    const { result } = renderSaveScripts(question, handleUpdate)

    let saved = false
    let savePromise
    act(() => {
      savePromise = result.current
        .saveScripts({ scripts: { en: 'new', de: 'neu' } })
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

  test('reports a refused script and keeps it, like every failed update', async () => {
    const question = { qid: 12, l10ns: { en: { script: 'old' } } }
    const { result } = renderSaveScripts(question)

    let outcome
    act(() => {
      outcome = result.current.saveScripts({ scripts: { en: 'alert(1)' } })
    })

    const operations = getBuffer()
    await act(async () => {
      result.current.triggerCallbacks(operations, {
        operationsApplied: 0,
        validationErrors: [{ ...operations[0] }],
      })
    })
    await expect(outcome).resolves.toEqual({ scripts: false })
    expect(question.l10ns.en.script).toBe('alert(1)')
  })

  test('a title update of the question that finishes first does not count', async () => {
    const question = { qid: 12, l10ns: { en: { script: '' } } }
    const { result } = renderSaveScripts(question)

    let saved = false
    act(() => {
      result.current
        .saveScripts({ scripts: { en: 'new' } })
        .then(() => (saved = true))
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
      result.current
        .saveScripts({ scripts: { en: 'new' } })
        .then(() => (saved = true))
    })

    // Once the question is created, its operations carry the real id
    await act(async () => {
      result.current.triggerCallbacks([{ ...getBuffer()[0], id: 345 }], {
        operationsApplied: 1,
      })
    })
    expect(saved).toBe(true)
  })

  describe('Use for all languages', () => {
    test('is saved as a question update', async () => {
      const question = { qid: 12, sameScript: false, l10ns: {} }
      const { result } = renderSaveScripts(question)

      let saved = false
      act(() => {
        result.current
          .saveScripts({ sameScript: true })
          .then(() => (saved = true))
      })

      expect(question.sameScript).toBe(true)
      expect(getBuffer()).toEqual([
        expect.objectContaining({
          id: 12,
          entity: 'question',
          op: 'update',
          props: { sameScript: true },
        }),
      ])

      await act(async () => {
        result.current.triggerCallbacks(getBuffer(), { operationsApplied: 1 })
      })
      expect(saved).toBe(true)
    })

    test('with scripts, the save waits for both', async () => {
      const question = { qid: 12, sameScript: false, l10ns: {} }
      const { result } = renderSaveScripts(question)

      let saved = false
      act(() => {
        result.current
          .saveScripts({ scripts: { en: 'new' }, sameScript: true })
          .then(() => (saved = true))
      })

      const [l10nOperation, questionOperation] = getBuffer()
      expect(l10nOperation.entity).toBe('questionL10n')
      expect(questionOperation.entity).toBe('question')

      await act(async () => {
        result.current.triggerCallbacks([l10nOperation], {
          operationsApplied: 1,
        })
      })
      expect(saved).toBe(false)

      await act(async () => {
        result.current.triggerCallbacks([questionOperation], {
          operationsApplied: 1,
        })
      })
      expect(saved).toBe(true)
    })

    test('reports when the server refuses it, and keeps the change', async () => {
      const question = { qid: 12, sameScript: false, l10ns: {} }
      const { result } = renderSaveScripts(question)

      let outcome
      act(() => {
        outcome = result.current.saveScripts({ sameScript: true })
      })

      const operations = getBuffer()
      await act(async () => {
        result.current.triggerCallbacks(operations, {
          operationsApplied: 0,
          validationErrors: [{ ...operations[0] }],
        })
      })
      await expect(outcome).resolves.toEqual({ sameScript: false })
      expect(question.sameScript).toBe(true)
    })
  })

  describe("the server's values", () => {
    const refuse = (result, operations) =>
      act(async () => {
        result.current.triggerCallbacks(operations, {
          operationsApplied: 0,
          validationErrors: operations.map((operation) => ({ ...operation })),
        })
      })

    const apply = (result, operations) =>
      act(async () => {
        result.current.triggerCallbacks(operations, { operationsApplied: 1 })
      })

    test("are the question's values when nothing was refused", async () => {
      const question = {
        qid: 12,
        sameScript: true,
        l10ns: { en: { script: 'en' } },
      }
      const { result } = renderSaveScripts(question)

      expect(result.current.getServerScript('en')).toBe('en')
      expect(result.current.getServerScript('de')).toBe('')
      expect(result.current.serverSameScript).toBe(true)
    })

    test('keep the previous values of refused parts', async () => {
      const question = { qid: 12, sameScript: false, l10ns: {} }
      question.l10ns.en = { script: 'old' }
      const { result } = renderSaveScripts(question)

      act(() => {
        result.current.saveScripts({
          scripts: { en: 'new' },
          sameScript: true,
        })
      })
      await refuse(result, getBuffer())

      expect(question.l10ns.en.script).toBe('new')
      expect(result.current.getServerScript('en')).toBe('old')
      expect(result.current.serverSameScript).toBe(false)

      // Refused again: The server still has the first value
      act(() => {
        result.current.saveScripts({ scripts: { en: 'newer' } })
      })
      await refuse(result, [getBuffer().at(-1)])
      expect(result.current.getServerScript('en')).toBe('old')
    })

    test('follow a refused value that the buffer sends again', async () => {
      const question = { qid: 12, l10ns: { en: { script: 'old' } } }
      const { result } = renderSaveScripts(question)

      act(() => {
        result.current.saveScripts({ scripts: { en: 'new' } })
      })
      const [operation] = getBuffer()
      await refuse(result, [operation])

      // Sent again with a title change, refused again
      const retry = {
        ...operation,
        props: { en: { script: 'new', question: 'Title' } },
      }
      await refuse(result, [retry])
      expect(result.current.getServerScript('en')).toBe('old')

      // Sent once more, saved
      await apply(result, [retry])
      expect(result.current.getServerScript('en')).toBe('new')
    })

    test('an older retry of one language is not the answer to a save of more', async () => {
      const question = { qid: 12, l10ns: { en: { script: 'old' } } }
      const { result } = renderSaveScripts(question)

      act(() => {
        result.current.saveScripts({ scripts: { en: 'new' } })
      })
      const [olderOperation] = getBuffer()
      await refuse(result, [olderOperation])

      let outcome
      act(() => {
        outcome = result.current.saveScripts({
          scripts: { en: 'new', de: 'neu' },
        })
      })
      // The older retry, with English only, is refused again
      await refuse(result, [olderOperation])

      await apply(result, [
        {
          ...olderOperation,
          props: { en: { script: 'new' }, de: { script: 'neu' } },
        },
      ])
      await expect(outcome).resolves.toEqual({ scripts: true })
      expect(result.current.getServerScript('en')).toBe('new')
      expect(result.current.getServerScript('de')).toBe('neu')
    })

    test('a retry saved after a newer change keeps that change unsaved', async () => {
      const question = { qid: 12, sameScript: false, l10ns: {} }
      const { result } = renderSaveScripts(question)

      act(() => {
        result.current.saveScripts({ sameScript: true })
      })
      const [operation] = getBuffer()
      await refuse(result, [operation])

      question.sameScript = false
      await apply(result, [operation])
      expect(result.current.serverSameScript).toBe(true)
    })
  })
})
