import { useEffect, useMemo, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { ExportOptionsForm } from 'components'
import { decodeHTMLEntities, STATES } from 'helpers'
import { useAppState } from 'hooks'

/**
 * The participant fields that can be exported with the responses, like in the
 * classic export: The core name and email fields, then the custom attributes.
 * Empty when the survey has no participant data or the user may not read it.
 */
const getParticipantFieldOptions = (
  survey,
  hasParticipantsReadPermission,
  t
) => {
  if (
    !hasParticipantsReadPermission ||
    !survey?.hasTokens ||
    survey?.anonymized
  ) {
    return []
  }

  const customAttributes = Object.entries(
    survey?.attributeDescriptions || {}
  ).map(([name, attribute]) => ({
    value: name,
    label: decodeHTMLEntities(attribute?.description || name),
  }))

  return [
    { value: 'firstname', label: t('First name') },
    { value: 'lastname', label: t('Last name') },
    { value: 'email', label: t('Email address') },
    ...customAttributes,
  ]
}

/**
 * Export responses modal component.
 * Displays format/language/options selection.
 * Export action is handled by parent component via ref.
 */
export const ExportResponsesModal = ({
  survey,
  surveyLanguage,
  additionalLanguages,
  exportRef,
}) => {
  const { t } = useTranslation()
  const [hasParticipantsReadPermission] = useAppState(
    STATES.HAS_PARTICIPANTS_READ_PERMISSION,
    false
  )
  const participantFieldOptions = useMemo(
    () => getParticipantFieldOptions(survey, hasParticipantsReadPermission, t),
    [survey, hasParticipantsReadPermission, t]
  )
  const [exportOptions, setExportOptions] = useState({
    responseType: 'filtered',
    type: 'csv',
    language: surveyLanguage,
    answerFormat: 'long',
    csvSeparator: ',',
    participantFields: [],
  })

  useEffect(() => {
    if (!exportRef) {
      return undefined
    }

    exportRef.current = {
      options: exportOptions,
    }

    return () => {
      exportRef.current = null
    }
  }, [exportOptions, exportRef])

  return (
    <div className="export-responses-modal">
      <ExportOptionsForm
        surveyLanguage={surveyLanguage}
        additionalLanguages={additionalLanguages}
        participantFieldOptions={participantFieldOptions}
        onOptionsChange={setExportOptions}
      />
    </div>
  )
}
