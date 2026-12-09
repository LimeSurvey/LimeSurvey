import React, { useMemo, useCallback } from 'react'
import { useNavigate, useParams } from 'react-router-dom'

import { SideBar } from 'components/SideBar'
import { SurveyStructure } from 'components/SurveyStructure'
import { useAppState, useSurvey } from 'hooks'
import { getSurveyPanels } from 'helpers/options'

import {
  menuOptions,
  presentationOptions,
  settingsOptions,
} from 'components/SurveySettings/panelOptions'
import { PAGES, STATES } from 'helpers'
import { getSharingPanels } from 'shared/getSharingPanels'
import { getSharingPanelOptions } from 'shared/sharingPanelOptions'
import { translationsPanelOptions } from 'shared/translationPanelOptions'

export const LeftSideBar = ({
  surveyId,
  page = PAGES.EDITOR,
  navigatePage = null,
  showSidebarCloseButton = true,
}) => {
  const { panel } = useParams()
  const navigate = useNavigate()

  const { survey = {}, surveyMenus = {} } = useSurvey(surveyId)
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

  const menuEntries = useMemo(() => {
    const menuKeys = Object.keys(surveyMenus)

    // groupedMenuEntries as an array of arrays => [[ 'generalsettings', 'translations', 'permissions' ], ['structure', 'elements', 'questions' ]]
    const groupedMenuEntries = menuKeys.map((key) => {
      return Object.keys(surveyMenus[key].entries).map((entryKey) => {
        return {
          entryKey,
          menuTitle: surveyMenus[key].entries[entryKey].menuTitle,
        }
      })
    })

    /**
     * change the groupedMenuEntries into an object for easier access
     * {
     *  generalsettings: { menuTitle: 'General Settings' },
     *  translations: { menuTitle: 'Translations' },
     *  ...
     * }
     */
    return [].concat(...groupedMenuEntries)
  }, [surveyMenus]).reduce((acc, item) => {
    acc[item.entryKey] = {
      menuTitle: item.menuTitle,
    }
    return acc
  }, {})

  const panels =
    page !== PAGES.SHARE ? getSurveyPanels(survey) : getSharingPanels()

  const handlePanelNavigation = useCallback(
    (panelInfo) => {
      if (panelInfo.panel === panel) return

      if (panelInfo.getRedirectUrl && !process.env.STORYBOOK_DEV) {
        window.open(panelInfo.getRedirectUrl(survey.sid), '_self')
      } else {
        const pageToNavigateTo = navigatePage || page
        const url = `/${pageToNavigateTo}/${survey.sid}/${panelInfo.panel}/${panelInfo.defaultMenu || ''}`
        navigate(url)
      }
    },
    [panel, survey.sid, navigate]
  )

  const handlePanelChange = useCallback(
    (panelKey) => {
      const panelInfo = panels[panelKey]
      handlePanelNavigation(panelInfo)
    },
    [panels, handlePanelNavigation]
  )

  const panelOptions = useMemo(() => {
    const isSharing = page === PAGES.SHARE

    if (isSharing) {
      return getSharingPanelOptions(
        surveyId,
        hasParticipantsAccessPermission,
        hasSurveyUpdatePermission
      )
    }

    return {
      [panels.presentation?.panel]: presentationOptions(surveyId, menuEntries),
      [panels.settings?.panel]: settingsOptions(surveyId, menuEntries),
      [panels.menu?.panel]: menuOptions(surveyId, menuEntries, survey.active),
      [panels.translations?.panel]: translationsPanelOptions(
        surveyId,
        survey,
        permissions?.effective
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

  const panelComponents = {
    [getSurveyPanels().structure.panel]: <SurveyStructure />,
  }

  const sidebarItems = useMemo(() => {
    return Object.entries(panels).map(([panelKey, panelInfo]) => {
      const handleIconClick = () => handlePanelNavigation(panelInfo)
      const handlePanelClick = () => handlePanelNavigation(panelInfo)
      const handleSidebarClose = () => navigate(`/survey/${surveyId}`)
      const isDisabled = panelInfo.disabled ? panelInfo.disabled(survey) : false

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
