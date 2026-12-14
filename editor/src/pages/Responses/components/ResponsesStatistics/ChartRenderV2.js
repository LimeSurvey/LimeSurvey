import { useId, useRef, useState } from 'react'
import classNames from 'classnames'
import { Card } from 'react-bootstrap'

import { Collapsible, ToggleButtons, TooltipContainer } from 'components'
import {
  isRankingQuestion,
  QT_1_ARRAY_DUAL,
  QT_COLON_ARRAY_NUMBERS,
  QT_D_DATE,
  QT_K_MULTIPLE_NUMERICAL,
  QT_N_NUMERICAL,
  QT_Q_MULTIPLE_SHORT_TEXT,
  QT_SEMICOLON_ARRAY_TEXT,
  QT_VERTICAL_FILE_UPLOAD,
} from 'helpers'
import { ReactComponent as StackedBarIcon } from 'assets/icons/stacked-bar-icon.svg'
import { ReactComponent as RadarIcon } from 'assets/icons/radar-icon.svg'

import { ChartHeader } from './ChartHeader.js'
import { StatisticsTable } from './StatisticsTable.js'
import { ArrayTextTable } from './ArrayTextTable.js'
import { ResponsesGrid } from './ResponsesGrid.js'
import { MultiFieldResponsesGrid } from './MultiFieldResponsesGrid.js'
import { FileUploadTable } from './FileUploadTable.js'
import { DateTimeCalendar } from './DateTimeCalendar.js'
import { EncryptedDateTimeCalendar } from './EncryptedDateTimeCalendar.js'
import { DateTimeTable } from './DateTimeTable.js'
import {
  BarChart,
  PieChart,
  RankingBarChart,
  StackedBarChart,
  GroupedBarChart,
  DualScaleDoughnutChart,
  RadarChart,
  LineChart,
  PolarAreaChart,
  DoughnutChart,
} from './Charts/index.js'
import {
  isImageTheme,
  isCommentQuestionType,
  TEXT_QUESTION_TYPES,
  getSegmentedCategories,
  getStatisticsGraphsForType,
  hasOtherAnswers,
  isOtherItem,
  statisticsGraphs,
  VALUE_TYPE,
  wrapTerm,
} from './ChartsUtils.js'
import { QuestionComments } from './QuestionComments.js'
import { OtherAnswersList } from './OtherAnswersList.js'
import { CommentsModal } from './CommentsModal.js'
import {
  ChartOrientationMenu,
  ORIENTATION,
  getOrientationIconClassName,
} from './ChartOrientationMenu.js'

const VIEW = {
  CALENDAR: 'calendar',
  BAR_CHART: 'bar-chart',
  STACKED_BAR: 'stacked-bar',
  GROUPED_BAR: 'grouped-bar',
  STACKED_DOUGHNUT: 'stacked-doughnut',
  PIE_CHART: 'pie-chart',
  GRID: 'grid',
  TABLE: 'table',
  COMMENTS: 'comments',
  RADAR: 'radar',
  LINE: 'line',
  POLAR_AREA: 'polar-area',
  DOUGHNUT: 'doughnut',
}

const VIEWS = [
  {
    value: VIEW.CALENDAR,
    graphType: statisticsGraphs.CALENDAR,
    label: () => t('Calendar'),
    icon: () => <i className="ri-calendar-line"></i>,
    supports: ({ hasDate }) => hasDate,
    render: ({
      data,
      surveyId,
      question,
      filters,
      filterSet,
      calendarState,
      onCalendarStateChange,
    }) =>
      question?.encrypted ? (
        <EncryptedDateTimeCalendar
          surveyId={surveyId}
          question={question}
          filters={filters}
          filterSet={filterSet}
          calendarState={calendarState}
          onCalendarStateChange={onCalendarStateChange}
        />
      ) : (
        <DateTimeCalendar
          surveyId={surveyId}
          question={question}
          filters={filters}
          filterSet={filterSet}
          stats={data?.[0]?.stats}
          calendarState={calendarState}
          onCalendarStateChange={onCalendarStateChange}
        />
      ),
  },
  {
    value: VIEW.BAR_CHART,
    graphType: statisticsGraphs.BAR_CHART,
    label: () => t('Bar chart'),
    icon: () => <i className="ri-bar-chart-line"></i>,
    render: ({
      isRanking,
      data,
      valueType,
      isImage,
      question,
      hasComments,
      onViewComments,
      onViewOther,
      isOtherOpen,
      otherListId,
      orientation,
    }) => {
      if (isRanking) {
        return <RankingBarChart data={data} title={question?.title} />
      }
      return (
        <BarChart
          data={data}
          valueType={valueType}
          isImage={isImage}
          hasComments={hasComments}
          onViewComments={onViewComments}
          onViewOther={onViewOther}
          isOtherOpen={isOtherOpen}
          otherListId={otherListId}
          orientation={orientation}
        />
      )
    },
  },
  {
    value: VIEW.STACKED_BAR,
    graphType: statisticsGraphs.STACKED_BAR,
    label: () => t('Stacked bar chart'),
    icon: (props) => <StackedBarIcon width="20" height="22" {...props} />,
    render: ({ data, valueType, isDualScale }) => (
      <StackedBarChart
        data={data}
        valueType={valueType}
        dualScale={isDualScale}
      />
    ),
  },
  {
    value: VIEW.GROUPED_BAR,
    graphType: statisticsGraphs.GROUPED_BAR,
    label: () => t('Grouped bar chart'),
    icon: () => <i className="ri-bar-chart-horizontal-line"></i>,
    render: ({ data, valueType }) => (
      <GroupedBarChart
        data={getSegmentedCategories(data)}
        valueType={valueType}
      />
    ),
  },
  {
    value: VIEW.STACKED_DOUGHNUT,
    graphType: statisticsGraphs.DOUGHNUT_CHART,
    label: () => t('Doughnut chart'),
    icon: () => <i className="ri-donut-chart-line"></i>,
    // Segmented rows (row.segments) only come from dual-scale questions.
    supports: ({ isDualScale }) => isDualScale,
    render: ({ data }) => <DualScaleDoughnutChart data={data} />,
  },
  {
    value: VIEW.PIE_CHART,
    graphType: statisticsGraphs.PIE_CHART,
    label: () => t('Pie chart'),
    icon: () => <i className="ri-pie-chart-line"></i>,
    // Comment types keep only Bar/Table/Comments in the quick toggle; pie moves
    // to the meatball menu.
    menuOnly: ({ hasComments }) => hasComments,
    render: ({
      data,
      valueType,
      isImage,
      onViewOther,
      isOtherOpen,
      otherListId,
    }) => (
      <PieChart
        data={data}
        valueType={valueType}
        isImage={isImage}
        onViewOther={onViewOther}
        isOtherOpen={isOtherOpen}
        otherListId={otherListId}
      />
    ),
  },
  {
    value: VIEW.RADAR,
    graphType: statisticsGraphs.RADAR,
    label: () => t('Radar chart'),
    icon: (props) => <RadarIcon width="16" height="17" {...props} />,
    menuOnly: true,
    render: ({ data, isImage, valueType }) => (
      <RadarChart data={data} isImage={isImage} valueType={valueType} />
    ),
  },
  {
    value: VIEW.LINE,
    graphType: statisticsGraphs.LINE,
    label: () => t('Line chart'),
    icon: () => <i className="ri-line-chart-line"></i>,
    menuOnly: true,
    render: ({ data, isImage, valueType }) => (
      <LineChart data={data} isImage={isImage} valueType={valueType} />
    ),
  },
  {
    value: VIEW.POLAR_AREA,
    graphType: statisticsGraphs.POLAR_AREA,
    label: () => t('Polar area chart'),
    icon: () => <i className="ri-pie-chart-2-line"></i>,
    menuOnly: true,
    render: ({ data, isImage, valueType }) => (
      <PolarAreaChart data={data} isImage={isImage} valueType={valueType} />
    ),
  },
  {
    value: VIEW.DOUGHNUT,
    graphType: statisticsGraphs.DOUGHNUT_CHART,
    label: () => t('Doughnut chart'),
    icon: () => <i className="ri-donut-chart-line"></i>,
    menuOnly: true,
    // Flat values only; dual-scale rows use the segmented doughnut instead.
    supports: ({ isDualScale }) => !isDualScale,
    render: ({ data, isImage }) => (
      <DoughnutChart data={data} isImage={isImage} />
    ),
  },
  {
    value: VIEW.GRID,
    graphType: statisticsGraphs.GRID,
    label: () => t('Grid'),
    icon: () => <i className="ri-list-check"></i>,
    render: ({
      surveyId,
      question,
      filters,
      filterSet,
      isNumerical,
      isMultiNumerical,
      isMultipleShortText,
    }) =>
      isMultiNumerical || isMultipleShortText ? (
        <MultiFieldResponsesGrid
          surveyId={surveyId}
          questionCode={question?.code}
          title={question?.title}
          fields={question?.fields}
          filters={filters}
          twoColumns={isMultiNumerical}
          filterSet={filterSet}
        />
      ) : (
        <ResponsesGrid
          surveyId={surveyId}
          questionCode={question?.code}
          title={question?.title}
          fields={question?.fields}
          filters={filters}
          filterSet={filterSet}
          twoColumns={isNumerical}
        />
      ),
  },
  {
    value: VIEW.TABLE,
    graphType: statisticsGraphs.TABLE,
    label: () => t('Table'),
    icon: () => <i className="ri-table-line"></i>,
    render: ({
      data,
      isImage,
      isArrayText,
      isArrayNumbers,
      isText,
      isDualScale,
      isMultiNumerical,
      isFileUpload,
      valueType,
      surveyId,
      question,
      filters,
      filterSet,
      onViewOther,
      isOtherOpen,
      otherListId,
      isDate,
      calendarState,
      onCalendarStateChange,
    }) =>
      isDate ? (
        <DateTimeTable
          surveyId={surveyId}
          question={question}
          filters={filters}
          filterSet={filterSet}
          calendarState={calendarState}
          onCalendarStateChange={onCalendarStateChange}
        />
      ) : isFileUpload ? (
        <FileUploadTable
          surveyId={surveyId}
          questionId={question?.qid}
          questionCode={question?.code}
          fields={question?.fields}
          filters={filters}
          filterSet={filterSet}
        />
      ) : isArrayText ||
        isArrayNumbers ||
        isText ||
        isDualScale ||
        isMultiNumerical ? (
        <ArrayTextTable
          surveyId={surveyId}
          questionCode={question?.code}
          fields={question?.fields}
          filters={filters}
          filterSet={filterSet}
          searchable={isText || isMultiNumerical}
          scaleHeaders={question?.scaleHeaders}
          numeric={isArrayNumbers}
        />
      ) : (
        <StatisticsTable
          data={data}
          isImage={isImage}
          valueType={valueType}
          onViewOther={onViewOther}
          isOtherOpen={isOtherOpen}
          otherListId={otherListId}
        />
      ),
  },
  {
    value: VIEW.COMMENTS,
    graphType: statisticsGraphs.COMMENTS,
    label: () => t('Comments'),
    icon: () => <i className="ri-message-2-line"></i>,
    render: ({ surveyId, question, data, filterSet, onViewComments }) => (
      <QuestionComments
        surveyId={surveyId}
        questionCode={question?.code}
        fields={question?.fields}
        answerOptions={data}
        filterSet={filterSet}
        onViewComments={onViewComments}
      />
    ),
  },
]

const OTHER_ANSWERS_VIEWS = [VIEW.BAR_CHART, VIEW.PIE_CHART, VIEW.TABLE]

const HIDDEN_CHARTS_STORAGE_KEY = 'responses-statistics-hidden-charts'

const readHiddenCharts = () => {
  try {
    return JSON.parse(localStorage.getItem(HIDDEN_CHARTS_STORAGE_KEY)) || {}
  } catch {
    return {}
  }
}

const writeHiddenCharts = (hidden) => {
  try {
    localStorage.setItem(HIDDEN_CHARTS_STORAGE_KEY, JSON.stringify(hidden))
  } catch {
    // ignore quota / disabled storage
  }
}

const getStorageKey = (surveyId, chartId, index) =>
  `${surveyId ?? 'unknown'}:${chartId ?? `index-${index}`}`

// statistics_graphtype question setting → views it selects, first available wins.
const GRAPH_VIEWS = {
  [statisticsGraphs.BAR_CHART]: [VIEW.BAR_CHART],
  [statisticsGraphs.PIE_CHART]: [VIEW.PIE_CHART],
  [statisticsGraphs.RADAR]: [VIEW.RADAR],
  [statisticsGraphs.LINE]: [VIEW.LINE],
  [statisticsGraphs.POLAR_AREA]: [VIEW.POLAR_AREA],
  // Only one of the two is available per question (see `supports`).
  [statisticsGraphs.DOUGHNUT_CHART]: [VIEW.STACKED_DOUGHNUT, VIEW.DOUGHNUT],
  [statisticsGraphs.STACKED_BAR]: [VIEW.STACKED_BAR],
  [statisticsGraphs.GROUPED_BAR]: [VIEW.GROUPED_BAR],
  [statisticsGraphs.GRID]: [VIEW.GRID],
  [statisticsGraphs.TABLE]: [VIEW.TABLE],
  [statisticsGraphs.COMMENTS]: [VIEW.COMMENTS],
}

const getDefaultView = (availableViews, viewContext, chartType) => {
  const preferredViews = [
    // Ranking opens on the table; only the table breaks down the ranked places.
    viewContext.isRanking && VIEW.TABLE,
    ...(GRAPH_VIEWS[chartType] ?? []),
    viewContext.isDate && VIEW.CALENDAR,
    viewContext.isArrayText && VIEW.TABLE,
    viewContext.isArray && !viewContext.isArrayNumbers && VIEW.STACKED_BAR,
    viewContext.isNumerical && VIEW.TABLE,
    viewContext.isMultiNumerical && VIEW.GRID,
    VIEW.BAR_CHART,
    VIEW.TABLE,
  ].filter(Boolean)

  return (
    preferredViews.find((view) =>
      availableViews.some(({ value }) => value === view)
    ) ??
    availableViews[0]?.value ??
    VIEW.TABLE
  )
}

/**
 * Render a question's statistics card with its available views and visibility
 * controls. Visibility choices are remembered in local storage when possible.
 *
 * Multiple short text questions show a response list that fetches its own data,
 * so an empty `data` array does not suppress that list.
 *
 * @param {Object} props
 * @param {Object} props.data Chart data.
 * @param {number} props.index Card index.
 * @param {number|string} props.surveyId Survey id.
 * @param {string} props.chartId Chart id.
 * @param {Object} props.question Question metadata.
 * @param {string} props.valueType Count or percentage.
 * @param {Object} props.filters Active statistics filters.
 */
export const ChartRendererV2 = ({
  data,
  index = 0,
  surveyId,
  chartId,
  question = {},
  valueType,
  filters = {},
  filterSet = [],
}) => {
  const isNumerical = question?.type === QT_N_NUMERICAL
  const isMultiNumerical = question?.type === QT_K_MULTIPLE_NUMERICAL
  const isMultipleShortText = question?.type === QT_Q_MULTIPLE_SHORT_TEXT
  const isRanking = isRankingQuestion(question?.themeName)
  const isFileUpload = question?.type === QT_VERTICAL_FILE_UPLOAD
  const isDate = question?.type === QT_D_DATE
  const availableGraphTypes = getStatisticsGraphsForType(question?.type)
  const [commentsAnswer, setCommentsAnswer] = useState(null)
  const [isOtherAnswersOpen, setIsOtherAnswersOpen] = useState(false)
  const otherListId = useId()
  const otherItem = (data ?? []).find(isOtherItem)
  const [calendarState, setCalendarState] = useState({})
  const cardRef = useRef(null)
  const isImage = isImageTheme(question?.themeName)
  const hasComments = isCommentQuestionType(question?.type)
  const isArray = (data ?? []).some((item) => Array.isArray(item?.segments))
  // Array (Texts) has no chart: it fetches and renders its own responses table.
  const isArrayText = question?.type === QT_SEMICOLON_ARRAY_TEXT
  const isText = TEXT_QUESTION_TYPES.includes(question?.type)
  const isArrayNumbers = question?.type === QT_COLON_ARRAY_NUMBERS
  const isDualScale = question?.type === QT_1_ARRAY_DUAL
  const hasDate = question?.hasDate !== false
  const effectiveValueType =
    isArrayNumbers || isRanking || isDate ? VALUE_TYPE.COUNT : valueType
  // No responses for this question when every answer option has a zero count.
  // Array text bypasses this — its table loads its own per-response data.
  const hasResponses =
    isArrayText ||
    isMultiNumerical ||
    isMultipleShortText ||
    isFileUpload ||
    (data ?? []).reduce((sum, item) => sum + (item?.value || 0), 0) > 0

  const viewContext = {
    isRanking,
    isArrayText,
    isArray,
    isArrayNumbers,
    isNumerical,
    isMultiNumerical,
    isDate,
  }

  // `supports` narrows views that share a graph type to the data shape they render.
  const availableViews = VIEWS.filter(
    ({ graphType, supports }) =>
      availableGraphTypes.includes(graphType) &&
      (!supports || supports({ isDualScale, hasDate }))
  )
  const [view, setView] = useState(() =>
    getDefaultView(availableViews, viewContext, question?.chartType)
  )
  const [orientation, setOrientation] = useState(ORIENTATION.VERTICAL)
  const hasOrientationSwitch = !isRanking
  // `menuOnly` hides a view from the quick toggle (it stays in the meatball
  // menu); it can be a flag or a predicate of the view context.
  const isMenuOnly = ({ menuOnly }) =>
    typeof menuOnly === 'function' ? menuOnly({ hasComments }) : !!menuOnly
  const activeView =
    availableViews.find(({ value }) => value === view) ?? availableViews[0]
  const isBarChartActive =
    hasOrientationSwitch && activeView?.value === VIEW.BAR_CHART
  const toggleOptions = availableViews
    .filter((option) => !isMenuOnly(option))
    .map(({ value, icon }) => ({
      value,
      control:
        value === VIEW.BAR_CHART && isBarChartActive ? (
          <ChartOrientationMenu
            orientation={orientation}
            onSelect={setOrientation}
          />
        ) : undefined,
      icon:
        value === VIEW.BAR_CHART && hasOrientationSwitch
          ? () => <i className={getOrientationIconClassName(orientation)}></i>
          : icon,
    }))

  const renderContext = {
    data,
    valueType: effectiveValueType,
    isImage,
    isRanking,
    isArray,
    isArrayText,
    isArrayNumbers,
    isText,
    isDualScale,
    isNumerical,
    isMultiNumerical,
    isMultipleShortText,
    isFileUpload,
    surveyId,
    chartId,
    question,
    hasComments,
    filters,
    orientation,
    filterSet,
    isDate,
    calendarState,
    onCalendarStateChange: setCalendarState,
    onViewComments: setCommentsAnswer,
    onViewOther: otherItem
      ? () => setIsOtherAnswersOpen((isOpen) => !isOpen)
      : undefined,
    isOtherOpen: isOtherAnswersOpen,
    otherListId,
  }

  const storageKey = getStorageKey(surveyId, chartId, index)
  const [isHidden, setIsHidden] = useState(
    () =>
      readHiddenCharts()[storageKey] ??
      String(question?.chartType) === String(statisticsGraphs.DONT_SHOW)
  )

  // Stored both ways so showing a "Don't show" chart sticks.
  const setHidden = (hidden) => {
    writeHiddenCharts({ ...readHiddenCharts(), [storageKey]: hidden })
    setIsHidden(hidden)
  }

  // Switching view can change the chart height; scroll the card back to the top
  // so the user stays anchored to the chart they're viewing.
  const handleViewChange = (value) => {
    setView(value)
    cardRef.current?.scrollIntoView({ behavior: 'smooth', block: 'start' })
  }

  const actions = [
    {
      label: t('All chart options'),
      icon: <i className="ri-add-line"></i>,
      subItems: availableViews.map((option) => ({
        label: option.label(),
        icon: option.icon(),
        active: option.value === activeView?.value,
        onClick: () => handleViewChange(option.value),
      })),
    },
    isHidden
      ? {
          label: t('Show chart'),
          icon: <i className="ri-eye-line"></i>,
          onClick: () => setHidden(false),
        }
      : {
          label: t('Hide chart'),
          icon: <i className="ri-eye-off-line"></i>,
          onClick: () => setHidden(true),
        },
  ]

  return (
    <Card
      ref={cardRef}
      className={classNames('responses-statistics-card', {
        'responses-statistics-card--hidden': isHidden,
      })}
    >
      <ChartHeader {...question} actions={actions} />
      <Collapsible open={!isHidden} unmountOnExit>
        {hasResponses ? (
          <>
            {isArrayNumbers && activeView?.value !== VIEW.TABLE && (
              <div className="responses-statistics-chart-subtitle">
                {wrapTerm(
                  t(
                    '%sMean%s of the subquestions (rows) in the concerning answer option (columns)'
                  ),
                  (term) => (
                    <TooltipContainer
                      tip={t(
                        'Each value is the mean of the numbers entered for a subquestion (row) and answer option (column): their sum divided by the number of responses that answered that cell. Unanswered cells are left out.'
                      )}
                    >
                      <span className="responses-statistics-chart-subtitle-term">
                        {term} <i className="ri-information-line"></i>
                      </span>
                    </TooltipContainer>
                  )
                )}
              </div>
            )}
            {isRanking && activeView?.value === VIEW.BAR_CHART && (
              <div className="responses-statistics-chart-subtitle responses-statistics-chart-info">
                <i className="ri-information-line" aria-hidden="true"></i>
                <span>
                  {t(
                    'The bar chart shows each option’s average rank, calculated by adding all the ranks it received and dividing the total by the number of times this option was ranked. A lower average means a better ranking.'
                  )}
                </span>
              </div>
            )}
            <div>{activeView?.render(renderContext)}</div>
            {isOtherAnswersOpen &&
              hasOtherAnswers(otherItem) &&
              OTHER_ANSWERS_VIEWS.includes(activeView?.value) && (
                <OtherAnswersList
                  id={otherListId}
                  item={otherItem}
                  onViewComments={
                    hasComments ? () => setCommentsAnswer('other') : undefined
                  }
                />
              )}
            {toggleOptions.length > 1 && (
              <div className="responses-statistics-chart-toggle">
                <ToggleButtons
                  id={`chart-view-${index}`}
                  value={activeView?.value}
                  onChange={handleViewChange}
                  toggleOptions={toggleOptions}
                  theme="quick-access"
                />
              </div>
            )}
          </>
        ) : (
          <div className="responses-statistics-empty">
            {t('There are no responses for this question yet.')}
          </div>
        )}
      </Collapsible>

      {hasComments && (
        <CommentsModal
          show={commentsAnswer !== null}
          onHide={() => setCommentsAnswer(null)}
          surveyId={surveyId}
          questionCode={question?.code}
          questionType={question?.type}
          questionTitle={question?.title}
          fields={question?.fields}
          answerOptions={data}
          filterSet={filterSet}
          initialAnswer={commentsAnswer ?? ''}
        />
      )}
    </Card>
  )
}
