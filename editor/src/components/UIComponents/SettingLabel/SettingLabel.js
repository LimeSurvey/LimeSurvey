import { useId } from 'react'
import { Form } from 'react-bootstrap'
import { format } from 'util'

import { decodeHtml } from 'helpers/decodeHtml'

import { TooltipContainer } from '../../TooltipContainer/TooltipContainer'

/**
 * Text of a setting's help as it is shown: entities are decoded, because some
 * translations write quotes as e.g. &#39;, while tags stay literal text.
 * @param {string} [helpText] Help text from the attribute definition.
 * @returns {string}
 */
export const getSettingHelpText = (helpText) =>
  typeof helpText === 'string' ? decodeHtml(helpText).trim() : ''

/**
 * Ids that link a setting's field to its label and help text.
 * @param {string} [helpText] Help text of the setting.
 * @returns {{fieldId: string, labelId: string, helpId: string, describedBy: (string|undefined)}}
 *   describedBy is the value for the field's aria-describedby, undefined without help.
 */
export const useSettingLabelIds = (helpText) => {
  const id = useId()
  const helpId = `setting-help-${id}`

  return {
    fieldId: `setting-field-${id}`,
    labelId: `setting-label-${id}`,
    helpId,
    describedBy: getSettingHelpText(helpText) ? helpId : undefined,
  }
}

/**
 * Label of a setting, with an info icon that shows the setting's help text in a
 * tooltip on hover and on keyboard focus.
 * @param {Object} props
 * @param {string|React.ReactNode} props.labelText The label.
 * @param {string} [props.helpText] Explains what the setting does, shown as written.
 * @param {React.ElementType} [props.as] Element used for the label.
 * @param {string} [props.className] Class of the label.
 * @param {string} [props.id] Id of the label.
 * @param {string} [props.htmlFor] Id of the field the label belongs to.
 * @param {string} [props.helpId] Id of the help text, for the field's aria-describedby.
 * @returns {JSX.Element}
 */
export const SettingLabel = ({
  labelText,
  helpText = '',
  as: LabelElement = Form.Label,
  className = 'ui-label',
  id,
  htmlFor,
  helpId: helpIdProp,
}) => {
  const fallbackHelpId = `setting-help-${useId()}`
  const helpId = helpIdProp || fallbackHelpId
  const help = getSettingHelpText(helpText)

  const label = (
    <LabelElement className={className} id={id} htmlFor={htmlFor}>
      {labelText}
    </LabelElement>
  )

  if (!help) {
    return label
  }

  return (
    <>
      <div className="setting-label">
        {label}
        <TooltipContainer tip={help}>
          <button
            type="button"
            className="setting-label-help-icon"
            aria-label={
              typeof labelText === 'string'
                ? format(t('Help for %s'), labelText)
                : t('Help')
            }
            aria-describedby={helpId}
          >
            <i className="ri-information-line" aria-hidden="true" />
          </button>
        </TooltipContainer>
      </div>
      {/* Read by screen readers as the description of the field and the icon */}
      <span id={helpId} hidden>
        {help}
      </span>
    </>
  )
}
