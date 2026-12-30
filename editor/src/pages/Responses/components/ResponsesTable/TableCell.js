import { flexRender } from '@tanstack/react-table'
import {
  QT_D_DATE,
  STATES,
  dayJsHelper,
  getDateQuestionSettings,
  isArrayQuestion,
} from 'helpers'
import { useAppState } from 'hooks'
import { completedColumnKey, renderCellText } from '../../utils'
import { Badge } from 'react-bootstrap'

// A date answer in the question's date format, or the survey's when the question has none
const DateAnswer = ({ value, question, language, surveyDateFormat }) => {
  const [siteSettings] = useAppState(STATES.SITE_SETTINGS)
  const { format } = getDateQuestionSettings(
    question,
    language,
    surveyDateFormat,
    siteSettings?.dateFormats
  )

  // UTC, so that daylight saving time can't shift the stored time
  return format ? dayJsHelper.utc(value).format(format) : value
}

export const TableCell = ({
  cell,
  question = {},
  baseLanguage,
  surveyDateFormat,
}) => {
  const cellValue = cell.getContext().getValue()
  // Only question columns hold answer arrays, other columns render their own values
  const isQuestionColumn = Boolean(cell.column.columnDef?.meta?.question)
  let value = ''

  if (isQuestionColumn && Array.isArray(cellValue)) {
    value = cellValue?.map(
      (
        {
          value,
          comment,
          subquestionTitle,
          answerTitle,
          questionThemeName,
          checked,
          key,
          subquestion1,
          subquestion2,
        },
        index
      ) => {
        if (value === '-oth-') {
          return <></>
        }

        return (
          <Badge
            key={`cell-value-${index}${cell.column.id}`}
            className={
              isArrayQuestion(questionThemeName)
                ? 'array-response-badge'
                : undefined
            }
          >
            {renderCellText({
              value:
                value && question.type === QT_D_DATE ? (
                  <DateAnswer
                    value={value}
                    question={question}
                    language={baseLanguage}
                    surveyDateFormat={surveyDateFormat}
                  />
                ) : (
                  value
                ),
              comment,
              subquestionTitle,
              answerTitle,
              questionThemeName,
              checked,
              index,
              key,
              question,
              baseLanguage,
              subquestion1,
              subquestion2,
            })}
          </Badge>
        )
      }
    )
  } else {
    value = flexRender(cell.column.columnDef.cell, cell.getContext())
  }

  return cell.column.id === completedColumnKey ? (
    <i className={cell.getContext().getValue()}></i>
  ) : (
    <>{value}</>
  )
}
