import { Button } from 'react-bootstrap'
import React from 'react'
import classNames from 'classnames'
import { useNavigate } from 'react-router-dom'

import {
  isTrue,
  createBufferOperation,
  STATES,
  SURVEY_MENU_TITLES,
} from 'helpers'
import { getSurveyPanels } from 'helpers/options'
import { useBuffer, useFocused, useSurvey } from 'hooks'
import { SideBarHeader } from 'components/SideBar'
import { SettingsWrapper, ToggleButtons } from 'components/UIComponents'
import { ImageAttributes } from 'components/QuestionSettings/attributes'

import { CloseIcon, SettingsIcon } from '../icons'
import { PermissionArea } from 'providers/PermissionArea'

export const WelcomeSettings = ({ surveyId }) => {
  const {
    survey: { showXQuestions, showWelcome, welcomeImage },
    update,
  } = useSurvey(surveyId)
  const { focused = {}, unFocus, setFocused } = useFocused()
  const { addToBuffer } = useBuffer()
  const navigate = useNavigate()

  const handleUpdate = (prop) => {
    update(prop)

    const operation = createBufferOperation(surveyId)
      .survey()
      .update({ ...prop })

    addToBuffer(operation)
  }

  const handleOnQuestionCodeClick = () => {
    setFocused(focused)
  }

  const handlePrivacyDetailsClick = () => {
    navigate(
      `/survey/${surveyId}/${getSurveyPanels().settings.panel}/${SURVEY_MENU_TITLES.dataSecurity}`
    )
  }

  // The welcome screen settings are survey settings
  return (
    <PermissionArea permission={STATES.HAS_SURVEY_SETTINGS_UPDATE_PERMISSION}>
      <div
        className={classNames('survey-settings')}
        data-testid="welcome-settings"
      >
        <SideBarHeader className="right-side-bar-header primary">
          <div
            onClick={handleOnQuestionCodeClick}
            className="focused-question-code"
            role="heading"
            aria-level={2}
          >
            {t('Welcome screen settings')}
          </div>
          <Button
            variant="link"
            style={{ padding: 0 }}
            onClick={unFocus}
            aria-label={t('Close')}
          >
            <CloseIcon className="text-black fill-current" />
          </Button>
        </SideBarHeader>
        <SettingsWrapper simpleSettings={true} isDefaultOpen={true}>
          <div className="ms-3 mb-3">
            <ToggleButtons
              labelText={t('Show welcome screen')}
              value={isTrue(showWelcome)}
              onChange={(showWelcome) =>
                handleUpdate({ showWelcome: showWelcome })
              }
              noPermissionDisabled={true}
            />
          </div>
          <div className="ms-3 mt-3">
            <ToggleButtons
              id="question-counter"
              labelText={t('Show "There are X questions in this survey."')}
              value={isTrue(showXQuestions)}
              onChange={(showXQuestions) => handleUpdate({ showXQuestions })}
              onOffToggle
              noPermissionDisabled={true}
            />
          </div>
          <ImageAttributes
            update={(welcomeImage) => handleUpdate({ welcomeImage })}
            value={welcomeImage}
            isSimpleSettings={true}
            wrapperClass={'ms-3 mt-3'}
            noPermissionDisabled={true}
          />
          <div className="ms-3 mt-3 pt-3 privacy-settings-link-border-top">
            <Button
              variant="link"
              className="privacy-settings-link"
              style={{ padding: 0, border: 'none' }}
              onClick={handlePrivacyDetailsClick}
              data-testid="privacy-details-link"
            >
              <SettingsIcon />
              {t('Define and edit privacy details')}
            </Button>
          </div>
        </SettingsWrapper>
      </div>
    </PermissionArea>
  )
}
