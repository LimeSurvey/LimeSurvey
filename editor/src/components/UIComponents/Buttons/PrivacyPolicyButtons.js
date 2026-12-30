import ToggleButton from 'react-bootstrap/ToggleButton'
import { Form } from 'react-bootstrap'
import { PrivacyMandatoryInlineIcon } from 'components/icons/PrivacyMandatoryInlineIcon'
import { PrivacyMandatoryPopUpIcon } from 'components/icons/PrivacyMandatoryPopUpIcon'
import { PrivacyMandatoryNoIcon } from 'components/icons/PrivacyMandatoryNoIcon'
import { TooltipContainer } from 'components/TooltipContainer/TooltipContainer'
import { useFieldLock } from 'hooks/useFieldLock'

/**
 * Renders the buttons to choose how the privacy policy is shown.
 * @param {Object} props Component properties.
 * @param {number} props.value The selected display mode.
 * @param {Function} props.update Saves the selected display mode.
 * @param {string} props.labelText The label above the buttons.
 * @param {boolean} props.activeDisabled Whether the buttons are locked because the survey is active.
 * @param {boolean} props.disabled Whether the buttons are disabled for another reason.
 * @param {boolean} props.noPermissionDisabled Whether the buttons are locked without survey update permission.
 * @param {boolean} props.noAccessDisabled Whether the buttons are locked because the user has no access to them.
 * @returns {JSX.Element} The privacy policy buttons.
 */
export const PrivacyPolicyButtons = ({
  value,
  update = () => {},
  labelText,
  activeDisabled = false,
  disabled = false,
  noPermissionDisabled = false,
  noAccessDisabled = false,
}) => {
  const { isDisabled, toolTip } = useFieldLock({
    activeDisabled,
    disabled,
    noPermissionDisabled,
    noAccessDisabled,
  })

  const PRIVACY_POLICY_OPTIONS = [
    {
      value: 1,
      label: t('Inline'),
      Icon: PrivacyMandatoryInlineIcon,
      testId: 'inline-privacy-btn',
    },
    {
      value: 2,
      label: t('Popup/Collapsible'),
      Icon: PrivacyMandatoryPopUpIcon,
      testId: 'popup-privacy-btn',
    },
    {
      value: 0,
      label: t('Off'),
      Icon: PrivacyMandatoryNoIcon,
      testId: 'no-privacy-btn',
    },
  ]

  return (
    <div>
      {labelText && (
        <Form.Label data-testid="privacy-policy-buttons-label-text">
          {labelText}
        </Form.Label>
      )}
      <TooltipContainer tip={toolTip} showTip={isDisabled && !!toolTip}>
        <div className="lime-svg-btn-group lime-privacy-policy-btn-group d-flex">
          {PRIVACY_POLICY_OPTIONS.map(
            ({ value: optionValue, label, Icon, testId }) => (
              <div key={optionValue} data-testid={`option-${optionValue}`}>
                <ToggleButton
                  id={`privacy-policy-option-${optionValue}`}
                  name="privacy-policy-display-mode"
                  type="radio"
                  variant="outline-lime-svg"
                  checked={value === optionValue}
                  disabled={isDisabled}
                  aria-disabled={isDisabled}
                  tabIndex={isDisabled ? -1 : 0}
                  // Only the hidden input gets disabled: The button itself
                  // still takes clicks
                  onClick={() => {
                    if (!isDisabled) {
                      update(optionValue)
                    }
                  }}
                  className="d-flex flex-column align-items-center"
                  data-testid={testId}
                >
                  <Icon />
                  <span className="privacy-policy-btn-label">{label}</span>
                </ToggleButton>
              </div>
            )
          )}
        </div>
      </TooltipContainer>
    </div>
  )
}
