import { useBuffer, useOperationCallback } from 'hooks'
import { createBufferOperation, Entities, hasTempId, Operations } from 'helpers'

/**
 * Saves question scripts and "Use for all languages" through the operations
 * buffer, like the question text, and tells which of them the server saved.
 * A refused change stays in the question and in the buffer, marked as error,
 * like every failed update: The next save of the question sends it again.
 *
 * @param {Object} question the question, changed in place like for its texts
 * @param {function} handleUpdate updates the question in the survey
 * @returns {function({scripts?: Object<string, string>, sameScript?: boolean}): Promise<{scripts?: boolean, sameScript?: boolean}>}
 *   gets the changed scripts per language code and the changed "Use for all
 *   languages", resolves once the server answered: true for each part it
 *   saved, false for each part it refused
 */
export const useSaveQuestionScripts = (question, handleUpdate) => {
  const { addToBuffer } = useBuffer()
  const { subscribeToOperationFinish } = useOperationCallback()

  // Resolves with true once the server saved the operation, false if it
  // refused it. Every sent operation reports back, so there is no timeout.
  const waitForOperation = (entity, match) =>
    new Promise((resolve) => {
      subscribeToOperationFinish({
        entity,
        operation: Operations.update,
        id: hasTempId(question.qid?.toString()) ? undefined : question.qid,
        match,
        callback: () => resolve(true),
        onError: () => resolve(false),
      })
    })

  const saveScripts = (scripts) => {
    const l10nUpdate = {}
    Object.entries(scripts).forEach(([lang, script]) => {
      if (!question.l10ns[lang]) {
        question.l10ns[lang] = {}
      }
      question.l10ns[lang].script = script
      l10nUpdate[lang] = { script }
    })

    return {
      part: 'scripts',
      saved: waitForOperation(Entities.questionL10n, (operation) =>
        Object.entries(scripts).every(
          ([lang, script]) => operation.props?.[lang]?.script === script
        )
      ),
      operation: createBufferOperation(question.qid)
        .questionL10n()
        .update(l10nUpdate),
    }
  }

  const saveSameScript = (sameScript) => {
    question.sameScript = sameScript

    return {
      part: 'sameScript',
      saved: waitForOperation(
        Entities.question,
        (operation) => operation.props?.sameScript === sameScript
      ),
      operation: createBufferOperation(question.qid)
        .question()
        .update({ sameScript }),
    }
  }

  return async ({ scripts = {}, sameScript } = {}) => {
    const saves = []
    if (Object.keys(scripts).length) {
      saves.push(saveScripts(scripts))
    }
    if (sameScript !== undefined) {
      saves.push(saveSameScript(sameScript))
    }

    handleUpdate({ question })
    saves.forEach(({ operation }) => addToBuffer(operation))

    const results = await Promise.all(saves.map(({ saved }) => saved))
    return Object.fromEntries(saves.map(({ part }, i) => [part, results[i]]))
  }
}
