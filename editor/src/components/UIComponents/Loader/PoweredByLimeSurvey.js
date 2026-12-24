import { ReactComponent as LimeSurveyLogo } from 'assets/icons/logo-icon.svg'

export const PoweredByLimeSurvey = () => (
  <div className="loader-branding" data-testid="loader-branding">
    {/* The first loader renders before the translations are set up */}
    <span>{t('Powered by') || 'Powered by'}</span>
    <LimeSurveyLogo
      className="loader-branding-logo"
      role="img"
      aria-label="LimeSurvey"
    />
  </div>
)
