import classNames from 'classnames'
import { isString } from 'lodash'

import { EditableImage } from 'components/EditableImage/EditableImage'
import { ContentEditor, DropZone } from 'components/UIComponents'
import { CloseCircleFillIcon, DragIcon } from 'components/icons'
import {
  useToggleQuestionCodes,
  useToggleSubquestionRelevance,
  useAppState,
} from 'hooks'
import { STATES } from 'helpers'
import {
  SubquestionCodeInput,
  SubquestionRelevanceInput,
} from '../subquestionCodeComponents'
// Todo: handle switching between image and text using attributes.
export const RankingQuestionSubquestion = ({
  subquestion,
  qid,
  onChange = () => {},
  isFocused,
  provided = {},
  handleRemovingSubquestions,
  handleCodeUpdate,
  index,
  title,
  relevance,
  handleRelevanceUpdate = () => {},
}) => {
  const { areCodesVisible } = useToggleQuestionCodes()
  const { isRelevanceVisible } = useToggleSubquestionRelevance()
  const [isSurveyActive] = useAppState(STATES.IS_SURVEY_ACTIVE)

  const handleSubquestionUpdate = (value) => {
    onChange(value)
  }

  return (
    <div className="d-flex align-items-center position-relative remove-option-button-parent">
      <div
        className={classNames('cursor-pointer remove-option-button me-1', {
          'd-none': !isFocused,
        })}
        onClick={() => handleRemovingSubquestions(qid)}
      >
        <CloseCircleFillIcon className="text-danger fill-current" />
      </div>
      <div
        {...provided.dragHandleProps}
        className={classNames({
          'disabled opacity-0': !provided.dragHandleProps,
        })}
      >
        <DragIcon className="text-secondary fill-current me-3" />
      </div>
      <div className="d-flex align-items-center ">
        {!subquestion?.preview && isString(subquestion) && (
          <div className="d-flex align-items-center gap-3">
            {isFocused && areCodesVisible && (
              <SubquestionCodeInput
                isSurveyActive={isSurveyActive}
                code={title}
                onChange={(e) => handleCodeUpdate(e.target.value, index)}
              />
            )}
            <ContentEditor
              update={handleSubquestionUpdate}
              value={subquestion}
              placeholder={t('Add text here...')}
              showToolbar={true}
            />
            {isFocused && isRelevanceVisible && (
              <SubquestionRelevanceInput
                code={title}
                relevance={relevance}
                onChange={(e) => handleRelevanceUpdate(e.target.value)}
              />
            )}
          </div>
        )}
        {isFocused && !subquestion && process.env.REACT_APP_DEV_MODE && (
          <div>{t('OR')}</div>
        )}
        {isFocused &&
          !subquestion.length &&
          !subquestion.preview &&
          process.env.REACT_APP_DEV_MODE && (
            <DropZone
              onReaderResult={handleSubquestionUpdate}
              image={subquestion.preview}
            />
          )}
        {subquestion?.preview && (
          <EditableImage
            imageSrc={subquestion}
            width={'200px'}
            showControllers={isFocused}
            handleRemoveImage={() => handleSubquestionUpdate('')}
            imageName={title}
          />
        )}
      </div>
    </div>
  )
}
