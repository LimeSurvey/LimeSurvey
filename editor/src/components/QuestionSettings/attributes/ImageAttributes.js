import React, { useEffect, useRef, useState } from 'react'
import { Button, Form } from 'react-bootstrap'
import { Direction } from 'react-range'

import {
  AlignButtons,
  DropZone,
  ImageEditor,
  InputRange,
  ToggleButtons,
} from 'components/UIComponents'
import { DeleteIconFilled, EditIcon } from 'components/icons'
import { useFileService } from 'hooks'
import { useFieldLock } from 'hooks/useFieldLock'
import { TooltipContainer } from 'components/TooltipContainer/TooltipContainer'
import {
  getImageObjectFromJsonData,
  getAndGenerateImageStyles,
  getClearedImageObject,
} from 'helpers/surveyImage'
import { getYesNoOptions, isTrue } from 'helpers'
import classNames from 'classnames'

// Stable empty object reference so the `value` prop doesn't change identity
// on every render when `welcomeImage`/`value` is undefined. Using an inline
// default (`value = {}`) creates a brand new object on every call, which
// breaks the useEffect dependency below and causes an infinite render loop.
const EMPTY_IMAGE_VALUE = {}

/**
 * Renders the image upload with its alignment, opacity, brightness, radius and alt text controls.
 * @param {Object} props Component properties.
 * @param {Function} props.update Saves the changed image attribute.
 * @param {Object|string} props.value The image attribute.
 * @param {boolean} props.isSimpleSettings Whether the image is shown in the simple settings.
 * @param {boolean} props.disabled Whether the image is disabled for another reason.
 * @param {boolean} props.activeDisabled Whether the image is locked because the survey is active.
 * @param {boolean} props.noPermissionDisabled Whether the image is locked without survey update permission.
 * @param {boolean} props.noAccessDisabled Whether the image is locked because the user has no access to it.
 * @param {string} props.wrapperClass Extra classes for the wrapper.
 * @returns {?JSX.Element} The image attributes, or nothing when the user may not upload and no image is set.
 */
export const ImageAttributes = ({
  update,
  value = EMPTY_IMAGE_VALUE,
  isSimpleSettings = false,
  disabled = false,
  activeDisabled = false,
  noPermissionDisabled = false,
  noAccessDisabled = false,
  wrapperClass = '',
}) => {
  const { isDisabled, isReadOnly, isPermissionLocked, toolTip } = useFieldLock({
    activeDisabled,
    disabled,
    noPermissionDisabled,
    noAccessDisabled,
  })
  const charLimit = 125
  const [show, setShow] = useState(false)
  const [imageState, setImageState] = useState(() =>
    getImageObjectFromJsonData(value)
  )
  const [previewUrl, setPreviewUrl] = useState(() => {
    const obj = getImageObjectFromJsonData(value)
    return obj.imagePath ? obj.imagePreviewUrl : null
  })
  const [showAltText, setShowAltText] = useState(() => {
    const obj = getImageObjectFromJsonData(value)
    return !!obj.imageAltText
  })
  const [remainingChars, setRemainingChars] = useState(() => {
    const obj = getImageObjectFromJsonData(value)
    return charLimit - (obj.imageAltText?.length || 0)
  })
  const dropzoneRef = useRef(null)
  const { fileService } = useFileService()

  // Keep state in sync when value changes (e.g. after a save confirmation)
  useEffect(() => {
    const imageObject = getImageObjectFromJsonData(value)
    setImageState(imageObject)
    setRemainingChars(charLimit - (imageObject.imageAltText?.length || 0))
    setShowAltText(!!imageObject.imageAltText)

    if (imageObject && imageObject.imagePath) {
      setPreviewUrl(imageObject.imagePreviewUrl)
    } else {
      setPreviewUrl(null)
    }
  }, [value])

  const updateImageState = (changes) => {
    // Create new state with changes
    const newImageState = {
      ...imageState,
      ...changes,
    }

    // Generate styles if needed
    if (
      changes.imageBrightness !== undefined ||
      changes.imageRadius !== undefined ||
      changes.imageOpacity !== undefined
    ) {
      newImageState.imageStyles = getAndGenerateImageStyles(newImageState)
    }
    // Update component state
    setImageState(newImageState)

    // Create object for saving to backend
    const saveObject = {
      image_path: newImageState.imagePath || '',
      image_align: newImageState.imageAlign || 'left',
      image_opacity:
        newImageState.imageOpacity === undefined
          ? 100
          : newImageState.imageOpacity,
      image_brightness: newImageState.imageBrightness || 0,
      image_radius: newImageState.imageRadius || 0,
      image_alt_text: newImageState.imageAltText || '',
      image_styles: getAndGenerateImageStyles(newImageState, true),
    }

    // Save to backend
    update(JSON.stringify(saveObject))
  }

  const handleImageChange = (imagePath) => {
    const encodedPath = encodeURI(imagePath)
    updateImageState({ imagePath: encodedPath })
  }

  const handleAlignChange = (alignValue) => {
    updateImageState({ imageAlign: alignValue })
  }

  const handleOpacityChange = (opacityValue) => {
    updateImageState({ imageOpacity: opacityValue[0] })
  }

  const handleBrightnessChange = (brightnessValue) => {
    updateImageState({ imageBrightness: brightnessValue[0] })
  }

  const handleRadiusChange = (radiusValue) => {
    updateImageState({ imageRadius: radiusValue[0] })
  }

  const handleAltTextChange = (altTextValue) => {
    updateImageState({ imageAltText: altTextValue })
  }

  const handleAltTextToggle = (toggleValue) => {
    const isYes = isTrue(toggleValue)
    setShowAltText(isYes)
    if (!isYes) {
      setRemainingChars(charLimit)
      handleAltTextChange('')
    }
  }

  const onChangePreview = (previewUrl) => {
    setPreviewUrl(previewUrl)
  }

  const handleDeleteImage = () => {
    updateImageState(getClearedImageObject())
    setPreviewUrl(null)
  }

  const handleEditModalSave = (imageObject) => {
    updateImageState({
      imageZoom: imageObject.imageZoom,
      imageRotate: imageObject.imageRotate,
      imageRadius: imageObject.imageRadius,
      imagePositionX: imageObject.imagePositionX,
      imagePositionY: imageObject.imagePositionY,
      imageStyles: imageObject.imageStyles,
    })
  }

  const handleClose = () => setShow(false)

  // Users who may not upload see nothing of an empty image setting
  if (isPermissionLocked && !previewUrl) {
    return null
  }

  return (
    <>
      <div className={classNames('mb-3', wrapperClass)}>
        {isSimpleSettings && <hr className="mb-3" />}
        <TooltipContainer tip={toolTip} showTip={isDisabled && !!toolTip}>
          <DropZone
            ref={dropzoneRef}
            key={`dropzone-${previewUrl ? 'with-image' : 'empty'}`}
            previewUrlInit={previewUrl}
            onChangePreview={onChangePreview}
            fileService={fileService}
            onChange={handleImageChange}
            labelText={t('Background image')}
            image={previewUrl}
            dataTestId="add-image-or-video"
            trashIconEnabled={false}
            disabled={isDisabled}
            fixedHeight="80px"
          />
        </TooltipContainer>

        {previewUrl && (
          <>
            {/* Replace and delete are hidden while the image is locked */}
            {!isDisabled && (
              <div
                className="mt-2 d-flex justify-content-end"
                data-testid="image-or-video-edit-delete"
              >
                <Button
                  className="ms-2 btn-sm-sidebar"
                  onClick={() => dropzoneRef.current?.open()}
                  variant="secondary"
                  aria-label={t('Replace image')}
                >
                  <EditIcon className="fill-current" width={16} height={16} />
                </Button>
                <Button
                  onClick={handleDeleteImage}
                  variant="secondary"
                  className="ms-2 btn-sm-sidebar"
                  aria-label={t('Delete image')}
                >
                  <DeleteIconFilled width={16} height={16} />
                </Button>
              </div>
            )}
            {/* The settings stay visible, but can't be changed while locked */}
            <>
              <div className={'qe-input-group multi-settings'}>
                <AlignButtons
                  update={handleAlignChange}
                  labelText={t('Alignment')}
                  value={imageState.imageAlign}
                  disabled={isDisabled}
                />
              </div>
              <div
                className={
                  'qe-input-group image-attributes-range multi-settings'
                }
              >
                <InputRange
                  key="opacity"
                  onChange={handleOpacityChange}
                  labelText={t('Opacity')}
                  min={0}
                  max={100}
                  value={imageState.imageOpacity}
                  step={1}
                  direction={Direction.Right}
                  disabled={isDisabled}
                />
              </div>
              <div
                className={
                  'qe-input-group image-attributes-range multi-settings'
                }
              >
                <InputRange
                  key="brightness"
                  onChange={handleBrightnessChange}
                  labelText={t('Brightness')}
                  min={-100}
                  max={100}
                  value={imageState.imageBrightness}
                  step={1}
                  direction={Direction.Right}
                  disabled={isDisabled}
                />
              </div>
              <div
                className={
                  'qe-input-group image-attributes-range multi-settings'
                }
              >
                <InputRange
                  key="radius"
                  onChange={handleRadiusChange}
                  labelText={t('Radius')}
                  min={0}
                  max={50}
                  value={imageState.imageRadius}
                  step={1}
                  direction={Direction.Right}
                  disabled={isDisabled}
                />
              </div>
              <div className="qe-input-group multi-settings">
                <Form.Label>{t('Alt text')}</Form.Label>
                <ToggleButtons
                  id="alt-text-toggle"
                  toggleOptions={getYesNoOptions()}
                  value={showAltText ? '1' : '0'}
                  onChange={handleAltTextToggle}
                  disabled={isDisabled}
                />
                {showAltText && (
                  <div className="position-relative mt-2">
                    <Form.Control
                      value={imageState.imageAltText}
                      className="textarea"
                      maxLength={charLimit}
                      placeholder={t('Image description')}
                      as="textarea"
                      rows={6}
                      data-testid="alt-text"
                      disabled={isDisabled && !isReadOnly}
                      readOnly={isReadOnly}
                      onChange={(e) => {
                        if (charLimit) {
                          let remains = charLimit - e.target.value.length
                          setRemainingChars(remains) // Update characters remaining every change.
                        }
                        handleAltTextChange(e.target.value)
                      }}
                    />
                    <p
                      className="bottom-0 position-absolute"
                      style={{
                        right: '10px',
                        color: getCharactersColor(remainingChars, charLimit),
                      }}
                    >
                      {remainingChars}/{charLimit}
                    </p>
                  </div>
                )}
              </div>
            </>
            <ImageEditor
              showModal={show}
              onClose={handleClose}
              onChange={(imageObject) => handleEditModalSave(imageObject)}
              imageObject={imageState}
            />
          </>
        )}
      </div>
    </>
  )
}

export const getCharactersColor = (remainingChars, maxChars) => {
  const ratio = remainingChars / maxChars
  if (ratio >= 0.2) return '#1A7A47'
  if (ratio >= 0.06) return '#8F5A00'
  if (ratio >= 0 || ratio < 0) return '#D12323'
}

// Shows the lock tooltip itself, so Setting doesn't add a second one
ImageAttributes.handlesLockTooltip = true
