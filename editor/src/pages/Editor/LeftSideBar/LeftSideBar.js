import React, { useMemo, useCallback } from 'react'
import { useNavigate, useParams } from 'react-router-dom'

import { SideBar } from 'components/SideBar'
import { SurveyStructure } from 'components/SurveyStructure'
import { useAppState, useSurvey } from 'hooks'
import { getSurveyPanels } from 'helpers/options'

import {
  menuOptions,
  presentationOptions,
} from 'components/SurveySettings/panelOptions'
import { PAGES, STATES } from 'helpers'
import { getSharingPanels } from 'shared/getSharingPanels'
import { getSharingPanelOptions } from 'shared/sharingPanelOptions'
import { translationsPanelOptions } from 'shared/translationPanelOptions'
import { settingsPanelOptions } from 'shared/settingsPanelOptions'
import {
  getSurveyMenuEntries,
  getSurveyPanelTarget,
  getVisibleSurveyPanelOptions,
  isSurveyPanelVisible,
} from 'helpers/surveyPagePermissions'

export const LeftSideBar = ({
  surveyId,
  page = PAGES.EDITOR,
  navigatePage = null,
  showSidebarCloseButton = true,
}) => {
  const { panel } = useParams()
  const navigate = useNavigate()

  // No default for the menus: Missing means not loaded yet, which allows every page
  const { survey = {}, surveyMenus } = useSurvey(surveyId)
  const [hasParticipantsAccessPermission] = useAppState(
    STATES.HAS_PARTICIPANTS_ACCESS_PERMISSION
  )
  // For sharing options that change the survey, e.g. the cloud's embed settings
  const [hasSurveyUpdatePermission] = useAppState(
    STATES.HAS_SURVEY_UPDATE_PERMISSION
  )
  // For translation options with their own permissions, e.g. the cloud's
  // translation files
  const [permissions] = useAppState(STATES.USER_PERMISSIONS)

  // Only the entries the classic editor shows the user; null while loading
  const menuEntries = useMemo(
    () => getSurveyMenuEntries(surveyMenus),
    [surveyMenus]
  )

  const panels =
    page !== PAGES.SHARE ? getSurveyPanels(survey) : getSharingPanels()

  const panelOptions = useMemo(() => {
    const isSharing = page === PAGES.SHARE

    if (isSharing) {
      return getSharingPanelOptions(
        surveyId,
        hasParticipantsAccessPermission,
        hasSurveyUpdatePermission
      )
    }

    const menuTitles = menuEntries ?? {}
    // Each entry is shown as in the classic editor
    const visible = (options) =>
      getVisibleSurveyPanelOptions(options, menuEntries, permissions?.effective)

    return {
      [panels.presentation?.panel]: visible(
        presentationOptions(surveyId, menuTitles)
      ),
      [panels.settings?.panel]: visible(
        settingsPanelOptions(surveyId, menuTitles)
      ),
      [panels.menu?.panel]: visible(
        menuOptions(surveyId, menuTitles, survey.active)
      ),
      [panels.translations?.panel]: visible(
        translationsPanelOptions(surveyId, survey, permissions?.effective)
      ),
    }
  }, [
    page,
    panels,
    surveyId,
    menuEntries,
    survey.active,
    hasParticipantsAccessPermission,
    hasSurveyUpdatePermission,
    permissions,
  ])

  const handlePanelNavigation = useCallback(
    (panelInfo) => {
      if (panelInfo.panel === panel) return

      // A default page the user may not see is replaced by one they may see.
      // The sharing panels check their own permissions. The survey id of the
      // address, as in the entries' links, also before the survey is loaded.
      const target =
        page === PAGES.SHARE
          ? getSurveyPanelTarget(panelInfo, undefined, surveyId)
          : getSurveyPanelTarget(
              panelInfo,
              panelOptions[panelInfo.panel],
              surveyId
            )

      if (target.redirect && !process.env.STORYBOOK_DEV) {
        window.open(target.redirect, '_self')
      } else {
        const pageToNavigateTo = navigatePage || page
        const url = `/${pageToNavigateTo}/${surveyId}/${panelInfo.panel}/${target.menu || ''}`
        navigate(url)
      }
    },
    [panel, page, navigatePage, panelOptions, surveyId, navigate]
  )

  const handlePanelChange = useCallback(
    (panelKey) => {
      const panelInfo = panels[panelKey]
      handlePanelNavigation(panelInfo)
    },
    [panels, handlePanelNavigation]
  )

  const panelComponents = {
    [getSurveyPanels().structure.panel]: <SurveyStructure />,
  }

  const sidebarItems = useMemo(() => {
    const isSharing = page === PAGES.SHARE

    return Object.entries(panels)
      .filter(
        ([panelKey, panelInfo]) =>
          // The sharing panels check their own permissions
          isSharing ||
          isSurveyPanelVisible(
            panelInfo.panel,
            panelOptions[panelKey],
            menuEntries,
            permissions?.effective
          )
      )
      .map(([panelKey, panelInfo]) => {
        const handleIconClick = () => handlePanelNavigation(panelInfo)
        const handlePanelClick = () => handlePanelNavigation(panelInfo)
        const handleSidebarClose = () => navigate(`/survey/${surveyId}`)
        const isDisabled = panelInfo.disabled
          ? panelInfo.disabled(survey)
          : false

        return {
          icon: panelInfo.icon,
          label: panelInfo.label,
          tip: panelInfo.tip,
          iconEvent: panelInfo.panel,
          panel: panelKey,
          isDisabled,
          disabledMessage: panelInfo.disabledMessage,
          panelItems: panelOptions[panelKey] || [],
          panelComponent: panelComponents[panelKey] || [],
          onIconClickCallback: handleIconClick,
          panelEvent: panelInfo.panel,
          onPanelClickCallback: handlePanelClick,
          onSidebarClose: handleSidebarClose,
        }
      })
  }, [
    page,
    menuEntries,
    permissions,
    panels,
    panelOptions,
    panelComponents,
    handlePanelNavigation,
    navigate,
    surveyId,
    survey,
  ])

  return (
    <SideBar
      testId="left-sidebar"
      items={sidebarItems}
      showFeedbackButton={true}
      onIconClick={handlePanelChange}
      page={page}
      showCloseButton={showSidebarCloseButton}
    />
  )
}
