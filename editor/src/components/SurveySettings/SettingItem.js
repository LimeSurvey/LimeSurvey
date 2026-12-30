import classNames from 'classnames'

import pluginManager from 'plugins/PluginManager'
import { PluginSlot } from 'plugins/PluginSlot'
import { PLUGIN_SLOTS } from 'plugins/slots'
import { Entities } from 'helpers'
import { getOperationPermissionState } from 'helpers/Buffer/getOperationPermissionState'
import { PermissionArea } from 'providers/PermissionArea'

/**
 * Component for rendering a single survey setting item
 */
export const SettingItem = ({
  setting,
  formattedValue,
  previewUrl,
  component: Component,
  active,
  sid,
  updateSurveySetting,
  rerenderSettings,
  setRerenderSettings,
  globalStates,
  noAccessDisabled = false,
}) => {
  // extraProps come from a SURVEY_SETTING_ITEM plugin
  const renderSetting = (extraProps = {}) => (
    <Component
      options={setting.selectOptions ? setting.selectOptions(globalStates) : []}
      {...setting.props}
      value={formattedValue}
      defaultValue={formattedValue}
      previewUrl={previewUrl}
      update={(value, _setting = setting) =>
        updateSurveySetting(_setting, value)
      }
      activeDisabled={active && setting.props.activeDisabled}
      noPermissionDisabled={setting.props.noPermissionDisabled}
      noAccessDisabled={noAccessDisabled}
      disabled={setting.disabled}
      overlayMessage={setting.overlayMessage}
      setting={setting}
      surveyId={sid}
      rerenderSettings={rerenderSettings}
      setRerenderSettings={setRerenderSettings}
      {...extraProps}
    />
  )

  return (
    <div
      className={classNames('mb-2 survey-setting', {
        'survey-border-top': !setting.noBorderTop,
      })}
    >
      {/* Locked by the permission the server checks for the setting's entity */}
      <PermissionArea
        permission={getOperationPermissionState({
          entity: setting.entity ?? Entities.survey,
          op: 'update',
        })}
      >
        {pluginManager.hasPlugin(PLUGIN_SLOTS.SURVEY_SETTING_ITEM) ? (
          <PluginSlot
            slotName={PLUGIN_SLOTS.SURVEY_SETTING_ITEM}
            setting={setting}
            renderSetting={renderSetting}
          />
        ) : (
          renderSetting()
        )}
      </PermissionArea>
    </div>
  )
}
