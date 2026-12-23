import { flexRender } from '@tanstack/react-table'
import { isArrayQuestion } from 'helpers'
import { getPluginCellComponent } from 'components/QuestionTypes/getQuestionComponent'
import { completedColumnKey, renderCellText } from '../../utils'
import { Badge } from 'react-bootstrap'

/**
 * A cell of the responses table: The answers of a question as text, or as the component of a question type
 * added by a plugin shows them (see getPluginCellComponent()).
 * @param {Object} props
 * @param {Object} props.cell The cell of the table
 * @param {Object} [props.question] The question of the column
 * @param {string} props.baseLanguage The base language of the survey
 */
export const TableCell = ({ cell, question = {}, baseLanguage }) => {
  const cellValue = cell.getContext().getValue()
  let value = ''
  const PluginCell = Array.isArray(cellValue)
    ? getPluginCellComponent(
        question?.questionThemeName ?? cellValue[0]?.questionThemeName
      )
    : undefined

  if (PluginCell) {
    value = <PluginCell values={cellValue} question={question} />
  } else if (typeof cellValue === 'object') {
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
              value,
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
