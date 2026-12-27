import React from 'react'
import { Button } from 'react-bootstrap'
import classNames from 'classnames'

import { useBuffer, useFocused, useSurvey } from 'hooks'
import { SideBarHeader } from 'components/SideBar'
import { SettingsWrapper, Input } from 'components/UIComponents'

import { createBufferOperation, STATES } from '../../helpers'
import { CloseIcon } from '../icons'
import { PermissionArea } from 'providers/PermissionArea'

// todo: check the correct keys for the attributes
export const EndScreenSettings = ({ surveyId }) => {
  const {
    survey: { languageSettings, language },
    update,
  } = useSurvey(surveyId)
  const { focused = {}, unFocus, setFocused } = useFocused()
  const { addToBuffer } = useBuffer()

  const handleUpdate = (updated) => {
    const updateData = {
      ...languageSettings,
    }

    updateData[language] = {
      ...updateData[language],
      ...updated,
    }

    const operation = createBufferOperation(null)
      .languageSetting()
      .update({
        [language]: updated,
      })
    addToBuffer(operation)
    update({ languageSettings: updateData })
  }

  const handleOnQuestionCodeClick = () => {
    setFocused(focused)
  }

  const settings = language ? languageSettings[language] : {}
  // The end screen texts are survey texts
  return (
    <PermissionArea permission={STATES.HAS_SURVEY_LOCALE_UPDATE_PERMISSION}>
      <div
        className={classNames('survey-settings')}
        data-testid="end-screen-settings"
      >
        <SideBarHeader className="right-side-bar-header primary">
          <div
            onClick={handleOnQuestionCodeClick}
            className="focused-question-code"
            role="heading"
            aria-level={2}
          >
            {t('End screen settings')}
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
          <Input
            dataTestId="end-screen-button-title"
            onChange={({ target: { value } }) =>
              handleUpdate({ urlDescription: value })
            }
            value={settings.urlDescription}
            labelText={t('URL description:')}
            className="ms-3 mt-3"
            noPermissionDisabled={true}
          />
          <Input
            dataTestId="end-screen-forwarding-button-url"
            onChange={({ target: { value } }) => handleUpdate({ url: value })}
            value={settings.url}
            labelText={t('End url')}
            className="ms-3 mt-3"
            noPermissionDisabled={true}
          />
        </SettingsWrapper>
      </div>
    </PermissionArea>
  )
}
