import { getQuestionById, getSiteUrl, htmlToPlainText } from 'helpers'
import { TooltipContainer } from 'components'
import {
  containfilter,
  dateRangeFilter,
  multiSelectFilter,
  rangeFilter,
} from './filterTypes'

export const idColumnKey = 'id'
export const completedColumnKey = 'completed'

// The ID column fits its header and IDs of up to 8 digits: The table's default width
// of 200px left most of it empty. Widths are without the cell padding.
const ID_COLUMN_MIN_SIZE = 88
// The pin and sort icons and the resize handle at the header's right edge, plus a gap
const HEADER_ICONS_WIDTH = 44
// A generous character width of the header font, so that longer translations of "ID",
// e.g. "Identifiant (ID)", aren't cut off
const HEADER_CHARACTER_WIDTH = 9

/**
 * The default width of the ID column, as narrow as its header and IDs allow. It is also
 * the column's minimum, so the icons never cover the header; it can still be widened.
 * @param {string} headerText The translated header of the column.
 * @returns {number} The width in pixels, without the cell padding.
 */
export const getIdColumnSize = (headerText = '') =>
  Math.max(
    ID_COLUMN_MIN_SIZE,
    headerText.trim().length * HEADER_CHARACTER_WIDTH + HEADER_ICONS_WIDTH
  )

export const getInitialColumnVisibility = (columns) =>
  Object.fromEntries(
    columns
      .filter(({ meta }) => meta?.visibleByDefault === false)
      .map(({ id }) => [id, false])
  )

const createQuestionLabel = (question, language) => {
  const code = question?.title
  const text = htmlToPlainText(question?.l10ns?.[language]?.question)

  return code ? { code, text } : undefined
}

const createTimingColumn = (
  { fieldname, question: header, qid, type },
  survey
) => {
  const question =
    type === 'answer_time' && Array.isArray(survey.questionGroups)
      ? getQuestionById(qid, survey)?.question
      : undefined
  const questionLabel = createQuestionLabel(question, survey.language)

  return {
    id: fieldname,
    accessorKey: fieldname,
    header: questionLabel?.text ?? header,
    enableSorting: false,
    meta: {
      survey,
      keys: [fieldname],
      columnCategory: 'timing',
      questionLabel,
      title: questionLabel
        ? `${t('Question time')}: ${questionLabel.code}`
        : undefined,
      qid,
      timingType: type,
      visibleByDefault: false,
    },
  }
}

export const generateColumns = (surveyQuestions, survey, timingFields = []) => {
  const columns = []

  if (!survey.sid) {
    return []
  }

  const datestamp = survey.datestamp
  const idHeader = t('ID')
  const idColumnSize = getIdColumnSize(idHeader)

  columns.push({
    id: idColumnKey,
    accessorKey: idColumnKey,
    header: idHeader,
    size: idColumnSize,
    minSize: idColumnSize,
    meta: {
      survey,
      filterType: rangeFilter,
      keys: [idColumnKey],
    },
    filterFn: rangeFilter,
    props: {
      min: 0,
      type: 'number',
    },
  })

  columns.push({
    id: completedColumnKey,
    accessorKey: completedColumnKey,
    header: t('Completed'),
    meta: {
      survey,
      filterType: multiSelectFilter,
      answerOptions: [false, true],
      keys: [completedColumnKey],
    },
    filterFn: multiSelectFilter,
  })

  if (survey.saveQuotaExit) {
    columns.push({
      id: 'quotaExit',
      accessorKey: 'quotaExit',
      header: t('Quota exit'),
      cell: ({ getValue, row }) => {
        const quotaId = getValue()

        return quotaId ? (
          <TooltipContainer tip={row.original.quotaExitName}>
            <a
              href={getSiteUrl(
                `/quotas/editQuota/surveyid/${survey.sid}?quota_id=${quotaId}`
              )}
              target="_blank"
              rel="noopener noreferrer"
            >
              {quotaId}
            </a>
          </TooltipContainer>
        ) : null
      },
    })
  }

  if (survey?.hasTokens) {
    columns.push({
      id: 'token',
      accessorKey: 'token',
      header: t('Token'),
      meta: {
        keys: ['token'],
        filterType: containfilter,
      },
    })

    columns.push({
      id: 'firstName',
      accessorKey: 'firstName',
      header: t('First name'),
      meta: {
        keys: ['firstName'],
      },
    })

    columns.push({
      id: 'lastName',
      accessorKey: 'lastName',
      header: t('Last name'),
      meta: {
        keys: ['lastName'],
      },
    })

    columns.push({
      id: 'email',
      accessorKey: 'email',
      header: t('Email'),
      meta: {
        keys: ['email'],
      },
    })
  }

  columns.push({
    id: 'dateLastAction',
    accessorKey: 'dateLastAction',
    header: t('Date of last action'),
    meta: {
      survey,
      filterType: dateRangeFilter,
      keys: ['dateLastAction'],
    },
    filterFn: dateRangeFilter,
  })

  columns.push({
    id: 'seed',
    accessorKey: 'seed',
    header: t('Seed'),
    meta: {
      survey,
      filterType: rangeFilter,
      keys: ['seed'],
    },
    filterFn: rangeFilter,
  })

  columns.push({
    id: 'language',
    accessorKey: 'language',
    header: t('Language'),
    meta: {
      survey,
      filterType: multiSelectFilter,
      keys: ['language'],
      answerOptions: survey.languages,
    },
  })

  if (datestamp) {
    columns.push({
      id: 'submitDate',
      accessorKey: 'submitDate',
      header: t('Submit date'),
      meta: {
        survey,
        filterType: dateRangeFilter,
        keys: ['submitDate'],
      },
      filterFn: dateRangeFilter,
    })
  }

  columns.push(
    ...timingFields
      .filter(({ fieldname }) => fieldname)
      .map((field) => createTimingColumn(field, survey))
  )

  let questionsInfo = {}

  Object.entries(surveyQuestions).map(([key, value]) => {
    const { qid, sqid, actual_aid: aid } = value

    if (!questionsInfo[qid]) {
      const questionInfo = getQuestionById(qid, survey)

      questionsInfo[qid] = {
        question: questionInfo?.question,
        questionNumber: questionInfo?.questionNumber,
        keys: [key],
      }
    } else {
      questionsInfo[qid].keys.push(key)
      return
    }

    if (!questionsInfo[qid]) {
      // todo: handle this scenario properly.
      return
    }

    const question = questionsInfo[qid].question
    const questionNumber = questionsInfo[qid].questionNumber
    const questionLabel = createQuestionLabel(question, survey.language)

    columns.push({
      accessorKey: qid.toString(),
      id: qid.toString(),
      header: questionLabel?.text || questionLabel?.code || '',
      meta: {
        question,
        questionNumber,
        language: survey.language,
        filterType: null,
        qid,
        sqid,
        aid,
        title: question?.title,
        questionLabel,
        keys: questionsInfo[qid].keys,
      },
    })
  })

  return columns
}
