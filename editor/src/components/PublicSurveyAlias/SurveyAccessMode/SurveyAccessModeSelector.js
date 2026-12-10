import React, { useMemo, useEffect, useState } from 'react'
import { Dropdown } from 'react-bootstrap'
import classNames from 'classnames'

import {
  ACCESS_MODES,
  Entities,
  getTooltipMessages,
  Operations,
  OperationsBuffer,
  QUEUED_ACCESS_MODE_SWITCH_HAS_TOKENS_KEY,
  SAVE_ERROR_CODES,
  STATES,
} from 'helpers'
import { getOperationPermissionStates } from 'helpers/Buffer/getOperationPermissionState'
import {
  useAppState,
  useBuffer,
  useOperationCallback,
  useSurveyArchive,
} from 'hooks'
import { ArrowDownIcon, CheckIcon } from 'components/icons'
import { queryClient } from 'queryClient'
import { TooltipContainer } from 'components/TooltipContainer/TooltipContainer'

import {
  handleSurveyAccessModeChange,
  getSurveyAccessModeOptions,
} from './surveyAccessModeHandler'

export const SurveyAccessModeSelector = ({
  parentName = null,
  survey,
  currentSurveyAccessMode,
  onSurveyAccessModeChange,
  createBufferOperation,
  addToBuffer,
  update,
}) => {
  const { fetchFilteredSurveyArchivesByBase } = useSurveyArchive(survey.sid)
  const surveyAccessModeChangeOptions = useMemo(
    () => getSurveyAccessModeOptions(),
    []
  )
  const [selectedAccessMode, setSelectedAccessMode] = useState(
    survey?.access_mode === ACCESS_MODES.CLOSED
      ? surveyAccessModeChangeOptions.closed.key
      : surveyAccessModeChangeOptions.open.key
  )

  // The access mode is a survey setting: It needs the settings permission
  const [hasUpdatePermission = false] = useAppState(
    STATES.HAS_SURVEY_SETTINGS_UPDATE_PERMISSION
  )
  const [canCreateTokens] = useAppState(STATES.HAS_TOKENS_CREATE_PERMISSION)
  const [canDeleteTokens] = useAppState(STATES.HAS_TOKENS_DELETE_PERMISSION)
  const [, setPermissionsReloadRequest] = useAppState(
    STATES.PERMISSIONS_RELOAD_REQUEST,
    null,
    { meta: { persist: false } }
  )
  const { subscribeToOperationFinish } = useOperationCallback()
  // Whether the survey had a participant table before the queued switch: The
  // switch changes it on the screen, and taking it back restores it. Kept in
  // the query cache, not in the component: A language change renders the
  // sharing overview again. Not saved in the browser, as the queue isn't.
  const hasTokensBeforeQueuedSwitchKey = [
    QUEUED_ACCESS_MODE_SWITCH_HAS_TOKENS_KEY,
    survey.sid,
  ]
  // The permission reload of the queued switch, removed with the switch. Kept
  // there as well: Taking the switch back after the sharing overview was
  // rendered again removes it too.
  const queuedSwitchReloadKey = [...hasTokensBeforeQueuedSwitchKey, 'reload']
  const removeQueuedSwitch = () =>
    [hasTokensBeforeQueuedSwitchKey, queuedSwitchReloadKey].forEach(
      (queryKey) => queryClient.removeQueries({ queryKey, exact: true })
    )
  const { operationsBuffer, removeOperationFromBuffer } = useBuffer()
  // A switch that wasn't sent yet: The saved mode is still the other one,
  // and the user may go back to it, which discards the queued switch
  const queuedChange = operationsBuffer.getOperation(
    survey.sid,
    Operations.update,
    Entities.accessMode
  )
  const selectedValue = surveyAccessModeChangeOptions[selectedAccessMode]?.value
  const savedAccessModeValue = queuedChange
    ? Object.values(surveyAccessModeChangeOptions).find(
        (option) => option.value !== queuedChange.props?.accessMode
      )?.value
    : selectedValue
  const permissionValues = {
    [STATES.HAS_SURVEY_SETTINGS_UPDATE_PERMISSION]: hasUpdatePermission,
    [STATES.HAS_TOKENS_CREATE_PERMISSION]: canCreateTokens,
    [STATES.HAS_TOKENS_DELETE_PERMISSION]: canDeleteTokens,
  }
  // Switching also creates or deletes the participant table: Only offer the
  // modes the user may switch to from the saved mode, as the save queue and
  // the server check it
  const canSelectAccessMode = (key) =>
    key === selectedAccessMode ||
    surveyAccessModeChangeOptions[key].value === savedAccessModeValue ||
    getOperationPermissionStates(
      {
        entity: Entities.accessMode,
        op: 'update',
        props: { accessMode: surveyAccessModeChangeOptions[key].value },
      },
      { access_mode: savedAccessModeValue }
    ).every((state) => permissionValues[state] === true)

  const onAccessModeSelect = (accessModeKey) => {
    const newAccessMode = surveyAccessModeChangeOptions[accessModeKey]
    if (!newAccessMode || newAccessMode.value === currentSurveyAccessMode) {
      return
    }
    // Going back to the saved mode only discards the queued switch. If it was
    // sent in the meantime, a switch back is queued instead, as usual.
    const isCancellingQueuedChange =
      !!queuedChange &&
      newAccessMode.value === savedAccessModeValue &&
      removeOperationFromBuffer(
        survey.sid,
        Operations.update,
        Entities.accessMode
      )
    if (isCancellingQueuedChange) {
      queryClient.getQueryData(queuedSwitchReloadKey)?.unsubscribe()
      queryClient.removeQueries({
        queryKey: queuedSwitchReloadKey,
        exact: true,
      })
    }
    const hasTokensBefore = survey.hasTokens
    const isSwitchShown = handleSurveyAccessModeChange({
      survey,
      currentSurveyAccessMode,
      newAccessMode,
      setSelectedAccessMode,
      onSurveyAccessModeChange,
      createBufferOperation,
      addToBuffer: isCancellingQueuedChange ? () => true : addToBuffer,
      update,
      // Nothing changed on the server: No hint about the switch
      showMessage: !isCancellingQueuedChange,
      restoredHasTokens: isCancellingQueuedChange
        ? queryClient.getQueryData(hasTokensBeforeQueuedSwitchKey)
        : undefined,
    })
    // Refused by the save queue: Nothing will be saved
    if (!isSwitchShown) {
      return
    }
    if (isCancellingQueuedChange) {
      removeQueuedSwitch()
    } else {
      queryClient.setQueryData(hasTokensBeforeQueuedSwitchKey, hasTokensBefore)
      const savedAccessMode = Object.values(surveyAccessModeChangeOptions).find(
        (option) => option.value === currentSurveyAccessMode
      )
      // This switch's own subscription: A later switch, e.g. one queued while
      // this one is being saved, takes over the queued switch's state
      let unsubscribe = null
      // The switch is done with: Saved, or dropped from the save queue
      const finishQueuedSwitch = () => {
        unsubscribe?.()
        // A later switch is still queued: Its state stays
        if (
          queryClient.getQueryData(queuedSwitchReloadKey)?.unsubscribe !==
          unsubscribe
        ) {
          return
        }
        // It can't be taken back anymore
        removeQueuedSwitch()
      }
      // Switching creates or deletes the participant table, which changes
      // e.g. whether the user may export the survey archive. Not only once: A
      // failed save keeps the switch queued and sends it again later.
      unsubscribe = subscribeToOperationFinish({
        entity: Entities.accessMode,
        operation: Operations.update,
        id: survey.sid,
        // Only this switch: Not e.g. a switch back that was sent already
        match: (operation) =>
          operation.props?.accessMode === newAccessMode.value,
        once: false,
        callback: () => {
          finishQueuedSwitch()
          setPermissionsReloadRequest(Date.now())
        },
        // Refused without the permission, e.g. taken away meanwhile: Sending
        // it again can't help, so the saved access mode is shown again, and
        // the permissions are loaded again
        onError: (failedOperation) => {
          if (
            Number(failedOperation?.code) === SAVE_ERROR_CODES.PERMISSION_DENIED
          ) {
            removeOperationFromBuffer(
              survey.sid,
              Operations.update,
              Entities.accessMode
            )
            // Only what the switch changed: This survey object is from when
            // the switch was made, and other values may have changed since
            const restored = { hasTokens: hasTokensBefore }
            if (savedAccessMode) {
              onSurveyAccessModeChange(savedAccessMode.value)
              setSelectedAccessMode(savedAccessMode.key)
              restored.access_mode = savedAccessMode.value
            }
            Object.assign(survey, restored)
            update(restored)
            finishQueuedSwitch()
            setPermissionsReloadRequest(Date.now())
            return
          }
          // The queue is updated before: Wait for the next save while the
          // switch is still queued, e.g. not when the server dropped it
          const isStillQueued = !!new OperationsBuffer(
            queryClient.getQueryData([STATES.BUFFER])
          ).getOperation(survey.sid, Operations.update, Entities.accessMode)
          if (!isStillQueued) {
            finishQueuedSwitch()
          }
        },
      })
      queryClient.setQueryData(queuedSwitchReloadKey, { unsubscribe })
    }

    setSelectedAccessMode(newAccessMode.key)
  }

  useEffect(() => {
    fetchFilteredSurveyArchivesByBase(survey.sid)
  }, [survey, selectedAccessMode])

  return (
    <div className="survey-access-mode mb-3" data-testid="access-mode-heading">
      <h5 className="med16-c mb-4">
        {t('Select how you want to share your survey')}
      </h5>
      {/* Disabled without the permission, and the row takes no mouse events:
          The tooltip around it tells the user why */}
      <TooltipContainer
        as="div"
        placement="bottom"
        showTip={!hasUpdatePermission}
        tip={getTooltipMessages().NO_PERMISSION}
      >
        <div
          className={`row ${parentName !== 'Overview' ? 'gx-3' : 'gx-1'} ${!hasUpdatePermission ? 'disable-settings' : ''}`}
        >
          <div
            className={classNames(
              'fill-grape col-auto d-flex align-items-center',
              { 'pe-0': parentName !== 'Overview' }
            )}
          >
            <div className="d-flex align-items-center me-2">
              {surveyAccessModeChangeOptions[selectedAccessMode].icon}
            </div>
          </div>
          <div
            className={classNames('col d-flex flex-grow-1 flex-column', {
              'ps-0': parentName !== 'Overview',
            })}
          >
            <div className="flex-grow-1">
              <Dropdown
                className="survey-access-mode-dropDown"
                onSelect={(eventKey) => {
                  if (hasUpdatePermission) {
                    onAccessModeSelect(eventKey)
                  }
                }}
              >
                <Dropdown.Toggle
                  className={classNames(
                    'access-mode-toggle text-start border-0 ps-2 pe-2',
                    { disable: !hasUpdatePermission }
                  )}
                  data-testid="access-mode-toggle"
                  aria-disabled={!hasUpdatePermission}
                >
                  <div className="d-flex align-items-start justify-content-start">
                    <div className="med14-c text-black">
                      {surveyAccessModeChangeOptions[selectedAccessMode].label}
                    </div>
                    <ArrowDownIcon
                      className="access-mode-dropdown-icon ms-3"
                      height={20}
                      width={20}
                    />
                  </div>
                </Dropdown.Toggle>

                <Dropdown.Menu
                  className="w-100"
                  data-testid="access-mode-menu"
                  role="menu"
                >
                  {Object.entries(surveyAccessModeChangeOptions)
                    .filter(([key]) => canSelectAccessMode(key))
                    .map(([key, option]) => (
                      <Dropdown.Item
                        eventKey={key}
                        key={key}
                        className={classNames(
                          'survey-access-mode-dropdown-item',
                          { 'disable ': !hasUpdatePermission }
                        )}
                        role="menuitem"
                      >
                        <div
                          className={classNames('row gx-1 p-2', {
                            'active-access-mode': selectedAccessMode === key,
                          })}
                        >
                          <div className="col-auto d-flex align-items-center">
                            <span>{option.icon}</span>
                          </div>
                          <div className="col">
                            <div className="med14-c">{option.label}</div>
                            <div className="reg14 text-wrap">
                              {option.description}
                            </div>
                          </div>
                          <div className="col-auto ps-2 d-flex align-items-center justify-content-end">
                            {selectedAccessMode === key && (
                              <div data-testid="check-icon">
                                <CheckIcon />
                              </div>
                            )}
                          </div>
                        </div>
                      </Dropdown.Item>
                    ))}
                </Dropdown.Menu>
              </Dropdown>
            </div>
            <div className="reg14 ps-2 pb-2">
              {surveyAccessModeChangeOptions[selectedAccessMode].description}
            </div>
          </div>
        </div>
      </TooltipContainer>
    </div>
  )
}
