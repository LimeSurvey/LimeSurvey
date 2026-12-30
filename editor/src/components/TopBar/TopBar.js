import { useEffect, useMemo, useRef, useState } from 'react'
import { useNavigate } from 'react-router-dom'

import {
  useAppState,
  useBuffer,
  useErrors,
  useSurvey,
  useToggleQuestionCodes,
} from 'hooks'
import {
  RemoveHTMLTagsInString,
  STATES,
  createBufferOperation,
  URLS,
  isSurveyExpired,
} from 'helpers'
import { AddQuestion } from 'components/Survey/AddQuestion'
import SurveyActivationHandler from 'components/PublishSettings/SurveyActivationHandler'

import LogoIcon from '../../assets/images/logo-icon-black.png'
//import { ButtonBackToClassicEditor } from './Button/ButtonBackToClassicEditor'
import { SurveyTitleSelector } from './SurveyTitleSelector'
import { TopBarActions } from './TopBarActions'
import { SurveyNavigation } from './SurveyNavigation'

export const TopBar = ({
  surveyId,
  surveyActivationHandlerRef,
  showAddQuestionButton = true,
  showPublishSettings = true,
  showPreviewButton = true,
  showShareActionButton = false,
  showExportResponsesButton = false,
  showExportStatisticsButton = false,
  onExportResponsesClick,
}) => {
  const { survey, update, surveyList } = useSurvey(surveyId)
  const { getError } = useErrors()
  const navigate = useNavigate()
  const { operationsBuffer, addToBuffer } = useBuffer()
  const [, setFocusedQuestionGroup] = useState({})
  const [saveState] = useAppState(STATES.SAVE_STATE)
  const [isSurveyActive] = useAppState(STATES.IS_SURVEY_ACTIVE, false)
  const [currentActiveLanguage] = useAppState(STATES.ACTIVE_LANGUAGE)
  const [showOverViewModal, setShowOverViewModal] = useState(false)
  const [topbarConfig] = useAppState(STATES.TOPBAR_CONFIG, {})
  // The survey code is a survey setting: It needs the settings permission
  const [hasSurveySettingsUpdatePermission] = useAppState(
    STATES.HAS_SURVEY_SETTINGS_UPDATE_PERMISSION,
    false
  )
  const [loadedSurveyId] = useAppState(STATES.LOADED_SURVEY_ID, null, {
    meta: { persist: false },
  })
  const overviewAutoOpenedForSurvey = useRef(null)
  const isCurrentSurvey =
    survey.sid !== undefined && Number(survey.sid) === Number(surveyId)
  const isCurrentSurveyLoaded = Number(loadedSurveyId) === Number(surveyId)
  const canShowOverview =
    topbarConfig?.shouldAutoOpenOverview &&
    isCurrentSurvey &&
    isCurrentSurveyLoaded &&
    survey.active === true

  const activeLanguage = useMemo(
    () =>
      currentActiveLanguage && currentActiveLanguage.length > 0
        ? currentActiveLanguage
        : survey.language,
    [currentActiveLanguage, survey.language]
  )

  const [isAddingQuestionOrGroup] = useAppState(
    STATES.IS_ADDING_QUESTION_OR_GROUP,
    false
  )

  const operationsLength = useMemo(() => {
    return operationsBuffer?.getOperations()?.length
  }, [operationsBuffer.getOperations()?.length])

  // Follows the "View codes" toggle of the top bar menu, not the survey's presentation setting
  const { areCodesVisible: showCode } = useToggleQuestionCodes()

  const onSurveyTitleChange = (title) => {
    let updatedTitle = RemoveHTMLTagsInString(title).replaceAll('&nbsp;', '')
    updatedTitle = (updatedTitle.trim() === '') === '' ? '' : updatedTitle

    const operation = createBufferOperation(null)
      .languageSetting()
      .update({
        [activeLanguage]: {
          title: updatedTitle,
        },
      })

    addToBuffer(operation)
    update({
      languageSettings: {
        ...survey.languageSettings,
        [activeLanguage]: {
          ...survey.languageSettings[activeLanguage],
          title: updatedTitle,
        },
      },
    })
  }

  const onSurveyCodeSave = (surveyCode) => {
    const operation = createBufferOperation(survey.sid?.toString())
      .survey()
      .update({ code: surveyCode })

    // Refused by the save queue: The saved code stays shown
    if (!addToBuffer(operation)) {
      return
    }
    update({ code: surveyCode })
  }

  const handleSurveySwitch = async (e) => {
    //what is going on here?
    navigate(`/survey/${e.target.value}`)
  }

  const triggerPublish = () => {
    if (surveyActivationHandlerRef.current) {
      surveyActivationHandlerRef.current.togglePublish({
        shouldActivate: !isSurveyActive,
        surveyIsExpired: isSurveyExpired(survey.expires),
      })
    }
  }

  useEffect(() => {
    setFocusedQuestionGroup(null)
  }, [survey.sid, topbarConfig?.pageName])

  useEffect(() => {
    if (!canShowOverview) {
      setShowOverViewModal(false)
      return
    }

    if (survey.sid && overviewAutoOpenedForSurvey.current !== survey.sid) {
      setShowOverViewModal(true)
      overviewAutoOpenedForSurvey.current = survey.sid
    }
  }, [canShowOverview, survey.sid])

  return (
    <div id="topbar" className={`top-bar d-flex w-100 justify-content-between`}>
      <div className="top-bar-left d-flex ps-2 pe-3 ms-1 justify-content-between">
        <a className="top-bar-brand" data-testid="logo-a-tag" href={URLS.ADMIN}>
          <img className="logo" src={LogoIcon} height={34} alt={t('Logo')} />{' '}
          LimeSurvey
        </a>
        {showAddQuestionButton && (
          <AddQuestion id={'topbar-add-question'} className={'ms-auto'} />
        )}
      </div>
      <div className="top-bar-middle d-flex flex-grow-1 justify-content-center align-items-center gap-5">
        <SurveyTitleSelector
          surveyId={surveyId}
          survey={survey}
          surveyList={surveyList}
          activeLanguage={activeLanguage}
          onSurveyTitleChange={onSurveyTitleChange}
          handleSurveySwitch={handleSurveySwitch}
          getError={getError}
          showCode={showCode}
          onSurveyCodeSave={onSurveyCodeSave}
          canEditSurveyCode={hasSurveySettingsUpdatePermission}
        />
        <SurveyNavigation surveyId={surveyId} />
      </div>
      <TopBarActions
        surveyId={surveyId}
        showPreviewButton={showPreviewButton}
        isSurveyActive={isSurveyActive}
        survey={survey}
        activeLanguage={activeLanguage}
        operationsLength={operationsLength}
        operationsBuffer={operationsBuffer}
        saveState={saveState}
        showShareActionButton={showShareActionButton}
        showExportResponsesButton={showExportResponsesButton}
        showExportStatisticsButton={showExportStatisticsButton}
        onExportResponsesClick={onExportResponsesClick}
        showPublishSettings={showPublishSettings}
        triggerPublish={triggerPublish}
        isAddingQuestionOrGroup={isAddingQuestionOrGroup}
      />
      <SurveyActivationHandler
        ref={surveyActivationHandlerRef}
        setShowOverViewModal={setShowOverViewModal}
        showOverViewModal={showOverViewModal}
      />
    </div>
  )
}
