import classNames from 'classnames'
import { Form } from 'react-bootstrap'
import { format } from 'util'

const getAccessibleLabel = (code) => format(t('Subquestion code %s'), code)

export const SubquestionCodeErrorMessage = ({ errorMessage, maxWidth }) => (
  <div className={'text-wrap d-block '} style={{ maxWidth: maxWidth }}>
    <Form.Text className="text-danger question-code-tag-error">
      {errorMessage}
    </Form.Text>
  </div>
)

export const SubquestionCodeInput = ({
  isSurveyActive,
  code,
  onChange,
  isColumnTitle = false,
  className = '',
}) => (
  <div className={classNames('question-code-container', className)}>
    {isSurveyActive ? (
      <div
        className="question-code-tag"
        style={isColumnTitle ? { marginLeft: '0px' } : undefined}
      >
        {code}
      </div>
    ) : (
      <input
        style={isColumnTitle ? { marginLeft: '0px' } : undefined}
        className="question-code-tag"
        type="text"
        autoComplete="off"
        aria-label={getAccessibleLabel(code)}
        value={code}
        onChange={onChange}
      />
    )}
  </div>
)

const fitHeightToContent = (textarea) => {
  textarea.style.height = 'auto'
  textarea.style.height = `${textarea.scrollHeight}px`
}

export const SubquestionRelevanceInput = ({
  code,
  relevance,
  onChange,
  className = '',
}) => (
  <div className={classNames('subquestion-relevance-container', className)}>
    <textarea
      className="subquestion-relevance"
      rows={1}
      placeholder="1"
      autoComplete="off"
      spellCheck={false}
      aria-label={format(t('Relevance equation of subquestion %s'), code)}
      title={t('Relevance equation')}
      value={relevance ?? ''}
      onFocus={(e) => fitHeightToContent(e.target)}
      onChange={(e) => {
        fitHeightToContent(e.target)
        onChange(e)
      }}
      onBlur={(e) => {
        e.target.style.height = ''
      }}
    />
  </div>
)
