import classNames from 'classnames'

import { PluginSlot } from 'plugins/PluginSlot'
import { PLUGIN_SLOTS } from 'plugins/slots'
import { PoweredByLimeSurvey } from './PoweredByLimeSurvey'

// The loader of the whole editor: A rotating ring, for page and panel loaders with a label and the LimeSurvey branding below it.
// The label is a heading, labelAs sets its level: h1 for pages, h2 for panels and modals.
export const Loader = ({
  size = 56,
  label,
  labelAs: Label = 'h2',
  labelClassName,
  showBranding = false,
  fullPage = false,
  className,
  ...props
}) => {
  const isWrapped = showBranding || fullPage || !!label

  const ring = (
    <svg
      className={classNames('loader-ring', !isWrapped && className)}
      width={size}
      height={size}
      viewBox="0 0 56 56"
      fill="none"
      aria-hidden="true"
      data-testid="loader-ring"
      {...(isWrapped ? {} : props)}
    >
      <circle cx="28" cy="28" r="25.5" />
    </svg>
  )

  if (!isWrapped) {
    return ring
  }

  return (
    <div
      className={classNames(
        'loader-wrapper',
        { 'loader-full-page': fullPage },
        className
      )}
      role="status"
      {...props}
    >
      {ring}
      {label && <Label className={labelClassName}>{label}</Label>}
      {showBranding && (
        <PluginSlot
          slotName={PLUGIN_SLOTS.LOADER_BRANDING}
          fallback={<PoweredByLimeSurvey />}
        />
      )}
    </div>
  )
}
