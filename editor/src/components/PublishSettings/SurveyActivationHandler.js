import {
  forwardRef,
  useEffect,
  useImperativeHandle,
  useRef,
  useState,
} from 'react'
import { useNavigate, useParams } from 'react-router-dom'

import {
  createBufferOperation,
  Entities,
  errorToast,
  GetInvalidSurveyObjects,
  htmlPopup,
  Operations,
  STATES,
  Toast,
  isSurveyExpired,
  SURVEY_MENU_TITLES,
} from 'helpers'
import {
  useAppState,
  useBuffer,
  useFocused,
  useSurvey,
  useOperationCallback,
  useSurveyArchive,
} from 'hooks'
import { queryClient } from 'queryClient'
import { ComponentModal } from 'components/Modals'
import { getSharingPanels } from 'shared/getSharingPanels'
import {
  getPublicationPath,
  getSurveyDeactivationPopupOptions,
  getSurveyDeactivationToastOptions,
  getSurveyPauseToastOptions,
  getSurveyReactivationPopupOptions,
  SURVEY_STATUS_SWITCH_TYPES,
  SurveyOverview,
} from 'components'
import { getHiddenStatusSwitchChoices } from 'components/SurveyStatusSwitchPopup/getHiddenStatusSwitchChoices'

const SurveyActivationHandler = forwardRef(
  ({ showOverViewModal, setShowOverViewModal }, ref) => {
    const { surveyId: surveyIdParam } = useParams()
    const { survey = {}, update } = useSurvey(surveyIdParam)
    const {
      surveyArchives,
      hasArchivedParticipants,
      fetchSurveyArchives,
      loadSurveyArchives,
    } = useSurveyArchive(surveyIdParam)
    const { setFocused } = useFocused()
    const { operationsBuffer, addToBuffer, canAddToBuffer } = useBuffer()
    const navigate = useNavigate()
    const { subscribeToOperationFinish } = useOperationCallback()
    const [activeLanguage] = useAppState(STATES.ACTIVE_LANGUAGE)
    const [numberOfQuestions] = useAppState(STATES.NUMBER_OF_QUESTIONS)
    const [isSurveyActiveAfterPublish, setIsSurveyActiveAfterPublish] =
      useState(false)

    // Activation has its own permission, independent of updating the survey
    const [hasSurveyActivationPermission] = useAppState(
      STATES.HAS_SURVEY_ACTIVATION_PERMISSION
    )
    const [canUpdateSettings] = useAppState(
      STATES.HAS_SURVEY_SETTINGS_UPDATE_PERMISSION
    )
    const [canCreateResponses] = useAppState(
      STATES.HAS_RESPONSES_CREATE_PERMISSION
    )
    const [canCreateParticipants] = useAppState(
      STATES.HAS_TOKENS_CREATE_PERMISSION
    )
    const [isSurveyActive, setIsSurveyActive] = useAppState(
      STATES.IS_SURVEY_ACTIVE,
      false
    )

    const [, setSurveyPublishRunning] = useAppState(
      STATES.SURVEY_PUBLISH_RUNNING,
      false
    )
    // The survey open now: Callbacks that finish later, after awaiting the
    // archives or the save, compare their survey with it
    // The demo's /survey route has no survey id: Its survey is the loaded one
    const openSurveyId = surveyIdParam ?? survey.sid
    const openSurveyIdRef = useRef(openSurveyId)
    openSurveyIdRef.current = openSurveyId
    /**
     * Returns whether the survey is still the one open in the editor.
     * @param {number|string} surveyId The survey to check.
     * @returns {boolean} Whether it is open.
     */
    const isSurveyOpen = (surveyId) =>
      String(surveyId) === String(openSurveyIdRef.current)
    const selectedArchiveTableRef = useRef(null)
    // The response archives offered in the popup, newest first
    const offeredArchivesRef = useRef([])

    /**
     * Creates the changes of a status switch: The status change, and the
     * response restore when the responses are kept.
     * @param {string} switchType The status change, one of SURVEY_STATUS_SWITCH_TYPES.
     * @returns {Object[]} The changes, saved together.
     */
    const createStatusSwitchOperations = (switchType) => {
      const operationProps = { anonymized: false }
      let shouldCallImport = false

      switch (switchType) {
        case SURVEY_STATUS_SWITCH_TYPES.DEACTIVATE:
          operationProps.deactivate = true
          break
        case SURVEY_STATUS_SWITCH_TYPES.PAUSE:
          operationProps.expire = true
          break
        case SURVEY_STATUS_SWITCH_TYPES.START_FROM_SCRATCH:
          operationProps.activate = true
          break
        case SURVEY_STATUS_SWITCH_TYPES.KEEP_RESPONSES:
          operationProps.activate = true
          shouldCallImport = true
          break
      }

      const operations = [
        createBufferOperation(survey.sid).surveyStatus().update(operationProps),
      ]

      if (shouldCallImport) {
        const archiveTimestamp = selectedArchiveTableRef.current
          ? selectedArchiveTableRef.current.timestamp
          : offeredArchivesRef.current[0].timestamp
        const importResponsesOperation = createBufferOperation(survey.sid)
          .importResponses()
          .update({
            preserveIDs: false,
            timestamp: +archiveTimestamp,
          })

        operations.push(importResponsesOperation)
      }

      return operations
    }

    const isSurveyInvalid = () => {
      const invalidSurveyObjects = GetInvalidSurveyObjects(survey)

      const groupKeys = Object.keys(
        invalidSurveyObjects?.gid ? invalidSurveyObjects?.gid : {}
      )
      const questionKeys = Object.keys(
        invalidSurveyObjects?.qid ? invalidSurveyObjects?.qid : {}
      )

      if (groupKeys.length) {
        const firstGroup = invalidSurveyObjects.gid[groupKeys[0]]
        setFocused(
          {
            ...survey.questionGroups[firstGroup.groupIndex],
          },
          firstGroup.groupIndex
        )
      }

      if (questionKeys.length) {
        const firstQuestion = invalidSurveyObjects.qid[questionKeys[0]]
        setFocused(
          {
            ...survey.questionGroups[firstQuestion.groupIndex].questions[
              firstQuestion.questionIndex
            ],
          },
          firstQuestion.groupIndex,
          firstQuestion.questionIndex
        )
      }

      return questionKeys.length || groupKeys.length
    }

    /**
     * Queues the status change of the survey and waits for it to be saved.
     * @param {string} switchType The status change, one of SURVEY_STATUS_SWITCH_TYPES.
     * @param {boolean} shouldActivate Whether the survey is activated.
     * @returns {void}
     */
    const handleStatusSwitchAction = (switchType, shouldActivate) => {
      // Asked for another survey, e.g. in a popup opened before a survey switch
      if (!isSurveyOpen(survey.sid)) {
        return
      }
      const isPauseSwitch = switchType === SURVEY_STATUS_SWITCH_TYPES.PAUSE
      const isSurveyActiveAfterOperation = shouldActivate || isPauseSwitch
      const switchedSurveyId = survey.sid
      // All or nothing: Activating without the chosen restore would start
      // with an empty response table
      const operations = createStatusSwitchOperations(switchType)
      if (!operations.every((operation) => canAddToBuffer(operation))) {
        errorToast(t("Not saved: You don't have permission for this change."))
        return
      }

      setSurveyPublishRunning(true)
      subscribeToOperationFinish({
        entity: Entities.surveyStatus,
        operation: Operations.update,
        callback: (extraData) => {
          // Saved after the user opened another survey: Its state stays as is
          if (!isSurveyOpen(switchedSurveyId)) {
            setSurveyPublishRunning(false)
            return
          }
          onSwitchComplete(isSurveyActiveAfterOperation, switchType, extraData)
        },
        onError: () => setSurveyPublishRunning(false),
      })
      operations.forEach((operation) => addToBuffer(operation))
    }

    /**
     * Activates or deactivates the survey, after asking how when there is a choice.
     * @returns {Promise<void>}
     */
    const togglePublish = async () => {
      const shouldActivate = !isSurveyActive
      const surveyIsExpired = isSurveyExpired(survey.expires)
      setShowOverViewModal(false)

      if (isSurveyInvalid()) {
        errorToast(
          'Invalid survey questions. Please resolve the errors and try again.'
        )
        return
      }

      // Activating offers to restore archived responses: Only a successful
      // lookup may tell that there are none
      const lookedUpSurveyId = openSurveyId
      const archives = shouldActivate
        ? await loadSurveyArchives()
        : { surveyArchives, hasArchivedParticipants }
      // Another survey was opened during the lookup: Ask again there
      if (!isSurveyOpen(lookedUpSurveyId)) {
        return
      }
      // Activated during the lookup, e.g. by a second click: Nothing to do
      if (
        shouldActivate &&
        queryClient.getQueryData(['appState', STATES.IS_SURVEY_ACTIVE])
      ) {
        return
      }
      if (!archives) {
        errorToast(
          t('The archived responses could not be loaded. Please try again.')
        )
        return
      }
      offeredArchivesRef.current = archives.surveyArchives

      if (shouldActivate && !archives.surveyArchives.length) {
        setIsSurveyActiveAfterPublish(true)
        handleStatusSwitchAction(
          SURVEY_STATUS_SWITCH_TYPES.START_FROM_SCRATCH,
          shouldActivate
        )
        return
      }

      const popupProps = {
        surveyId: survey.sid,
        responseTableSelectionOptions: {
          options: archives.surveyArchives,
          onChange: (table) => {
            selectedArchiveTableRef.current = table
          },
        },
        surveyIsExpired,
        onConfirm: (switchType) =>
          handleStatusSwitchAction(switchType, shouldActivate),
        navigateToPublication: () => navigate(getPublicationPath(survey.sid)),
        // Pausing and keeping the responses need more than the activation right
        hiddenChoices: getHiddenStatusSwitchChoices({
          canUpdateSettings,
          canCreateResponses,
          canCreateParticipants,
          // Any archived participant table is restored, whichever archive is chosen
          hasArchivedParticipants: archives.hasArchivedParticipants,
        }),
      }

      const popupOptions = shouldActivate
        ? getSurveyReactivationPopupOptions(popupProps)
        : getSurveyDeactivationPopupOptions(popupProps)

      selectedArchiveTableRef.current = null // reset selected archive table reference
      htmlPopup(popupOptions)
    }

    const onSwitchComplete = async (
      isSurveyActiveAfterOperation,
      switchType,
      extraData
    ) => {
      setSurveyPublishRunning(false)
      setIsSurveyActive(isSurveyActiveAfterOperation)

      const surveyUpdateFields = { active: isSurveyActiveAfterOperation }
      if (extraData?.expire) {
        surveyUpdateFields.expires = extraData.expire
      }
      // activation creates the responses table on the backend
      if (isSurveyActiveAfterOperation) {
        surveyUpdateFields.hasResponsesTable = true
      }
      update(surveyUpdateFields)

      const isLastSwitchAPauseOperation =
        switchType === SURVEY_STATUS_SWITCH_TYPES.PAUSE

      if (isLastSwitchAPauseOperation) {
        const PauseToastOptions = getSurveyPauseToastOptions(
          survey.sid,
          navigate
        )
        Toast(PauseToastOptions)
        return
      }

      if (isSurveyActiveAfterOperation) {
        setShowOverViewModal(true)
      } else {
        const deactivationToastOptions = getSurveyDeactivationToastOptions()
        Toast(deactivationToastOptions)
      }
    }

    useEffect(() => {
      fetchSurveyArchives(survey.sid)
    }, [survey.sid, isSurveyActive])

    useImperativeHandle(ref, () => ({
      togglePublish,
    }))

    return (
      <>
        <ComponentModal
          show={showOverViewModal}
          onHide={() => {
            setShowOverViewModal(false)
            setIsSurveyActiveAfterPublish(false)
          }}
          modalClassname="w-100"
          headerClassname="position-absolute end-0"
          Component={
            <SurveyOverview
              survey={survey}
              update={update}
              hasOperations={!operationsBuffer.isEmpty()}
              hasSurveyActivationPermission={hasSurveyActivationPermission}
              numberOfQuestions={numberOfQuestions}
              setShowSharingPanel={() => {
                setShowOverViewModal(false)
                navigate(
                  `/survey/${surveyIdParam}/${getSharingPanels().sharing.panel}/${SURVEY_MENU_TITLES.sharingOverview}`
                )
              }}
              setShowOverViewModal={setShowOverViewModal}
              editSurvey={() => {
                setShowOverViewModal(false)
                navigate(`/survey/${surveyIdParam}`)
              }}
              togglePublish={togglePublish}
              toastMessage={
                isSurveyActiveAfterPublish &&
                isSurveyActive &&
                '🎉 ' + t('Congratulations! Your survey has been activated.')
              }
              activeLanguage={activeLanguage}
              createBufferOperation={createBufferOperation}
              addToBuffer={addToBuffer}
            />
          }
        />
      </>
    )
  }
)

SurveyActivationHandler.displayName = 'SurveyActivationHandler'

export default SurveyActivationHandler
