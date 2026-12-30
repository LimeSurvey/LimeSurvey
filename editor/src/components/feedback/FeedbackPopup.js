import { useEffect, useId, useMemo, useRef, useState } from 'react'
import { Button, Card, Form } from 'react-bootstrap'

import { useFeedbackForm, useCookieFeedbackStore } from 'hooks'
import {
  FEEDBACK_TYPES,
  FeedbackEventHandler,
  getFeedbackConfigs,
} from 'helpers'
import { CloseIcon } from 'components/icons'

export const FeedbackPopup = () => {
  const { updateFeedbackData } = useCookieFeedbackStore()
  const { showFeedbackForm, trackInitialLoad, shouldShowFeedback } =
    useFeedbackForm()

  const [isFeedbackPopupVisible, setFeedbackPopupVisible] = useState(false)
  const [currentFeedbackType, setCurrentFeedbackType] = useState(null)
  const popupId = useId()
  const popupRef = useRef(null)
  // The element to give the focus back to when a requested popup closes
  const openerRef = useRef(null)
  const [isRequested, setIsRequested] = useState(false)

  // check if general feedback popup should be shown
  useEffect(() => {
    trackInitialLoad(FEEDBACK_TYPES.GENERAL)

    const checkAndShowFeedback = () => {
      if (
        shouldShowFeedback(FEEDBACK_TYPES.GENERAL) &&
        !isFeedbackPopupVisible &&
        !currentFeedbackType
      ) {
        setCurrentFeedbackType(FEEDBACK_TYPES.GENERAL)
        setFeedbackPopupVisible(true)
        updateFeedbackData(FEEDBACK_TYPES.GENERAL, {
          previouslyShown: new Date().toISOString(),
        })
      }
    }

    checkAndShowFeedback()

    const intervalId = setInterval(checkAndShowFeedback, 60000) // Check every minute

    return () => clearInterval(intervalId)
  }, [
    isFeedbackPopupVisible,
    currentFeedbackType,
    shouldShowFeedback,
    updateFeedbackData,
  ])

  // Listen for manually triggered feedback events
  useEffect(() => {
    const onFeedbackRequest = (event) => {
      const { feedbackType } = event.detail
      if (!shouldShowFeedback(feedbackType)) return

      // Asked for by the user: The focus may move to the popup
      // A request while the popup is open and focused keeps the first opener
      if (!popupRef.current?.contains(document.activeElement)) {
        openerRef.current = document.activeElement
      }
      setIsRequested(true)
      setCurrentFeedbackType(feedbackType)
      setFeedbackPopupVisible(true)
    }

    const unsubscribe =
      FeedbackEventHandler.onFeedbackRequested(onFeedbackRequest)
    return unsubscribe
  }, [shouldShowFeedback])

  const currentConfig = useMemo(
    () => getFeedbackConfigs()[currentFeedbackType],
    [currentFeedbackType]
  )

  // A popup the user asked for takes the focus. One that shows up on its own
  // doesn't, so it can't interrupt typing in the editor
  useEffect(() => {
    if (isFeedbackPopupVisible && isRequested) {
      popupRef.current?.focus()
    }
  }, [isFeedbackPopupVisible, isRequested])

  const handleClose = () => {
    setFeedbackPopupVisible(false)
    setCurrentFeedbackType(null)
    if (isRequested) {
      openerRef.current?.focus?.()
    }
    openerRef.current = null
    setIsRequested(false)
  }

  const handleKeyDown = (event) => {
    if (event.key === 'Escape') {
      event.stopPropagation()
      handleClose()
    }
  }

  const handleOK = () => {
    showFeedbackForm(currentFeedbackType)
    updateFeedbackData(currentFeedbackType, { feedbackGiven: true })
    handleClose()
  }

  const handleDontAskAgain = (e) => {
    updateFeedbackData(currentFeedbackType, { dontAskAgain: e.target.checked })
  }

  if (!currentFeedbackType) return null

  return (
    <Card
      ref={popupRef}
      // Not modal: The editor stays usable while the popup is open
      role="dialog"
      aria-labelledby={`${popupId}-title`}
      aria-describedby={`${popupId}-description`}
      tabIndex={-1}
      onKeyDown={handleKeyDown}
      style={{
        position: 'fixed',
        bottom: 60,
        right: 10,
        zIndex: 1060,
        width: 600,
        display: isFeedbackPopupVisible ? 'block' : 'none',
      }}
    >
      <Card.Body className="relative">
        <div className="d-flex justify-content-between">
          <Card.Title as="h2" className="title" id={`${popupId}-title`}>
            {currentConfig.title}
          </Card.Title>
          <Button
            variant="link"
            className="feedback-popup-close-button p-0 border-0"
            onClick={handleClose}
            aria-label={t('Close')}
          >
            <CloseIcon
              className="text-black fill-current"
              width={28}
              height={28}
            />
          </Button>
        </div>
        <div className="mb-4" id={`${popupId}-description`}>
          {currentConfig.description}
        </div>
        <div className="feedback-popup-checkbox-container">
          <Form.Check
            // The id links the label to the checkbox
            id={`${popupId}-dont-ask-again`}
            label={t("Don't ask again")}
            type="checkbox"
            onClick={handleDontAskAgain}
          />
        </div>
        <div className="d-flex justify-content-end gap-2 mt-2">
          <Button
            variant="outline-dark"
            className="feedback-popup-buttons btn-lg"
            onClick={handleClose}
          >
            {t('Not now')}
          </Button>
          <Button
            variant="primary"
            className="feedback-popup-buttons btn-lg"
            onClick={handleOK}
          >
            {currentConfig.primaryCTA || t('OK')}
          </Button>
        </div>
      </Card.Body>
    </Card>
  )
}
