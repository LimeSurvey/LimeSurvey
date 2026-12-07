import { useBuffer, useOperationCallback } from 'hooks'
import { createBufferOperation, Entities, hasTempId, Operations } from 'helpers'

/**
 * Keeps the server's values of the script parts it refused. The question
 * shows the refused values, which stay in the buffer to be sent again, but
 * the script modal must count them as unsaved.
 *
 * @param {{scripts: Object<string, string>, sameScript?: boolean}} refused the server's values of the parts refused so far
 * @param {Object} save the finished save
 * @param {{scripts?: Object<string, string>, sameScript?: boolean}} save.changes the parts that were sent
 * @param {{scripts?: boolean, sameScript?: boolean}} save.saved true for each part the server saved
 * @param {{scripts: Object<string, string>, sameScript: boolean}} save.previous the server's values before the save
 * @returns {{scripts: Object<string, string>, sameScript?: boolean}} the server's values of the parts that are still refused
 */
export const updateRefusedScripts = (refused, { changes, saved, previous }) => {
  const scripts = { ...refused.scripts }
  Object.keys(changes.scripts ?? {}).forEach((code) => {
    if (saved.scripts) {
      delete scripts[code]
    } else {
      scripts[code] = previous.scripts[code]
    }
  })

  let sameScript = refused.sameScript
  if (changes.sameScript !== undefined) {
    sameScript = saved.sameScript ? undefined : previous.sameScript
  }
  return { scripts, sameScript }
}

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
