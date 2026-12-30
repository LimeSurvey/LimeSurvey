import React, { useMemo } from 'react'
import { useParams } from 'react-router-dom'

import { STATES } from 'helpers'
import {
  useAppState,
  useAuth,
  useElementClick,
  useFocused,
  useSurvey,
} from 'hooks'
import {
  getCurrentLayout,
  getSurveyPanels,
  LAYOUT_TYPES,
} from 'helpers/options'
import { Survey } from 'components'
import { SurveySettings } from 'components/SurveySettings/SurveySettings'
import { PluginSlot } from 'plugins/PluginSlot'
import { PLUGIN_SLOTS } from 'plugins/slots'

import { LeftSideBar } from './LeftSideBar/LeftSideBar'
import { i18nInstance } from '../../i18nInit'
import { I18Provider } from '../../providers'
import { RightSideBar } from './RightSideBar/RightSideBar'
import {
  canSeeEditorContent,
  getSurveyMenuEntries,
} from 'helpers/surveyPagePermissions'

const Layout = () => {
  const { surveyId, panel, menu } = useParams()
  const { survey = {}, surveyMenus } = useSurvey(surveyId)
  const [permissions] = useAppState(STATES.USER_PERMISSIONS)
  const menuEntries = useMemo(
    () => getSurveyMenuEntries(surveyMenus),
    [surveyMenus]
  )
  // Each page needs the permission the classic editor checks for it, also
  // when opened by its address
  const canSee = (layout) =>
    canSeeEditorContent(layout, menu, menuEntries, permissions?.effective)
  const noPermission = (
    <h1 className="text-center mt-5">
      {t('You do not have permission to access this page.')}
    </h1>
  )
  const auth = useAuth()
  const { unFocus } = useFocused()

  const [activeLanguage = undefined] = useAppState(
    STATES.ACTIVE_LANGUAGE,
    survey.language
  )
  const [allLanguages, setAllLanguages] = useAppState(
    STATES.ALL_AVAILABLE_LANGUAGES
  )

  const [isAddingQuestionOrGroup, setIsAddingQuestionOrGroup] = useAppState(
    STATES.IS_ADDING_QUESTION_OR_GROUP,
    false
  )

  const handleClickInside = () => {
    unFocus()
  }

  const ref = useElementClick(handleClickInside, false)

  const mainSurveyComponent = () => {
    if (!canSee(LAYOUT_TYPES.Survey)) {
      return noPermission
    }

    return (
      <I18Provider
        language={activeLanguage}
        i18n={(
          _lang,
          _auth,
          _setLanguages,
          _languages,
          _isSurveyTranslation,
          onReady
        ) =>
          i18nInstance(
            activeLanguage,
            auth,
            setAllLanguages,
            allLanguages,
            true,
            onReady
          )
        }
      >
        <Survey id={surveyId} />
      </I18Provider>
    )
  }

  const renderMainContent = () => {
    const layout = getCurrentLayout(panel)

    switch (layout) {
      case LAYOUT_TYPES.Settings:
        return canSee(LAYOUT_TYPES.Settings) ? (
          <SurveySettings id={surveyId} />
        ) : (
          noPermission
        )
      case LAYOUT_TYPES.Survey:
        return mainSurveyComponent()
      case LAYOUT_TYPES.Translations:
        if (!canSee(LAYOUT_TYPES.Translations)) {
          return noPermission
        }
        return (
          <PluginSlot
            slotName={PLUGIN_SLOTS.TRANSLATIONS_PANEL}
            fallback={mainSurveyComponent()}
          />
        )
      default:
        return mainSurveyComponent()
    }
  }

  return (
    <>
      <LeftSideBar surveyId={surveyId} />
      <div className="main-body position-relative right-side-margin">
        <div className="survey-part">{renderMainContent()}</div>
        {(!panel || panel === getSurveyPanels().structure.panel) && (
          <div className="inner-wrap" ref={ref} />
        )}
        {isAddingQuestionOrGroup && (
          <div
            className="adding-question-group-wrapper"
            onClick={() => setIsAddingQuestionOrGroup(false)}
          />
        )}
      </div>
      <RightSideBar surveyId={surveyId} />
      <PluginSlot slotName={PLUGIN_SLOTS.EDITOR_LAYOUT_EXTRA} />
    </>
  )
}

export default Layout
