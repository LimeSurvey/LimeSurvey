import { useId, useMemo } from 'react'
import { Form } from 'react-bootstrap'
import parse, { domToReact, Element } from 'html-react-parser'
import { format } from 'util'

import { InformationIcon } from 'components/icons'

import { TooltipContainer } from '../../TooltipContainer/TooltipContainer'

/** Formatting tags a help text may use, as the classic editor shows them. */
const HELP_FORMATTING_TAGS = [
  'b',
  'strong',
  'i',
  'em',
  'u',
  's',
  'small',
  'sub',
  'sup',
  'code',
  'br',
]

/** Tags that are removed from a help text together with their content. */
const HELP_REMOVED_TAGS = ['script', 'style']

const helpParserOptions = {
  /**
   * Keeps the formatting tags without any attributes and replaces every other
   * tag by its content, so a help text can't add links, images or handlers.
   * @param {Object} node Node of the parsed help text.
   * @returns {(JSX.Element|undefined)} The node to render, undefined for text.
   */
  replace: (node) => {
    if (!(node instanceof Element)) {
      return undefined
    }

    if (HELP_REMOVED_TAGS.includes(node.name)) {
      return <></>
    }

    if (node.name === 'br') {
      return <br />
    }

    const children = domToReact(node.children, helpParserOptions)

    if (HELP_FORMATTING_TAGS.includes(node.name)) {
      const Tag = node.name
      return <Tag>{children}</Tag>
    }

    return <>{children}</>
  },
}

/**
 * Help text of a setting without surrounding whitespace.
 * @param {string} [helpText] Help text from the attribute definition.
 * @returns {string} The trimmed help text, an empty string without help.
 */
export const getSettingHelpText = (helpText) =>
  typeof helpText === 'string' ? helpText.trim() : ''

/**
 * Renders a help text with its basic formatting (bold, italics, ...).
 *
 * Entities are decoded, as some translations write quotes as e.g. &#39;.
 * @param {string} helpText Help text from the attribute definition.
 * @returns {React.ReactNode} The formatted help text.
 */
export const renderSettingHelpText = (helpText) =>
  parse(helpText, helpParserOptions)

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
 * tooltip on hover and on keyboard focus. The icon itself only appears while
 * the label is hovered or the icon has keyboard focus.
 * @param {Object} props
 * @param {string|React.ReactNode} props.labelText The label.
 * @param {string} [props.helpText] Explains what the setting does, may contain basic formatting tags.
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
  const formattedHelp = useMemo(
    () => (help ? renderSettingHelpText(help) : null),
    [help]
  )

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
        <TooltipContainer tip={formattedHelp}>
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
            <InformationIcon />
          </button>
        </TooltipContainer>
      </div>
      {/* Read by screen readers as the description of the field and the icon */}
      <span id={helpId} hidden>
        {formattedHelp}
      </span>
    </>
  )
}
