import { useState } from 'react'

import { useBuffer, useOperationCallback } from 'hooks'
import { createBufferOperation, Entities, hasTempId, Operations } from 'helpers'

const scriptKey = (code) => `script.${code}`
const SAME_SCRIPT_KEY = 'sameScript'

/**
 * Saves question scripts and "Use for all languages" through the operations
 * buffer, like the question text, and tells which of them the server saved.
 * A refused change stays in the question and in the buffer, marked as error,
 * like every failed update: The next save of the question sends it again.
 *
 * @param {Object} question the question, changed in place like for its texts
 * @param {function} handleUpdate updates the question in the survey
 * @returns {{
 *   saveScripts: function({scripts?: Object<string, string>, sameScript?: boolean}): Promise<{scripts?: boolean, sameScript?: boolean}>,
 *   getServerScript: function(string): string,
 *   serverSameScript: boolean,
 * }} saveScripts gets the changed scripts per language code and the changed
 *   "Use for all languages", and resolves once the server answered: true for
 *   each part it saved, false for each part it refused. getServerScript gives
 *   the script the server has for a language code, serverSameScript the
 *   server's "Use for all languages".
 */
export const useSaveQuestionScripts = (question, handleUpdate) => {
  const { addToBuffer, canAddToBuffer } = useBuffer()
  const { subscribeToOperationFinish } = useOperationCallback()
  const [serverValues, setServerValues] = useState({})

  const getScript = (code) => question.l10ns?.[code]?.script || ''
  const getSameScript = () => Boolean(question.sameScript)

  const subscribe = ({ entity, match }, callback, onError) =>
    subscribeToOperationFinish({
      entity,
      operation: Operations.update,
      id: hasTempId(question.qid?.toString()) ? undefined : question.qid,
      match,
      callback,
      onError,
    })

  // Resolves with true once the server saved the parts, false if it refused
  // them. They are sent in one operation, which must have all of them: An
  // older retry of one part isn't this save. Every sent operation reports
  // back, so there is no timeout.
  const waitForParts = (parts) =>
    new Promise((resolve) => {
      subscribe(
        {
          entity: parts[0].entity,
          match: (operation) => parts.every((part) => part.match(operation)),
        },
        () => resolve(true),
        () => resolve(false)
      )
    })

  const keepServerValues = (parts) =>
    setServerValues((current) => {
      const next = { ...current }
      parts.forEach((part) => {
        if (!(part.key in next)) {
          next[part.key] = part.previous
        }
      })
      return next
    })

  // The server has the part's value now: It only differs while the question
  // was changed again since
  const setServerValue = (part) =>
    setServerValues((current) => {
      const next = { ...current }
      if (part.getValue() === part.value) {
        delete next[part.key]
      } else {
        next[part.key] = part.value
      }
      return next
    })

  // The buffer sends a refused value again with the next save of the
  // question. Watched as long as the question has that value.
  const watchRetry = (part) =>
    subscribe(
      part,
      () => setServerValue(part),
      () => {
        if (part.getValue() === part.value) {
          watchRetry(part)
        }
      }
    )

  const scriptParts = (scripts) =>
    Object.entries(scripts).map(([code, script]) => ({
      key: scriptKey(code),
      value: script,
      previous: getScript(code),
      getValue: () => getScript(code),
      entity: Entities.questionL10n,
      match: (operation) => operation.props?.[code]?.script === script,
    }))

  const sameScriptPart = (sameScript) => ({
    key: SAME_SCRIPT_KEY,
    value: sameScript,
    previous: getSameScript(),
    getValue: getSameScript,
    entity: Entities.question,
    match: (operation) => operation.props?.sameScript === sameScript,
  })

  const saveScripts = async ({ scripts = {}, sameScript } = {}) => {
    // Each changed part of the save: All scripts are sent in one operation,
    // so they are saved or refused together
    const saves = []
    if (Object.keys(scripts).length) {
      saves.push({
        name: 'scripts',
        parts: scriptParts(scripts),
        apply: () =>
          Object.entries(scripts).forEach(([lang, script]) => {
            if (!question.l10ns[lang]) {
              question.l10ns[lang] = {}
            }
            question.l10ns[lang].script = script
          }),
        operation: createBufferOperation(question.qid)
          .questionL10n()
          .update(
            Object.fromEntries(
              Object.entries(scripts).map(([lang, script]) => [
                lang,
                { script },
              ])
            )
          ),
      })
    }
    if (sameScript !== undefined) {
      saves.push({
        name: 'sameScript',
        parts: [sameScriptPart(sameScript)],
        apply: () => (question.sameScript = sameScript),
        operation: createBufferOperation(question.qid)
          .question()
          .update({ sameScript }),
      })
    }

    // Without the permission the buffer refuses the changes and nothing would
    // answer: Refused right away, the question stays unchanged
    if (!saves.every(({ operation }) => canAddToBuffer(operation))) {
      return Object.fromEntries(saves.map(({ name }) => [name, false]))
    }

    // Subscribed before the operations go to the buffer
    const results = saves.map(({ parts }) => waitForParts(parts))
    keepServerValues(saves.flatMap(({ parts }) => parts))

    saves.forEach(({ apply }) => apply())
    handleUpdate({ question })
    saves.forEach(({ operation }) => addToBuffer(operation))

    const saved = await Promise.all(results)
    saves.forEach(({ parts }, i) =>
      parts.forEach((part) =>
        saved[i] ? setServerValue(part) : watchRetry(part)
      )
    )
    return Object.fromEntries(saves.map(({ name }, i) => [name, saved[i]]))
  }

  return {
    saveScripts,
    getServerScript: (code) => serverValues[scriptKey(code)] ?? getScript(code),
    serverSameScript: serverValues[SAME_SCRIPT_KEY] ?? getSameScript(),
  }
}
