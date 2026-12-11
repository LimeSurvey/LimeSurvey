import React, { useEffect, useMemo } from 'react'
import { useNavigate, useParams } from 'react-router-dom'

import { SideBar } from 'components/SideBar'
import { useAppState, useSurvey } from 'hooks'
import { STATES } from 'helpers'

import {
  getDefaultResultsMenu,
  getResponsesPanels,
  panelOptions,
} from './getResponsesPanels'

export const LeftSideBar = ({ surveyId }) => {
  const navigate = useNavigate()
  const { panel } = useParams()

  const { survey = {} } = useSurvey(surveyId)
  const [canViewStatistics = false] = useAppState(
    STATES.HAS_STATISTICS_READ_PERMISSION
  )
  const [canViewResponses = false] = useAppState(
    STATES.HAS_RESPONSES_LIST_PERMISSION
  )
  const defaultMenu = getDefaultResultsMenu(canViewStatistics)

  const handlePanelChange = (panelKey) => {
    const panelInfo = getResponsesPanels()[panelKey]

    if (panelInfo.panel === panel) {
      return
    }

    if (panelInfo.getRedirectUrl && !process.env.STORYBOOK_DEV) {
      window.open(panelInfo.getRedirectUrl(survey.sid), '_self')
    } else {
      navigate(`/responses/${survey.sid}/${panelInfo.panel}/${defaultMenu}`)
    }
  }

  const items = useMemo(() => {
    const items = []

    const panelComponents = {}

    Object.keys(getResponsesPanels()).forEach((panelKey) => {
      const panelInfo = getResponsesPanels()[panelKey]

      items.push({
        icon: panelInfo.icon,
        label: panelInfo.label,
        tip: panelInfo.tip,
        iconEvent: panelInfo.panel,
        panel: panelKey,
        panelItems: panelOptions(canViewStatistics, canViewResponses)[panelKey],
        panelComponent: panelComponents[panelKey] || [],
        onIconClickCallback: () => {
          handlePanelChange(panelInfo)
        },
        panelEvent: panelInfo.panel,
        onPanelClickCallback: () => {
          handlePanelChange(panelInfo)
        },
      })
    })

    return items
  }, [canViewStatistics, canViewResponses])

  useEffect(() => {
    if (panel) {
      return
    }

    const panelInfo = getResponsesPanels()[getResponsesPanels().results.panel]
    navigate(`/responses/${survey.sid}/${panelInfo.panel}/${defaultMenu}`)
  }, [panel])

  return (
    <SideBar
      testId="left-sidebar"
      items={items}
      showFeedbackButton={true}
      onIconClick={(panel) => handlePanelChange(panel)}
      page="responses"
      sidebarClassName="med14-c"
      showCloseButton={false}
    />
  )
}
