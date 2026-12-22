import { ReactComponent as LimeSurveyLogo } from 'assets/icons/logo-icon.svg'

export const PoweredByLimeSurvey = () => (
  <div className="loader-branding" data-testid="loader-branding">
    <span>{t('Powered by')}</span>
    <LimeSurveyLogo
      className="loader-branding-logo"
      role="img"
      aria-label="LimeSurvey"
    />
  </div>
)
