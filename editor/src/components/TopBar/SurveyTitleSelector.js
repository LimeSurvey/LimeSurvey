import { useCallback, useEffect, useRef, useState } from 'react'
import { Entities, L10ns, RemoveHTMLTagsInString, STATES } from 'helpers'
import { Button, ContentEditor, TooltipContainer } from 'components'
import { PermissionArea } from 'providers/PermissionArea'
import { useAppState } from 'hooks'
import { SurveyListComponent } from './SurveyListComponent'
import { SurveyCodeBadge } from './SurveyCodeBadge'
import { SurveyCodeForm } from './SurveyCodeForm'
import classNames from 'classnames'

const TITLE_SELECT_OFFSET = 40

export const SurveyTitleSelector = ({
  surveyId,
  survey,
  surveyList,
  activeLanguage,
  onSurveyTitleChange,
  handleSurveySwitch,
  getError,
  onSurveyCodeSave,
  canEditSurveyCode,
  showCode = false,
}) => {
  const [surveyTitleIsFocused, setSurveyTitleIsFocused] = useState(false)
  const [internalFormOpen, setInternalFormOpen] = useState(false)
  const titleRef = useRef(null)

  const surveyCode = survey.code || ''
  // The title is survey text, the internal title a survey setting
  const [canEditTitle] = useAppState(STATES.HAS_SURVEY_LOCALE_UPDATE_PERMISSION)
  // The add button shows while the title is focused. A read-only title can't
  // be focused: It shows while there is no code then, the badge opens an
  // existing one
  const isAddButtonShown =
    canEditSurveyCode &&
    showCode &&
    (canEditTitle ? surveyTitleIsFocused : !surveyCode)

  // The top bar stays mounted when switching surveys: close the form, so a draft
  // for one survey can't be saved to the next
  useEffect(() => {
    setInternalFormOpen(false)
  }, [surveyId])

  const surveyTitle = L10ns({
    prop: 'title',
    language: activeLanguage,
    l10ns: survey.languageSettings,
  })

  const [surveyTitleWidth, setSurveyTitleWidth] = useState(0)

  useEffect(() => {
    const element = titleRef.current
    if (!element) return
    const resizeObserver = new ResizeObserver((entries) => {
      for (let entry of entries) {
        const width =
          entry.borderBoxSize?.[0]?.inlineSize || entry.contentRect.width
        setSurveyTitleWidth(width)
      }
    })

    resizeObserver.observe(element)
    return () => resizeObserver.disconnect()
  }, [])

  const handleSurveyTitleFocusChange = useCallback(
    (isFocused) => () => {
      setSurveyTitleIsFocused(isFocused)
    },
    []
  )

  const onTitleKeyDown = (e) => {
    if (e.key === 'Enter') {
      e.preventDefault()
    }
  }

  const handleOpenForm = () => {
    setInternalFormOpen(true)
  }

  const handleCloseForm = () => {
    setInternalFormOpen(false)
  }

  // The change is buffered and persisted with the other survey operations;
  // server-side errors surface through the regular buffer error handling.
  const handleSave = (value) => {
    onSurveyCodeSave(value)
    setInternalFormOpen(false)
  }

  return (
    <div
      data-error={getError(null, Entities.languageSetting)}
      className="d-flex align-items-center text-align-center top-bar-select align-middle"
      id="top-bar-select"
    >
      <div className="d-flex align-items-center position-relative align-items-start">
        <SurveyCodeBadge
          surveyCode={surveyCode}
          canEdit={canEditSurveyCode}
          onClick={handleOpenForm}
          showBadge={showCode}
        />
        <div className="d-flex align-items-center">
          {/* The survey title is survey text */}
          <PermissionArea
            permission={STATES.HAS_SURVEY_LOCALE_UPDATE_PERMISSION}
          >
            <ContentEditor
              id="survey-title"
              value={RemoveHTMLTagsInString(surveyTitle)}
              placeholder={t('Survey title')}
              update={onSurveyTitleChange}
              editorRef={titleRef}
              className="survey-title-content-editor"
              onBlur={handleSurveyTitleFocusChange(false)}
              onFocus={handleSurveyTitleFocusChange(true)}
              onKeyDown={onTitleKeyDown}
              noPermissionDisabled={true}
              toolTipPlacement={'bottom'}
              testId="topbar-survey-title-content-editor"
            />
          </PermissionArea>

          <TooltipContainer
            tip={
              canEditSurveyCode && survey && showCode
                ? t('Add internal title')
                : ''
            }
            placement="bottom"
          >
            <Button
              className={classNames('internal-title-plus-btn ms-2', {
                'pointer-events-none opacity-0': !isAddButtonShown,
              })}
              ariaLabel={t('Add internal title')}
              testId="internal-title-plus-button"
              // Out of the tab order when it can't be used
              disabled={!canEditSurveyCode || !showCode}
              // Mouse: open on mousedown, before the title loses focus and hides the button
              onMouseDown={(e) => {
                e.preventDefault()
                handleOpenForm()
              }}
              // Keyboard: Enter and Space click the button
              onClick={handleOpenForm}
            >
              <i className="ri-add-line" aria-hidden="true" />
            </Button>
          </TooltipContainer>

          <SurveyListComponent
            surveyId={surveyId}
            surveyList={surveyList}
            activeLanguage={activeLanguage}
            surveyTitleIsFocused={surveyTitleIsFocused}
            surveyTitleWidth={surveyTitleWidth}
            titleRef={titleRef}
            titleSelectOffset={TITLE_SELECT_OFFSET}
            handleSurveySwitch={handleSurveySwitch}
          />
        </div>
        {internalFormOpen && (
          <SurveyCodeForm
            initialValue={surveyCode}
            isNew={!surveyCode}
            onSave={handleSave}
            onCancel={handleCloseForm}
          />
        )}
      </div>
    </div>
  )
}
