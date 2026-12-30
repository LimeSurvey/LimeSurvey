import { Loader } from 'components/UIComponents/Loader/Loader'

export const LoadingIndicator = ({ isLoadingSurvey }) => (
  <Loader
    fullPage
    showBranding
    labelAs="h1"
    label={
      isLoadingSurvey ? t('Loading survey...') : t('Loading translations...')
    }
  />
)
