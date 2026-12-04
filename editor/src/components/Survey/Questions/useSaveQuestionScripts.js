import { useBuffer, useOperationCallback } from 'hooks'
import { createBufferOperation, Entities, hasTempId, Operations } from 'helpers'

// Every sent operation reports back: This only catches a save that is never sent
export const SCRIPT_SAVE_TIMEOUT = 60000

/**
 * Saves question scripts through the operations buffer, like the question
 * text, and tells when the server saved them.
 *
 * @param {Object} question the question, changed in place like for its texts
 * @param {function} handleUpdate updates the question in the survey
 * @returns {function(Object<string, string>): Promise<void>} gets the changed
 *   scripts per language code, resolves once the server saved them, rejects if
 *   it didn't
 */
export const useSaveQuestionScripts = (question, handleUpdate) => {
  const { addToBuffer } = useBuffer()
  const { subscribeToOperationFinish } = useOperationCallback()

  return (changedScripts) =>
    new Promise((resolve, reject) => {
      const l10nUpdate = {}
      const previousScripts = {}
      Object.entries(changedScripts).forEach(([lang, script]) => {
        if (!question.l10ns[lang]) {
          question.l10ns[lang] = {}
        }
        previousScripts[lang] = question.l10ns[lang].script ?? ''
        question.l10ns[lang].script = script
        l10nUpdate[lang] = { script }
      })

      // A refused save must not look saved when the modal opens again.
      // Scripts saved again meanwhile stay.
      const restorePreviousScripts = () => {
        Object.entries(previousScripts).forEach(([lang, script]) => {
          if (question.l10ns[lang]?.script === changedScripts[lang]) {
            question.l10ns[lang].script = script
          }
        })
        handleUpdate({ question })
      }

      let isSettled = false
      const settle = (done) => {
        if (isSettled) {
          return
        }
        isSettled = true
        clearTimeout(timeout)
        done()
      }
      const timeout = setTimeout(() => settle(reject), SCRIPT_SAVE_TIMEOUT)

      subscribeToOperationFinish({
        entity: Entities.questionL10n,
        operation: Operations.update,
        // A new question gets its real id once it's created: Then only the
        // scripts tell the operation apart
        id: hasTempId(question.qid?.toString()) ? undefined : question.qid,
        // Only the operation with these scripts: A title or help update of
        // the question that finishes first doesn't count
        match: (operation) =>
          Object.entries(changedScripts).every(
            ([lang, script]) => operation.props?.[lang]?.script === script
          ),
        callback: () => settle(resolve),
        onError: () =>
          settle(() => {
            restorePreviousScripts()
            reject()
          }),
      })

      handleUpdate({ question })
      addToBuffer(
        createBufferOperation(question.qid).questionL10n().update(l10nUpdate)
      )
    })
}
