import { useState } from 'react'
import { useLocation, useNavigate } from 'react-router-dom'
import classNames from 'classnames'

import {
  useAppState,
  useCanViewResults,
  useSurveyImportService,
  useToggleQuestionCodes,
} from 'hooks'
import { getTooltipMessages, PAGES, STATES, SURVEY_MENU_TITLES } from 'helpers'
import { getSurveyToolsMenuItems } from 'helpers/getSurveyToolsMenuItems'
import { Dropdown } from 'components/UIComponents/Dropdown/Dropdown'
import { PreviewButton } from './PreviewButton'
import { getSharingPanels } from 'shared/getSharingPanels'
import { PLUGIN_SLOTS } from 'plugins/slots'
import { PluginSlot } from 'plugins/PluginSlot'

import { ActionButton } from './Button/ActionButton'
import { TopBarQuestionInserter } from './TopBarQuestionInserter'
import { ImportSurveyModal } from 'components/ImportSurvey'
import { SurveyLogicModal } from 'components/SurveyStructure/SurveyLogicModal'

export const TopBarActions = ({
  surveyId,
  showPreviewButton,
  isSurveyActive,
  survey,
  activeLanguage,
  operationsLength,
  operationsBuffer,
  saveState,
  showShareActionButton,
  showExportResponsesButton,
  showExportStatisticsButton,
  onExportResponsesClick,
  showPublishSettings,
  triggerPublish,
  isAddingQuestionOrGroup,
}) => {
  const location = useLocation()
  const navigate = useNavigate()
  const [showImportSurveyModal, setShowImportSurveyModal] = useState(false)
  const [showSurveyLogicModal, setShowSurveyLogicModal] = useState(false)
  const surveyImportService = useSurveyImportService()
  const { areCodesVisible, toggleQuestionCodes } = useToggleQuestionCodes()
  const [siteSettings = {}] = useAppState(STATES.SITE_SETTINGS, {})
  const [permissions] = useAppState(STATES.USER_PERMISSIONS)
  const [hasSurveyUpdatePermission] = useAppState(
    STATES.HAS_SURVEY_UPDATE_PERMISSION
  )
  const canViewResults = useCanViewResults()
  const [, startEditorTutorial] = useAppState(
    STATES.START_EDITOR_TUTORIAL,
    false
  )

  const handleStartEditorTutorial = () => {
    startEditorTutorial(true)
  }

  const isActiveMenuItem = (url) => {
    if (!url) return false
    const currentPath = (
      window.location.hash ||
      location.pathname ||
      ''
    ).replace('#', '')
    const cleanURL = url.replace('#', '')
    return currentPath.startsWith(cleanURL)
  }

  const toolsMenuItems = getSurveyToolsMenuItems({
    surveyId: survey.sid,
    isSurveyActive,
    effective: permissions?.effective,
    onImport: () => setShowImportSurveyModal(true),
    onShowSurveyLogic: () => setShowSurveyLogicModal(true),
  })

  const dropdownMenuItems = [
    {
      type: 'header',
      label: t('Navigate'),
    },
    {
      type: 'item',
      label: t('Workspace'),
      icon: 'ri-microsoft-fill',
      url: '/dashboard/view',
      disabled: {
        state: isActiveMenuItem('/dashboard/view'),
        tooltip: t('Current page'),
      },
    },
    {
      type: 'item',
      label: t('Editor'),
      icon: 'ri-bar-chart-horizontal-line',
      url: `#/${PAGES.EDITOR}/${surveyId}/structure`,
      disabled: {
        state: isActiveMenuItem(`/${PAGES.EDITOR}/${surveyId}`),
        tooltip: t('Current page'),
      },
    },
    {
      type: 'item',
      label: t('Share'),
      icon: 'ri-share-forward-line',
      url: `#/${PAGES.SHARE}/${surveyId}/${getSharingPanels().sharing.panel}/${SURVEY_MENU_TITLES.sharingOverview}`,
      disabled: {
        state: isActiveMenuItem(`/${PAGES.SHARE}/${surveyId}`),
        tooltip: t('Current page'),
      },
    },
    // Hidden without the permission to see the responses
    ...(canViewResults
      ? [
          {
            type: 'item',
            label: t('Results'),
            icon: 'ri-bar-chart-2-line',
            url: `#/responses/${survey.sid}`,
            disabled: {
              state:
                !isSurveyActive || isActiveMenuItem(`/responses/${survey.sid}`),
              tooltip: !isSurveyActive
                ? getTooltipMessages().SURVEY_NOT_ACTIVE_NO_RESULTS
                : t('Current page'),
            },
          },
        ]
      : []),
    {
      type: 'divider',
    },
    {
      type: 'header',
      label: t('View'),
    },
    {
      type: 'item',
      label: t('View codes'),
      onClick: toggleQuestionCodes,
      checked: areCodesVisible,
    },
    // Without any tool the user may use, the Tools heading isn't shown
    ...(toolsMenuItems.length > 0
      ? [
          {
            type: 'divider',
          },
          {
            type: 'header',
            label: t('Tools'),
          },
          ...toolsMenuItems,
        ]
      : []),
    {
      type: 'divider',
    },
    {
      type: 'header',
      label: t('Help'),
    },
    {
      type: 'item',
      label: t('Interactive help'),
      icon: 'ri-information-line',
      onClick: handleStartEditorTutorial,
      disabled: {
        state: isSurveyActive,
        tooltip: getTooltipMessages().DISABLE_FIRST,
      },
    },
  ]

  const dropdownToggleSettings = {
    iconClassName: 'ri-more-fill',
    variant: 'light',
    id: 'topbarNavigation',
    title: '',
  }
  return (
    <>
      <div className="topbar-right-area d-flex align-items-center">
        <span className="small text-muted me-1">
          {process.env.REACT_APP_DEV_MODE && '(Dev Mode) '}
          {process.env.REACT_APP_DEMO_MODE && '(Demo Mode) '}
        </span>
        <div id="auto-saved" className="d-flex align-items-center me-2">
          <p
            className={classNames(`m-0 me-2 auto-saved`, {
              'text-success': operationsBuffer.isEmpty(),
              'text-secondary': !operationsBuffer.isEmpty(),
            })}
          >
            {saveState}
          </p>
        </div>
        <Dropdown
          menuItems={dropdownMenuItems}
          toggleSettings={dropdownToggleSettings}
        />
        {/* As the classic editor: Only with the survey content update permission */}
        {showPreviewButton && survey.sid && hasSurveyUpdatePermission && (
          <PreviewButton survey={survey} />
        )}
        <ActionButton
          className="me-2"
          survey={survey}
          onExportResponsesClick={onExportResponsesClick}
          operationsLength={operationsLength}
          triggerPublish={triggerPublish}
          showShareActionButton={showShareActionButton}
          showExportResponsesButton={showExportResponsesButton}
          showExportStatisticsButton={showExportStatisticsButton}
          showPublishSettings={showPublishSettings}
        />
        <PluginSlot slotName={PLUGIN_SLOTS.TOP_BAR_RIGHT} />
        <div>
          {isAddingQuestionOrGroup && (
            <TopBarQuestionInserter surveyID={survey.sid} />
          )}
        </div>
      </div>
      <ImportSurveyModal
        maxFileSize={siteSettings.maximumFileUploadSize}
        show={showImportSurveyModal}
        onImport={surveyImportService.importSurvey}
        onHide={() => setShowImportSurveyModal(false)}
        onGoToSurvey={(importedSurveyId) => {
          setShowImportSurveyModal(false)
          navigate(`/survey/${importedSurveyId}`)
        }}
      />
      <SurveyLogicModal
        show={showSurveyLogicModal}
        onHide={() => setShowSurveyLogicModal(false)}
        sid={survey.sid}
        language={activeLanguage}
      />
    </>
  )
}
