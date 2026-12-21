import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { Toaster } from 'react-hot-toast'
import { useTranslation } from 'react-i18next'

import { Container } from 'react-bootstrap'
import { useAppState, useResponses, useSetAllLanguages, useSurvey } from 'hooks'
import {
  createBufferOperation,
  downloadBlob,
  getApiUrl,
  getFilenameFromContentDisposition,
  PAGES,
  STATES,
  Toast,
  toastComponent,
} from 'helpers'
import { ComponentModal } from 'components'
import { SiteSettingsService } from 'services'

import { LeftSideBar } from './Sidebars/LeftSideBar'
import {
  ResponsesTable,
  ExportResponsesModal,
  ResponsesStatistics,
} from './components'
import { ResponsesHeader } from './ResponsesHeader'
import { ActiveFilters } from './components/ActiveFilters'
import { withTimeFrame } from './components/TimeFrame'
import { TAB_KEYS } from './utils'
import { ResponsesOverview } from './components/Overview/ResponsesOverview'
import {
  getDefaultResultsMenu,
  getResponsesPanels,
  isResultsMenuAllowed,
  panelItemsKeys,
} from './Sidebars'
import { RightSideBar } from './Sidebars/RightSideBar'
import {
  buildQuestionOptions,
  toFilterSet,
} from './components/ResponsesStatistics/StatisticsFiltersModal/utils'

export const Responses = () => {
  const { t } = useTranslation()
  const { surveyId, panel, menu } = useParams()
  const navigate = useNavigate()
  const [searchParams, setSearchParams] = useSearchParams()
  const deepLinkResponseId = searchParams.get('id')
  const [pagination, setPagination] = useState(() => ({
    pageIndex: Math.max(Number(searchParams.get('page')) - 1, 0),
    pageSize: Number(searchParams.get('size')) || 10,
  }))
  const [globalFilter, setGlobalFilter] = useState('')
  const [sorting, setSorting] = useState([])
  const [showStatisticsFilters, setShowStatisticsFilters] = useState(false)
  const [tabKey, setTabKey] = useState(TAB_KEYS.RESPONSES)
  const [statisticsFilters, setStatisticsFilters] = useState({})
  const [showExportModal, setShowExportModal] = useState(false)
  const exportOptionsRef = useRef(null)

  const [appliedFilters, setAppliedFilters] = useState([])
  const [filtersExpanded, setFiltersExpanded] = useState(false)
  const [timeFrame, setTimeFrame] = useState(null)
  const clearTimeFrame = useCallback(() => setTimeFrame(null), [])

  const removeAppliedFilter = useCallback((id) => {
    setAppliedFilters((filters) => filters.filter((filter) => filter.id !== id))
  }, [])
  const [activeLanguage] = useAppState(STATES.ACTIVE_LANGUAGE)
  const [hasResponsesUpdatePermission] = useAppState(
    STATES.HAS_RESPONSES_UPDATE_PERMISSION
  )
  const [canViewStatistics = false] = useAppState(
    STATES.HAS_STATISTICS_READ_PERMISSION
  )
  const [canExportResponses = false] = useAppState(
    STATES.HAS_RESPONSES_EXPORT_PERMISSION
  )
  const [canViewResponses = false] = useAppState(
    STATES.HAS_RESPONSES_LIST_PERMISSION
  )
  // The overview and the statistics need the statistics permission, the
  // responses list the response read permission: Without it, the menu entry
  // the user may open is shown instead
  const isMenuAllowed = isResultsMenuAllowed(
    menu,
    canViewStatistics,
    canViewResponses
  )
  const [, setTopbarConfig] = useAppState(STATES.TOPBAR_CONFIG, {})
  const [, setSiteSettings] = useAppState(STATES.SITE_SETTINGS, {})
  const {
    survey = {},
    fetchSurvey,
    refetchQuestionsFieldNamesMap,
  } = useSurvey(surveyId)
  const { fetchAllLanguages } = useSetAllLanguages()

  // The applied filter in the shape the backend accepts. Memoised so the
  // query key only changes when the filter itself does.
  const filterSet = useMemo(
    () => toFilterSet(withTimeFrame(appliedFilters, timeFrame)),
    [appliedFilters, timeFrame]
  )

  const {
    responses,
    isFetching,
    mutateOperations,
    error: responsesError,
    exportResponses,
    isExporting,
    findResponsePageIndex,
  } = useResponses(surveyId, pagination, sorting, filterSet, {
    // Users who may only see the statistics get a refused request
    enabled: canViewResponses,
  })
  const locatedDeepLinkRef = useRef(null)

  // Responses page isn't wrapped by EditorContextController, so fetch languages here
  // to show full language names (not just codes) in the export modal.
  useEffect(() => {
    if (survey.sid) {
      fetchAllLanguages(survey.languages)
    }
  }, [survey.sid])

  // For the same reason load the site settings here: Date questions need their date formats
  useEffect(() => {
    if (process.env.REACT_APP_DEMO_MODE === 'true') {
      return
    }

    new SiteSettingsService(getApiUrl()).getSiteData().then((result) => {
      if (result) {
        setSiteSettings(result)
      }
    })
  }, [])

  // A filter the server cannot honour — an attribute this survey does not
  // have, a question from another survey — comes back as a bad request with
  // the reason. Show it, and leave the tab on what it already had.
  const showFilterError = useCallback((error) => {
    Toast({
      message: error.message,
      className: 'generic-toast error-left-mark',
      id: 'responses-filter-error',
    })
  }, [])

  useEffect(() => {
    if (responsesError) {
      showFilterError(responsesError)
    }
  }, [responsesError, showFilterError])

  // A narrower filter can leave the current page past the end of the results,
  // which would show an empty table on a page that no longer exists. Only a
  // filter the user changed counts: the page a shared link asks for is read
  // once on mount, and resetting it here would always land on page 1.
  const filterSetOnMount = useRef(filterSet)
  useEffect(() => {
    if (filterSetOnMount.current === filterSet) {
      return
    }

    setPagination((current) =>
      current.pageIndex === 0 ? current : { ...current, pageIndex: 0 }
    )
  }, [filterSet])

  const questionOptions = useMemo(
    () => buildQuestionOptions(survey, activeLanguage),
    [survey?.questionGroups, activeLanguage]
  )

  useEffect(() => {
    // Without a panel, the sidebar opens the first menu entry
    if (!panel || isMenuAllowed) {
      return
    }
    navigate(
      {
        pathname: `/responses/${surveyId}/${getResponsesPanels().results.panel}/${getDefaultResultsMenu(canViewStatistics)}`,
        search: searchParams.toString(),
      },
      { replace: true }
    )
  }, [panel, isMenuAllowed, surveyId])

  useEffect(() => {
    if (menu === panelItemsKeys.statistics) {
      setTabKey(TAB_KEYS.STATISTICS)
      return
    }

    if (menu === panelItemsKeys.list) {
      setTabKey(TAB_KEYS.RESPONSES)
      return
    }

    if (menu === panelItemsKeys.overview) {
      setTabKey(TAB_KEYS.OVERVIEW)
    }
  }, [menu])

  const sortedColumnId = sorting[0]?.id ?? null

  const handleExport = async () => {
    const exportData = exportOptionsRef.current
    if (!exportData || !exportData.options) {
      toastComponent({
        Component: <span>Export options not initialized</span>,
      })
      return
    }

    const exportPayload = {
      ...exportData.options,
      filterSet:
        exportData.options.responseType === 'filtered' ? filterSet : [],
    }

    try {
      const response = await exportResponses(exportPayload)
      const filename = getFilenameFromContentDisposition(
        response.headers['content-disposition'],
        `responses.${exportData.options.type}`
      )
      downloadBlob(response.data, filename)
      setShowExportModal(false)
    } catch (error) {
      toastComponent({
        Component: (
          <span>
            {t('Export failed')}: {error.message}
          </span>
        ),
      })
    }
  }

  const onExportResponsesClick = () => {
    setShowExportModal(true)
  }

  const onSortChange = (sorting) => {
    setSorting(sorting)
  }

  const handleResponsesUpdate = async (updateInfo) => {
    const operations = []

    for (const responseId in updateInfo) {
      const operationProps = {}
      const changes = updateInfo[responseId]
      for (const key in changes) {
        const change = changes[key]
        operationProps[key] = change === true ? 'Y' : change
      }

      const operation = createBufferOperation(responseId)
        .response()
        .update({
          ...operationProps,
        })

      operations.push(operation)
    }

    mutateOperations(operations)
  }

  const onPaginationChange = (pagination) => {
    setPagination(pagination)
  }

  // Keep page/size in the URL at all times so links are always shareable.
  // Not while a refused menu redirects: Setting the search params would
  // navigate back to it.
  useEffect(() => {
    if (panel && !isMenuAllowed) {
      return
    }
    const next = new URLSearchParams(searchParams)
    next.set('page', String(pagination.pageIndex + 1))
    next.set('size', String(pagination.pageSize))
    setSearchParams(next, { replace: true })
  }, [pagination.pageIndex, pagination.pageSize, panel, isMenuAllowed])

  const handleResponseModalOpen = (responseId) => {
    const next = new URLSearchParams(searchParams)
    next.set('id', String(responseId))
    setSearchParams(next)
  }

  const handleResponseModalClose = () => {
    const next = new URLSearchParams(searchParams)
    next.delete('id')
    setSearchParams(next)
  }

  const showDeepLinkNotFound = () => {
    Toast({ message: t('Sorry, this response was not found.') })
    handleResponseModalClose()
  }

  // A shared link only carries the response id, so the response may be on
  // another page than the one loaded: jump to the page listing it.
  useEffect(() => {
    if (
      !deepLinkResponseId ||
      isFetching ||
      !responses?.responses ||
      tabKey !== TAB_KEYS.RESPONSES
    ) {
      return
    }

    const isOnPage = responses.responses.some(
      (response) => String(response?.id) === String(deepLinkResponseId)
    )
    if (isOnPage) {
      return
    }

    // Already on the page that should list it: the response does not exist.
    if (locatedDeepLinkRef.current === deepLinkResponseId) {
      showDeepLinkNotFound()
      return
    }

    // The page can only be computed for the default "id DESC" sort.
    if (sorting.length) {
      return
    }

    locatedDeepLinkRef.current = deepLinkResponseId
    findResponsePageIndex(deepLinkResponseId)
      .then((pageIndex) => {
        if (pageIndex === pagination.pageIndex) {
          showDeepLinkNotFound()
          return
        }
        setPagination((previous) => ({ ...previous, pageIndex }))
      })
      .catch(() => showDeepLinkNotFound())
  }, [responses, isFetching, deepLinkResponseId, tabKey])

  const handleResponsesDelete = (ids) => {
    const operations = []

    ids.forEach((id) => {
      const operation = createBufferOperation(id).response().delete()
      operations.push(operation)
    })

    mutateOperations(operations)
  }

  const handleAttachmentsDelete = (ids) => {
    const operations = []

    ids.forEach((id) => {
      const operation = createBufferOperation(id).responseFile().delete()
      operations.push(operation)
    })

    mutateOperations(operations)
  }

  useEffect(() => {
    fetchSurvey(surveyId)
    refetchQuestionsFieldNamesMap()
    setTopbarConfig({
      surveyId,
      showAddQuestionButton: false,
      showPublishSettings: false,
      showShareButton: false,
      showPreviewButton: false,
      // Each export needs its own permission
      showExportResponsesButton:
        tabKey !== TAB_KEYS.STATISTICS && canExportResponses,
      showExportStatisticsButton:
        tabKey === TAB_KEYS.STATISTICS && canViewStatistics,
      onExportResponsesClick,
      pageName: PAGES.RESPONSES,
    })
  }, [tabKey, surveyId, canExportResponses, canViewStatistics])

  const renderCurrentMenu = () => {
    // Waits for the switch to the responses list
    if (!isMenuAllowed) {
      return null
    }
    switch (menu) {
      case panelItemsKeys.overview:
        return (
          <ResponsesOverview
            surveyId={surveyId}
            survey={survey}
            surveyQuestions={responses?.surveyQuestions}
          />
        )
      case panelItemsKeys.statistics:
        return (
          <ResponsesStatistics
            filters={statisticsFilters}
            surveyId={surveyId}
            isRightBar={showStatisticsFilters}
            survey={survey}
            questionOptions={questionOptions}
            appliedFilters={appliedFilters}
            setAppliedFilters={setAppliedFilters}
            filtersExpanded={filtersExpanded}
            setFiltersExpanded={setFiltersExpanded}
            onRemoveFilter={removeAppliedFilter}
            timeFrame={timeFrame}
            setTimeFrame={setTimeFrame}
            onClearTimeFrame={clearTimeFrame}
            filterSet={filterSet}
            onFilterError={showFilterError}
          />
        )
      case panelItemsKeys.list:
        if (tabKey === TAB_KEYS.RESPONSES) {
          return (
            <ResponsesTable
              responsesData={responses}
              globalFilter={globalFilter}
              setGlobalFilter={setGlobalFilter}
              setSorting={setSorting}
              sorting={sorting}
              sortedColumnId={sortedColumnId}
              filterSet={filterSet}
              survey={survey}
              onPaginationChange={onPaginationChange}
              onSortChange={onSortChange}
              handleResponsesDelete={handleResponsesDelete}
              handleAttachmentsDelete={handleAttachmentsDelete}
              handleResponsesUpdate={handleResponsesUpdate}
              pagination={pagination}
              setPagination={setPagination}
              isFetching={isFetching}
              disableUpdatingResponses={!hasResponsesUpdatePermission}
              deepLinkResponseId={deepLinkResponseId}
              onResponseModalOpen={handleResponseModalOpen}
              onResponseModalClose={handleResponseModalClose}
            />
          )
        }
        return null
      default:
        return (
          <ResponsesOverview
            surveyId={surveyId}
            survey={survey}
            surveyQuestions={responses?.surveyQuestions}
          />
        )
    }
  }

  // Nothing to show yet. When the very first request is the one that failed
  // there are no earlier rows to fall back on, and a loader that never resolves
  // would read as "still working" — so the reason takes its place. The Toaster
  // lives here too, or the message the effect above raises has nowhere to go.
  if (!survey?.sid || (canViewResponses && !responses)) {
    return (
      <div
        style={{ height: '100vh' }}
        className="d-flex flex-column justify-content-center align-items-center"
      >
        <Toaster />
        {responsesError ? (
          <>
            <h1 className="">{t('Responses could not be loaded')}</h1>
            <p className="mt-2">{responsesError.message}</p>
          </>
        ) : (
          <>
            <span
              style={{ width: 48, height: 48 }}
              className="loader mb-4"
            ></span>
            <h1 className="">{t('Loading responses...')}</h1>
          </>
        )}
      </div>
    )
  }

  return (
    <Container className="responses" fluid>
      {isFetching && (
        <div className="responses-refreshing-loader">
          <div className="spinner-border text-primary"> </div>
        </div>
      )}
      <Toaster />
      <ComponentModal
        show={showExportModal}
        onHide={() => setShowExportModal(false)}
        title={t('Export results')}
        headerClassname="export-results-modal-header"
        Component={
          <ExportResponsesModal
            survey={survey}
            surveyLanguage={survey?.language}
            additionalLanguages={survey?.additionalLanguages}
            exportRef={exportOptionsRef}
          />
        }
        componentClassname="export-responses-modal"
        modalClassname="export-results-modal"
        useFooter
        confirmButtonText={
          isExporting ? t('Exporting...') : t('Export results')
        }
        onConfirm={handleExport}
        isLoading={isExporting}
      />
      <div className="responses-body">
        <LeftSideBar
          showSidebarCloseButton={false}
          page={PAGES.RESPONSES}
          navigatePage={PAGES.EDITOR}
          surveyId={surveyId}
        />
        <div className="body-content mt-3">
          {tabKey !== TAB_KEYS.STATISTICS && (
            <div className="mb-3">
              <ResponsesHeader
                tabKey={tabKey}
                survey={survey}
                questionOptions={questionOptions}
                appliedFilters={appliedFilters}
                setAppliedFilters={setAppliedFilters}
                timeFrame={timeFrame}
                setTimeFrame={setTimeFrame}
              />
            </div>
          )}
          {menu === panelItemsKeys.list && (
            <ActiveFilters
              className="mb-3"
              appliedFilters={appliedFilters}
              questionOptions={questionOptions}
              survey={survey}
              expanded={filtersExpanded}
              setExpanded={setFiltersExpanded}
              onRemove={removeAppliedFilter}
              timeFrame={timeFrame}
              onClearTimeFrame={clearTimeFrame}
            />
          )}
          {renderCurrentMenu()}
        </div>
        <RightSideBar
          filters={statisticsFilters}
          setFilters={setStatisticsFilters}
          tabKey={tabKey}
          showStatisticsFilters={showStatisticsFilters}
          setShowStatisticsFilters={setShowStatisticsFilters}
        />
      </div>
    </Container>
  )
}
