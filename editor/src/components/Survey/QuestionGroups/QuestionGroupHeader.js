import { useEffect, useMemo, useState } from 'react'
import { useParams } from 'react-router-dom'
import { Button } from 'react-bootstrap'
import classNames from 'classnames'

import {
  createBufferOperation,
  getQuestionGroupMenuItems,
  hasTempId,
  L10ns,
  getSiteUrl,
  STATES,
} from 'helpers'
import { useAppState, useBuffer, useQuestionGroupPermissions } from 'hooks'
import { ContentEditor } from 'components/UIComponents'
import { Dropdown } from 'components/UIComponents/Dropdown/Dropdown'
import { ReactComponent as DownArrow } from 'assets/icons/down-arrow.svg'
import { EyeIcon } from 'components/icons'

import { TestValidation } from './QuestionGroupSchema'

export const QuestionGroupHeader = ({
  titleRef,
  questionGroup,
  duplicateGroup,
  deleteGroup,
  handleFocusGroup,
  setShowQuestions,
  showQuestions,
  handleUpdate,
  language,
  onErrors,
  questionsLength = 0,
  isFocused,
}) => {
  const [errors, setErrors] = useState('')
  const { surveyId } = useParams()
  const { addToBuffer } = useBuffer()

  const [isSurveyActive] = useAppState(STATES.IS_SURVEY_ACTIVE, false)
  const { mayDuplicate, mayDelete } = useQuestionGroupPermissions()

  const menuItems = getQuestionGroupMenuItems({
    onDuplicate: () => duplicateGroup(),
    onDelete: () => deleteGroup(),
    isSurveyActive,
    mayDuplicate,
    mayDelete,
  })

  const openQuestionGroupPreview = () => {
    const previewUrl = getSiteUrl(
      `/survey/index/action/previewgroup/sid/${surveyId}/gid/${questionGroup.gid}/lang/${language}`
    )
    window.open(previewUrl, '_blank')
  }

  const focusTitle = useMemo(
    () => isFocused && hasTempId(questionGroup.gid),
    [isFocused]
  )

  const updateTitle = (groupName) => {
    const operation = createBufferOperation(questionGroup.gid)
      .questionGroupL10n()
      .update({
        [language]: { groupName },
      })

    handleUpdate({ groupName })
    addToBuffer(operation)
  }

  useEffect(() => {
    onErrors(errors)
  }, [errors, onErrors])

  return (
    <>
      <div
        className={classNames('header d-flex justify-content-between mb-2', {
          'error-focus': errors,
        })}
      >
        <div
          className={classNames(
            'title d-flex flex-grow-1 align-items-center gap-1'
          )}
          id={`question-group-${questionGroup.gid}`}
          ref={titleRef}
        >
          <Button
            variant="outline"
            data-testid="collapse-button-question-group"
            aria-expanded={!!showQuestions}
            aria-label={showQuestions ? t('Collapse group') : t('Expand group')}
            onClick={() => setShowQuestions(!showQuestions)}
            className={classNames('p-0 pb-1 transition-all', {
              'rotate-180 ': showQuestions,
            })}
          >
            <DownArrow style={{ transform: 'rotate(-180deg)' }} />
          </Button>
          <ContentEditor
            value={L10ns({
              prop: 'groupName',
              language,
              l10ns: questionGroup.l10ns,
            })}
            update={(groupName) => updateTitle(groupName)}
            placeholder={t('Group title')}
            setErrors={setErrors}
            testValidation={TestValidation}
            onClick={handleFocusGroup}
            className="header"
            focus={focusTitle}
          />
          {questionsLength >= 0 ? (
            <span onClick={handleFocusGroup} className="questions-length ms-2">
              {questionsLength}
            </span>
          ) : (
            <></>
          )}
        </div>
        <div
          className={classNames('cursor-pointer me-2 d-flex', {})}
          data-testid="question-footer-preview-icon"
          onClick={openQuestionGroupPreview}
        >
          <EyeIcon
            className={classNames('footer-icon ', {
              'active-icon fill-current': isFocused,
            })}
            width={20}
            height={20}
          />
        </div>
        {menuItems.length > 0 && (
          <Dropdown
            className="meatball-dropdown"
            testId="question-group-meatball-menu"
            menuItems={menuItems}
            align="start"
            toggleSettings={{
              iconClassName: 'ri-more-fill',
              variant: 'light',
              id: 'question-group-actions-menu',
              testId: 'meatball-menu-button',
              title: '',
              ariaLabel: t('Question group menu'),
            }}
          />
        )}
      </div>
    </>
  )
}
