import React from 'react'

import { ExclamationMark } from 'components/icons'
import SmallCheckMarkIcon from 'components/icons/SmallCheckMarkIcon'
import { Toast } from 'helpers'

const BASE_OPTIONS = {
  position: 'top-center',
}

export const showQuestionImportSuccess = () =>
  Toast({
    ...BASE_OPTIONS,
    message: t('Question imported successfully'),
    className: 'import-survey-toast import-survey-toast--success',
    leftIcon: <SmallCheckMarkIcon />,
    rightIcon: '',
    duration: 5000,
  })

export const showQuestionImportWarnings = (warnings) =>
  Toast({
    ...BASE_OPTIONS,
    id: `question-import-warnings-${Date.now()}`,
    message: (
      <div data-testid="question-import-warnings">
        <div>{t('The question was imported with warnings:')}</div>
        <ul className="import-survey-toast__list">
          {warnings.map((warning, index) => (
            <li key={index}>{warning}</li>
          ))}
        </ul>
      </div>
    ),
    className: 'import-survey-toast import-survey-toast--warning',
    leftIcon: <ExclamationMark />,
    duration: 10000,
  })
