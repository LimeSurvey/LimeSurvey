import { useEffect, useMemo, useState } from 'react'
import { Card } from 'react-bootstrap'
import { useNavigate } from 'react-router-dom'
import { format, parseISO } from 'date-fns'

import { ResponseService } from 'services'
import { useAppState, useAuth, useUserDateFormat } from 'hooks'
import { getApiUrl, getDayMonthFormat, STATES, toDateFnsFormat } from 'helpers'

import { ChartRenderer } from '../ChartRenderer'
import {
  getDataWithPercentages,
  statisticsGraphs,
} from '../ResponsesStatistics'
import { ResponsesTable } from '../ResponsesTable'
import { getResponsesPanels, panelItemsKeys } from '../../Sidebars'

export const ResponsesOverview = ({ surveyId, survey, surveyQuestions }) => {
  const navigate = useNavigate()
  const [data, setData] = useState(null)
  const [dailyActivityData, setDailyActivityData] = useState(null)
  const [lurkerData, setLurkerData] = useState(null)
  const [overview = {}, setOverview] = useState(null)
  const [hasLoadingFailed, setHasLoadingFailed] = useState(false)
  const auth = useAuth()
  // The link opens the responses list, which needs the response read permission
  const [canViewResponses = false] = useAppState(
    STATES.HAS_RESPONSES_LIST_PERMISSION
  )

  useEffect(() => {
    // The overview of a survey the user already left must not replace the
    // one of the open survey
    let isStale = false
    setHasLoadingFailed(false)
    new ResponseService(auth, surveyId, getApiUrl())
      .getResponsesOverview(surveyId)
      .then((result) => {
        if (isStale) {
          return
        }
        // A refused or failed request returns an error instead of the overview
        if (!result?.overview) {
          setHasLoadingFailed(true)
          return
        }
        setData(result.overview)
        const statistics = result.overview.statistics
        const lurkerData = {
          title: t('Response rate'),
          total: statistics.totalResponses,
          legend: ['complete', 'incomplete'],
          data: [
            {
              title: t('Complete responses'),
              key: 'complete',
              value: statistics.totalResponses - statistics.incompleteResponses,
            },
            {
              title: t('Incomplete responses'),
              key: 'incomplete',
              value: statistics.incompleteResponses || 0,
            },
          ],
        }

        setOverview(result.overview.statistics)
        setLurkerData(getDataWithPercentages(lurkerData))
        setDailyActivityData(
          getDataWithPercentages(result.overview.dailyActivity)
        )
      })
      .catch(() => {
        if (!isStale) {
          setHasLoadingFailed(true)
        }
      })

    return () => {
      isStale = true
    }
  }, [surveyId])

  // The days of the last 30 days chart, labeled in the user's date format without the year
  const userDateFormat = useUserDateFormat('MM-DD')
  const dayFormat = toDateFnsFormat(getDayMonthFormat(userDateFormat))
  const dailyActivityChartData = useMemo(
    () =>
      dailyActivityData?.map((item) => ({
        ...item,
        // parseISO() reads the "YYYY-MM-DD" days as local days, a plain string would be read as UTC
        key: format(parseISO(item.key), dayFormat),
        title: format(parseISO(item.title), dayFormat),
      })),
    [dailyActivityData, dayFormat]
  )

  if (hasLoadingFailed) {
    return (
      <div
        role="alert"
        className="d-flex flex-column justify-content-center align-items-center mt-5"
      >
        <h1>{t('The results overview could not be loaded.')}</h1>
      </div>
    )
  }

  if (!data || !dailyActivityData || !lurkerData || !survey.sid) {
    return (
      <>
        <div
          style={{ height: '100vh' }}
          className="d-flex flex-column justify-content-center align-items-center"
        >
          <span
            style={{ width: 48, height: 48 }}
            className="loader mb-4"
          ></span>
          <h1>{t('Loading statistics...')}</h1>
        </div>
      </>
    )
  }

  return (
    <div className="mb-3">
      <div className="row g-4 mb-3 pb-1">
        <div className="col-md-3">
          <Card className="h-100 w-100">
            <Card.Body className="d-flex flex-row flex-wrap justify-content-center align-items-center gap-2">
              <span className="reg28 text-nowrap">
                {overview.totalResponses}
              </span>
              <span className="reg14">{t('Total responses')}</span>
            </Card.Body>
          </Card>
        </div>
        <div className="col-md-3">
          <Card className="h-100 w-100">
            <Card.Body className="d-flex flex-row flex-wrap justify-content-center align-items-center gap-2">
              <span className="reg28 text-nowrap">
                {overview.totalResponses - overview.incompleteResponses}
              </span>
              <span className="reg14">{t('Full responses')}</span>
            </Card.Body>
          </Card>
        </div>
        <div className="col-md-3">
          <Card className="h-100 w-100">
            <Card.Body className="d-flex flex-row flex-wrap justify-content-center align-items-center gap-2">
              {overview?.completionRate ? (
                <>
                  <span className="reg28 text-nowrap">
                    {`${overview.completionRate}%`}
                  </span>
                  <span className="reg14">{t('Response rate')}</span>
                </>
              ) : (
                <span className="reg14">{t('No responses')}</span>
              )}
            </Card.Body>
          </Card>
        </div>
        <div className="col-md-3">
          <Card className="h-100 w-100">
            <Card.Body className="d-flex flex-row flex-wrap justify-content-center align-items-center gap-2">
              <span className="reg28 text-nowrap">
                {overview.incompleteResponses}
              </span>
              <span className="reg14">{t('Incomplete responses')}</span>
            </Card.Body>
          </Card>
        </div>
      </div>
      <div className="row">
        <div className="col-xxl-6 col-12 mb-2">
          <ChartRenderer
            graphType={statisticsGraphs.BAR_CHART}
            title={t('Responses (last 30 days)')}
            statisticsData={survey.datestamp ? dailyActivityChartData : []}
            disableDoughnutChart={true}
            disableBarChart={true}
            disableLineChart={true}
            disableRadarChart={true}
            disablePieChart={true}
            emptyMessage={
              !survey.datestamp
                ? t(
                    "Daily activity isn't available when datestamps are turned off."
                  )
                : null
            }
          />
        </div>
        <div className="col-xxl-6 col-12 mb-2">
          <ChartRenderer
            graphType={statisticsGraphs.PIE_CHART}
            statisticsData={lurkerData}
            title={t('Completed / Incomplete')}
            filterZeroValues={false}
            disableDoughnutChart={true}
            disableBarChart={true}
            disableLineChart={true}
            disableRadarChart={true}
            disablePieChart={true}
          />
        </div>
      </div>
      {/* The latest responses need the permission to list them: The
          statistics alone don't show them */}
      {canViewResponses && (
        <div className="position-relative mt-4">
          <ResponsesTable
            responsesData={{ responses: data.responses.slice(0, 3) }}
            pagination={{}}
            survey={survey}
            surveyQuestions={data.surveyQuestions ?? surveyQuestions}
            hidePaginationButtons={true}
            hideActions={true}
            hideSelect={true}
            disableUpdatingResponses={true}
            showExtraColumns={false}
          />
          <div
            onClick={() =>
              navigate(
                `/responses/${surveyId}/${getResponsesPanels().results.panel}/${panelItemsKeys.list}`
              )
            }
            className="text-end mt-2 med14-c cursor-pointer text-primary"
          >
            {t('View all responses')} <i className="ri-arrow-right-line"></i>
          </div>
        </div>
      )}
    </div>
  )
}
