import React from 'react'

import { PageLoader } from 'components/UIComponents/PageLoader/PageLoader'

export const LoadingIndicator = ({ isLoadingSurvey }) => (
  <PageLoader
    label={
      isLoadingSurvey ? t('Loading survey...') : t('Loading translations...')
    }
  />
)
