import {
  getQuestionTypeInfo,
  isQuestionWithAnswers,
  isQuestionWithSubquestions,
} from 'components'
import {
  dayJsHelper,
  getAnswerById,
  getAnswerByProperty,
  getSubquestionById,
  getSubquestionByProperty,
  isRankingQuestion,
  htmlToPlainText,
  OTHER_CODE,
} from 'helpers'
import { cloneDeep } from 'lodash'

// Builds the table rows of the responses, with their dates in the given dayjs date format
export const generateData = (
  responses,
  language,
  generatedColumns,
  dateFormat = 'MM-DD-YYYY'
) => {
  const data = []
  const questions = {}
  const formatDate = (date) =>
    date ? dayJsHelper(date).format(`${dateFormat} HH:mm:ss`) : 'N/A'

  responses.forEach((response, index) => {
    data.push({
      ...response.timings,
      language: response.language,
      id: response.id,
      seed: response.seed,
      token: response.token,
      firstName: response.firstName,
      lastName: response.lastName,
      email: response.email,
      quotaExit: response.quotaExit,
      quotaExitName: response.quotaExitName,
      dateLastAction: formatDate(response.dateLastAction),
      startDate: formatDate(response.startDate),
      submitDate: formatDate(response.submitDate),
      ipAddr: response.ipAddr,
      refUrl: response.refUrl,
      completed: response.completed
        ? 'ri-check-line text-success'
        : 'ri-close-large-line text-danger',
      answer: {},
      meta: {},
    })

    Object.entries(response.answers).forEach(([, _answer]) => {
      const answer = cloneDeep(_answer)
      let { value, qid, sqid, actual_aid, subquestion1, subquestion2 } = answer
      let question =
        questions[qid] ||
        generatedColumns?.find(
          (col) => col.accessorKey?.toString() === qid?.toString()
        )?.meta?.question

      if (!question) {
        data[index][qid] = []
        return
      }

      questions[qid] = question
      data[index][qid] ??= []
      data[index].answer[qid] ??= []

      if (
        question.questionThemeName === getQuestionTypeInfo().FILE_UPLOAD.theme
      ) {
        handleFileUploadQuestionType(
          answer.key,
          data,
          value,
          qid,
          index,
          response
        )
        return
      }

      const cell = data[index][qid]
      const questionAnswer =
        getAnswerById(actual_aid, question).answer ??
        getAnswerByProperty(answer.value, 'code', question).answer // answer.value is the answer code
      let questionSubquestion =
        getSubquestionById(sqid, question).subquestion ??
        getSubquestionByProperty(answer.aid, 'title', question).subquestion
      const hasAnswersOrSubquestions =
        isQuestionWithAnswers(question.questionThemeName) ||
        isQuestionWithSubquestions(question.questionThemeName)
      const maybeComment =
        !answer.actual_aid && !answer.sqid && answer.key?.includes('comment')
      const maybeOther =
        !answer.actual_aid && !answer.sqid && answer.key?.endsWith('other')
      const isOtherChecked =
        !answer.actual_aid &&
        !answer.sqid &&
        answer.key?.endsWith('_Cotherchecked')

      answer.aid = actual_aid
      // When "Other" is selected in single-choice, value is '-oth-' but has no real aid
      if (!answer.aid && answer.value === OTHER_CODE) {
        answer.aid = OTHER_CODE
      }
      const idName = isQuestionWithAnswers(question.questionThemeName)
        ? 'aid'
        : 'sqid'

      if (isRankingQuestion(question.questionThemeName)) {
        handleRankingQuestionType(
          answer,
          value,
          qid,
          index,
          response,
          cell,
          question,
          language
        )
        return
      }
      if (
        !questionAnswer &&
        !questionSubquestion &&
        !hasAnswersOrSubquestions
      ) {
        cell.push({
          value: htmlToPlainText(value),
          key: answer.key,
          aid: answer.actual_aid,
          [idName]: answer[idName],
          responseId: response.id,
        })
      } else {
        if (isOtherChecked) {
          const otherItem = getMultipleChoiceOtherItem(
            cell,
            idName,
            response,
            question
          )
          otherItem.checked = value === 'Y'
          otherItem.otherChecked = { value, key: answer.key }
        } else if (maybeOther) {
          if (isQuestionWithAnswers(question.questionThemeName)) {
            // Single-choice: this is the Other text field ? attach to the '-oth-' cell item.
            // If no such item exists (e.g. dropdown where main field is blank), promote it.
            let otherItem = cell.find((c) => c.aid === OTHER_CODE)
            if (!otherItem) {
              const candidate = cell.find(
                (c) => !c.aid && c.value === OTHER_CODE
              )
              if (candidate) {
                candidate.aid = OTHER_CODE
                otherItem = candidate
              }
            }
            if (otherItem) {
              otherItem.otherText = { value, key: answer.key }
              if (value) {
                otherItem.answerTitle = value
                otherItem.value = value
              }
            }
          } else {
            // Multiple-choice: value IS the text the respondent typed; non-empty means checked
            const otherItem = getMultipleChoiceOtherItem(
              cell,
              idName,
              response,
              question
            )
            otherItem.value = value
            otherItem.key = answer.key
            otherItem.otherText = { value, key: answer.key }
            if (!otherItem.otherChecked) {
              otherItem.checked = !!value
            }
          }
        } else if (maybeComment) {
          value = !questionAnswer
            ? htmlToPlainText(value)
            : htmlToPlainText(questionAnswer?.l10ns[language]?.answer)

          if (!cell.length) {
            cell.push({
              value: `✖ ${t('No answer')}`,
              key: answer.key,
              aid: answer.actual_aid,
              [idName]: answer[idName],
            })
          }

          cell[cell.length - 1].comment = {
            value,
            key: answer.key,
            // comments does not include aid or sqid, so we should keep the main answer's aid or sqid (which is [cell.length - 1]).
            // note: it might not be used at all anyways and might be removed later.
            [idName]: cell[cell.length - 1][idName],
          }
        } else {
          // this is to checkbox of the other option in response preview.
          if (!answer.aid && answer.value === OTHER_CODE) {
            answer.aid = OTHER_CODE
          }

          cell.push({
            value: value,
            key: answer.key,
            aid: answer.actual_aid,
            [idName]: answer[idName],
            qid: answer[idName],
            checked: value ? true : false,
            responseId: response.id,
            questionThemeName: question.questionThemeName,
            subquestionTitle:
              htmlToPlainText(questionSubquestion?.l10ns[language]?.question) ||
              value,
            answerTitle:
              htmlToPlainText(questionAnswer?.l10ns[language]?.answer) || value,
            subquestion1: htmlToPlainText(subquestion1),
            subquestion2: htmlToPlainText(subquestion2),
          })
        }
      }

      answer.aid = actual_aid
      delete answer.question

      data[index].answer[qid].push(answer)
    })
  })

  return data
}

const getMultipleChoiceOtherItem = (cell, idName, response, question) => {
  let otherItem = cell.find((c) => c.qid === OTHER_CODE)
  if (!otherItem) {
    otherItem = {
      value: '',
      key: '',
      aid: null,
      [idName]: OTHER_CODE,
      qid: OTHER_CODE,
      checked: false,
      responseId: response.id,
      questionThemeName: question.questionThemeName,
    }
    cell.push(otherItem)
  }
  return otherItem
}

const handleFileUploadQuestionType = (
  key = '',
  data,
  value,
  qid,
  index,
  response
) => {
  if (key.endsWith('filecount') || !value) {
    return
  }

  try {
    const filesInfo = JSON.parse(value) || []
    data[index][qid] = []
    data[index].meta[qid] = filesInfo

    let hasFiles = false
    filesInfo.forEach(({ name, size, title, comment, isDeleted }) => {
      const approxFileSizeInMB = (size / 1000).toFixed(1)
      hasFiles = hasFiles || !isDeleted

      data[index][qid].push({
        name,
        key,
        size,
        title,
        comment,
        approxFileSizeInMB,
        responseId: response.id,
        isDeleted,
      })
    })

    data[index].hasFiles = hasFiles
  } catch (error) {
    // eslint-disable-next-line no-console
    console.error('Error parsing file upload value:', error)
  }
}

const handleRankingQuestionType = (
  answer,
  value,
  qid,
  index,
  response,
  cell,
  question,
  language
) => {
  let values = []
  try {
    const parsed = JSON.parse(value)
    values = Array.isArray(parsed) ? parsed : []
  } catch (error) {
    //
  }

  values.forEach((subquestionTitle) => {
    const questionSubquestion = getSubquestionByProperty(
      subquestionTitle,
      'title',
      question
    ).subquestion

    cell.push({
      value: subquestionTitle,
      key: answer.key,
      aid: answer.actual_aid,
      qid: questionSubquestion?.qid ?? '',
      checked: subquestionTitle ? true : false,
      responseId: response.id,
      questionThemeName: question.questionThemeName,
      subquestionTitle:
        htmlToPlainText(questionSubquestion?.l10ns[language]?.question) ||
        subquestionTitle,
    })
  })
}
