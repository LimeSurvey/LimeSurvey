import React, { useMemo } from 'react'

import { Button } from 'components'
import { QuestionPreview } from 'components/Survey'
import { getCellInfo } from '../utils'
import { getSiteUrl, getSurveyDateFormatsByLanguage } from 'helpers'
import { PluginSlot } from 'plugins/PluginSlot'
import { PLUGIN_SLOTS } from 'plugins/slots'

export const ResponseDetailView = ({
  language,
  survey = {},
  onSave,
  showResponseDetails,
  canGoNextResponse,
  canGoPreviousResponse,
  rowInfo = {},
  disableUpdatingResponses = false,
}) => {
  // Built once per survey, so the date questions' settings aren't computed again on every render
  const surveySettings = useMemo(
    () => ({
      showNoAnswer: survey.showNoAnswer,
      languages: survey.languages,
      dateFormats: getSurveyDateFormatsByLanguage(survey),
    }),
    [survey.showNoAnswer, survey.languages, survey.languageSettings]
  )
  // All cells, so questions hidden in the table's column management are shown too
  const rowCells = rowInfo.getAllCells()
  const rowData = rowInfo?.original || {}
  const addedQids = new Set()
  const questionsInfo = []

  rowCells.forEach((cell) => {
    const question = cell.column.columnDef?.meta?.question

    if (!question || addedQids.has(question.qid)) {
      return
    }

    addedQids.add(question.qid)
    questionsInfo.push(getCellInfo(cell, rowInfo))
  })

  // Show the questions in survey order, independent of the table's column order and pinning
  questionsInfo.sort((a, b) => a.questionNumber - b.questionNumber)

  return (
    <div key={rowData?.id} className="response-detail-view">
      <div className="response-questions">
        {questionsInfo.map((questionInfo) => {
          return (
            <React.Fragment key={'response-detail-view-' + questionInfo.qid}>
              <QuestionPreview
                language={language}
                valueInfo={questionInfo}
                surveySettings={surveySettings}
                onSave={onSave}
                onCancel={() => {}}
                disableUpdatingResponses={disableUpdatingResponses}
              />
            </React.Fragment>
          )
        })}
      </div>
      <div className="user-response-details">
        <div>
          <p className="user-response-paragraph">
            {t('Completed')}: <i className={rowData.completed} />
          </p>
          <p className="user-response-paragraph">
            {t('Response ID')}: {rowData.id}
          </p>
          <p className="user-response-paragraph">
            {t('Start language')}: {rowData.language}
          </p>
          <p className="user-response-paragraph">
            {t('Seed')}: {rowData.seed}
          </p>
          <p className="user-response-paragraph">
            {t('Date started')}: {rowData.startDate}
          </p>
          <p className="user-response-paragraph">
            {t('Last action')}: {rowData.dateLastAction}
          </p>
          {survey?.ipAddr ? (
            <p className="user-response-paragraph">
              {t('IP address')}: {rowData.ipAddr}
            </p>
          ) : (
            <p className="user-response-paragraph">
              {t('IP address')}: {t('Not enabled')}
            </p>
          )}
          {survey?.refUrl ? (
            <p className="user-response-paragraph">
              {t('Referrer URL')}: {rowData.refUrl}
            </p>
          ) : (
            <p className="user-response-paragraph">
              {t('Referrer URL')}: {t('Not enabled')}
            </p>
          )}
          <PluginSlot
            slotName={PLUGIN_SLOTS.RESPONSE_DETAIL_EXTRA}
            survey={survey}
            response={rowData}
          />
        </div>
        <div className="w-100 p-3 response-detail-view-action-buttons">
          <div className="d-flex justify-content-between gap-2 mb-3 pb-0 pt-0">
            <Button
              disabled={!canGoPreviousResponse}
              onClick={() => showResponseDetails(+rowInfo?.index - 1)}
              variant="outline-secondary"
              className="w-100 label-s d-flex justify-content-center align-content-center"
            >
              <i className="ri-arrow-left-long-line me-2"></i>
              {t('Previous')}
            </Button>
            <Button
              disabled={!canGoNextResponse}
              onClick={() => showResponseDetails(+rowInfo?.index + 1)}
              variant="outline-secondary"
              className="w-100 label-s d-flex justify-content-center align-content-center"
            >
              {t('Next')}
              <i className="ms-2 ri-arrow-right-long-fill"></i>
            </Button>
          </div>
          <Button
            href={getSiteUrl(
              `/admin/export/sa/exportresults/surveyid/${survey.sid}/id/${rowData.id}`
            )}
            className="export-response-button w-100 text-white"
          >
            {t('Export response')}
          </Button>
        </div>
      </div>
    </div>
  )
}
