import React from 'react'

import { DropZone } from 'components/UIComponents'
import { Entities, STATES } from 'helpers'
import { useAppState, useFileService } from 'hooks'
import { useFieldLock } from 'hooks/useFieldLock'
import { TooltipContainer } from 'components/TooltipContainer/TooltipContainer'

/**
 * Renders the upload for a theme option image, such as the logo or the background image.
 * @param {Object} props Component properties.
 * @param {string} props.previewUrl The path of the current image's preview.
 * @param {Function} props.update Saves the uploaded or removed image.
 * @param {Object} props.setting The theme option setting.
 * @param {boolean} props.activeDisabled Whether the upload is locked because the survey is active.
 * @param {boolean} props.disabled Whether the upload is disabled for another reason.
 * @param {string} props.overlayMessage The tooltip of a disabled upload, shown instead of the lock reason.
 * @param {boolean} props.noPermissionDisabled Whether the image is locked without the permission of its
 *   area, the theme options. Uploading also needs the survey content permission, removing doesn't.
 * @param {boolean} props.noAccessDisabled Whether the upload is locked because the user has no access to it.
 * @returns {?JSX.Element} The image upload, or nothing when the user may not upload and no image is set.
 */
const ThemeOptionsImageUpload = ({
  previewUrl,
  update,
  setting,
  activeDisabled = false,
  disabled = false,
  overlayMessage,
  noPermissionDisabled = false,
  noAccessDisabled = false,
}) => {
  const {
    isDisabled,
    isPermissionLocked,
    toolTip: lockToolTip,
  } = useFieldLock({
    activeDisabled,
    disabled,
    noPermissionDisabled,
    noAccessDisabled,
  })
  const toolTip = overlayMessage || lockToolTip
  // Uploading adds a file to the survey, which needs the survey content
  // permission, as the server and the classic editor check. Removing only
  // changes the theme option.
  const [hasSurveyUpdatePermission] = useAppState(
    STATES.HAS_SURVEY_UPDATE_PERMISSION
  )
  const isUploadLocked = noPermissionDisabled && !hasSurveyUpdatePermission
  const EMPTY_ZONE_TEXT = t('Drop image here or click here to select a file')
  const { fileService } = useFileService()

  const onChange = (filePath) => {
    if (!filePath) {
      return
    }
    const nativeKey = setting?.keyPath.split('.').pop() // brandlogo | backgroundimage
    const fileName = filePath.split('/').pop()
    const updateValue = `image::survey::${fileName}`

    const settingOptions = {
      entity: Entities.themeSettings,
      keyPath: `themesettings.${nativeKey}`,
      type: 'dropdown',
      formatUpdateValue: () => {
        const customSettingUpdate = {
          updateValueKey: nativeKey,
          updateOperationKey: nativeKey,
          updateValue: updateValue,
          operationValue: fileName,
          filePath,
        }

        customSettingUpdate.secondaryKey = nativeKey
        customSettingUpdate.secondaryValue = updateValue

        return customSettingUpdate
      },
    }
    update(updateValue, settingOptions)
  }

  // to update imageFileList ( used for select ) when new image is uploaded
  const onDelete = () => {
    const nativeKey = setting?.keyPath.split('.').pop() // brandlogo | backgroundimage
    const updateValue = null

    const settingOptions = {
      entity: Entities.themeSettings,
      keyPath: `themesettings.${nativeKey}`,
      formatUpdateValue: () => {
        return {
          updateValueKey: nativeKey,
          updateOperationKey: nativeKey,
          updateValue,
          operationValue: updateValue,
        }
      },
    }

    update(updateValue, settingOptions)
  }

  // Users who may not upload don't see an empty upload zone at all
  if ((isPermissionLocked || isUploadLocked) && !previewUrl) {
    return null
  }

  return (
    <TooltipContainer tip={toolTip} showTip={isDisabled && !!toolTip}>
      <div className="mt-3">
        <DropZone
          disabled={isDisabled}
          uploadDisabled={isUploadLocked}
          fileService={fileService}
          emptyZoneText={EMPTY_ZONE_TEXT}
          previewUrlInit={
            previewUrl ? process.env.REACT_APP_SITE_URL + previewUrl : null
          }
          cleanPreviewOnInitValueChange={true}
          onChange={onChange}
          onDelete={onDelete}
          previewCover={false}
        />
      </div>
    </TooltipContainer>
  )
}

export default ThemeOptionsImageUpload
