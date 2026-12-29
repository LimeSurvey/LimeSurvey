import React, { useEffect, useMemo, useRef, useState } from 'react'
import {
  useReactTable,
  getCoreRowModel,
  getSortedRowModel,
  getPaginationRowModel,
  getFacetedRowModel,
  getFacetedUniqueValues,
} from '@tanstack/react-table'
import classNames from 'classnames'

import { PaginationButtons } from 'components'
import { QuestionPreview } from 'components/Survey/Questions/QuestionPreview'
import {
  getDefaultColumns,
  getInitialColumnVisibility,
  generateColumns,
  generateData,
  SelectColumnId,
  ActionsColumnId,
  applyStoredColumnVisibility,
  readColumnVisibility,
  writeColumnVisibility,
} from '../../utils'
import { Toast, getSurveyDateFormatsByLanguage } from 'helpers'
import { getResponsesExtraColumns } from 'shared/getResponsesExtraColumns'
import { useUserDateFormat } from 'hooks'

import { BulkActions, ResponseDetailView } from '../'
import { ResponseModals } from '../'
import { ResponsesTableHeader } from './ResponsesTableHeader'
import { ResponsesTableBody } from './ResponsesTableBody'

/**
 * Render survey responses with column management, selection, and detail actions.
 * Rebuild columns when timing definitions change, retaining visibility for
 * surviving columns and placing new timing columns before question columns.
 */
export const ResponsesTable = ({
  survey,
  sortedColumnId,
  sorting,
  filterSet,
  setSorting,
  responsesData,
  handleResponsesDelete = () => {},
  handleAttachmentsDelete = () => {},
  handleResponsesUpdate = () => {},
  pagination,
  setPagination,
  isFetching = false,
  surveyQuestions = [],
  hidePaginationButtons = false,
  hideActions = false,
  hideSelect = false,
  disableUpdatingResponses = false,
  showExtraColumns = true,
  deepLinkResponseId = null,
  onResponseModalOpen = () => {},
  onResponseModalClose = () => {},
}) => {
  const [firstLoad, setFirstLoad] = useState(true)
  const userDateFormat = useUserDateFormat('MM-DD-YYYY')
  const [data, setData] = useState([])
  const [columns, setColumns] = useState([])
  const [rowSelection, setRowSelection] = useState({})
  const [persistentSelection, setPersistentSelection] = useState({})
  const [persistentSelectionHasFiles, setPersistentSelectionHasFiles] =
    useState({})
  const clickedRowRef = useRef({})
  const isBulkActionRef = useRef(false)
  const openedDeepLinkRef = useRef(null)
  const [responseViewRowInfo, setResponseViewRowInfo] = useState(null)
  const [showColumnManagementModal, setShowColumnManagementModal] =
    useState(false)
  const [showResponsesDeleteModal, setShowResponsesDeleteModal] =
    useState(false)
  const [showAttachmentsDeleteModal, setShowAttachmentsDeleteModal] =
    useState(false)
  const [showFiltersColumn, setShowFiltersColumn] = useState(false)
  const [showQuestionComponent, setShowQuestionComponent] = useState(false)
  const [showSurveyDetails, setShowSurveyDetails] = useState(false)
  // Built once per survey, so the date questions' settings aren't computed again on every render
  const surveySettings = useMemo(
    () => ({
      showNoAnswer: survey.showNoAnswer,
      languages: survey.languages,
      dateFormats: getSurveyDateFormatsByLanguage(survey),
    }),
    [survey.showNoAnswer, survey.languages, survey.languageSettings]
  )
  const [columnVisibility, setColumnVisibility] = useState({})
  const cellQuestionInfoRef = useRef({})
  const [showResponseInfoOnNextPage, setShowResponseInfoOnNextPage] =
    useState(false)

  const [columnsOrder, setColumnsOrder] = useState([])
  const [pinnedColumns, setPinnedColumns] = useState([SelectColumnId])

  const handleRowSelectionChange = (updaterOrValue) => {
    const newSelection =
      typeof updaterOrValue === 'function'
        ? updaterOrValue(rowSelection)
        : updaterOrValue

    setRowSelection(newSelection)

    // Sync with persistent selection
    setPersistentSelection((prev) => {
      const updated = { ...prev }

      // Remove deselected rows (rows on current page that are no longer selected)
      const currentPageRowIds = data.map((row) =>
        row?.id === undefined ? '' : String(row.id)
      )
      currentPageRowIds.forEach((id) => {
        if (!newSelection[id]) {
          delete updated[id]
        }
      })

      // Add newly selected rows
      Object.keys(newSelection).forEach((id) => {
        if (newSelection[id]) {
          updated[id] = true
        }
      })

      return updated
    })

    // Track, per response id, whether it has files, so bulk actions (like
    // "Download files") can be evaluated against the whole selection
    // instead of only the last clicked row.
    setPersistentSelectionHasFiles((prev) => {
      const updated = { ...prev }

      data.forEach((row) => {
        const id = row?.id === undefined ? '' : String(row.id)
        if (!newSelection[id]) {
          delete updated[id]
        } else {
          updated[id] = !!row.hasFiles
        }
      })

      return updated
    })
  }

  const table = useReactTable({
    data,
    columns,
    state: {
      sorting,
      pagination,
      rowSelection,
      columnVisibility,
      columnOrder: columnsOrder,
      columnPinning: {
        left: pinnedColumns,
        right: [ActionsColumnId],
      },
    },
    defaultColumn: {
      size: 80,
      maxSize: 1000,
      minSize: 200,
    },
    onColumnOrderChange: setColumnsOrder,
    onSortingChange: setSorting,
    onRowSelectionChange: handleRowSelectionChange,
    getCoreRowModel: getCoreRowModel(),
    getSortedRowModel: getSortedRowModel(),
    getPaginationRowModel: getPaginationRowModel(),
    getFacetedRowModel: getFacetedRowModel(),
    rowCount: responsesData._meta?.pagination?.totalItems,
    getFacetedUniqueValues: getFacetedUniqueValues(),
    enableRowSelection: true,
    onPaginationChange: setPagination,
    manualPagination: true,
    manualFiltering: true,
    manualSorting: true,
    columnResizeMode: 'onChange',
    enableColumnResizing: true,
    getRowId: (row, index) => {
      return row?.id === undefined ? index : row?.id
    },
  })

  useEffect(() => {
    if (!responsesData || !survey.sid) {
      return
    }

    const defaultColumns = getDefaultColumns({
      onResponseDetailViewClick: showSurveyPreview,
      deleteCallback: handleResponseDelete,
      showColumnsManagment: () => setShowColumnManagementModal(true),
      onDownloadAllFilesClick: () => handleDownloadAllFiles(false),
      onDeleteResponseFilesClick: () => handleOnActionFilesDeleteClick(),
      survey,
    })

    /**
     * Extract the timing column identity and labels used to detect definition changes.
     */
    const timingColumnDefinition = ({ id, header, meta = {} }) => ({
      id,
      header,
      qid: meta.qid,
      timingType: meta.timingType,
      questionLabel: meta.questionLabel,
      title: meta.title,
    })
    const generatedResponseColumns = [
      ...generateColumns(
        responsesData.surveyQuestions || surveyQuestions,
        survey,
        responsesData.timingFields
      ),
      // Columns of other editions (shared override), not sortable or filterable: Both run on the server.
      // Part of the column ids compared below.
      ...(showExtraColumns
        ? getResponsesExtraColumns({ survey }).map((column) => ({
            ...column,
            enableSorting: false,
            enableColumnFilter: false,
          }))
        : []),
    ]
    const generatedTimingColumns = generatedResponseColumns.filter(
      (column) => column.meta?.columnCategory === 'timing'
    )
    const currentTimingColumns = columns.filter(
      (column) => column.meta?.columnCategory === 'timing'
    )
    const timingFieldsChanged =
      JSON.stringify(generatedTimingColumns.map(timingColumnDefinition)) !==
      JSON.stringify(currentTimingColumns.map(timingColumnDefinition))
    const nonTimingColumnIds = (items) =>
      items
        .filter(
          ({ id, meta }) =>
            id !== SelectColumnId &&
            id !== ActionsColumnId &&
            meta?.columnCategory !== 'timing'
        )
        .map(({ id }) => id)
    const nonTimingColumnsChanged =
      JSON.stringify(nonTimingColumnIds(generatedResponseColumns)) !==
      JSON.stringify(nonTimingColumnIds(columns))

    let generatedColumns = columns

    // Regenerate columns when their generated definitions change.
    if (!columns.length || timingFieldsChanged || nonTimingColumnsChanged) {
      generatedColumns = generatedResponseColumns

      if (!hideSelect) {
        generatedColumns = [defaultColumns.SELECT, ...generatedColumns]
      }

      if (!hideActions) {
        generatedColumns = [...generatedColumns, defaultColumns.ACTIONS]
      }

      setColumns(generatedColumns)
      setColumnVisibility((currentVisibility) => {
        const initialVisibility = applyStoredColumnVisibility(
          generatedColumns,
          getInitialColumnVisibility(generatedColumns),
          readColumnVisibility(survey.sid)
        )
        return Object.fromEntries(
          generatedColumns.map(({ id }) => [
            id,
            currentVisibility[id] ?? initialVisibility[id],
          ])
        )
      })
      setColumnsOrder((currentOrder) => {
        if (!currentOrder.length) {
          return currentOrder
        }

        const newTimingColumnIds = generatedColumns
          .filter(
            ({ id, meta }) =>
              meta?.columnCategory === 'timing' && !currentOrder.includes(id)
          )
          .map(({ id }) => id)
        const firstQuestionIndex = currentOrder.findIndex((id) =>
          generatedColumns.some(
            ({ id: columnId, meta }) =>
              columnId === id && meta && 'questionNumber' in meta
          )
        )
        const timingInsertIndex =
          firstQuestionIndex === -1 ? currentOrder.length : firstQuestionIndex
        return [
          ...currentOrder.slice(0, timingInsertIndex),
          ...newTimingColumnIds,
          ...currentOrder.slice(timingInsertIndex),
        ]
      })
      // else if we have columns, then we pop the actions column and re-add it to update the columns ref
    } else if (!hideActions && columns.length) {
      columns.pop()
      setColumns([...columns, defaultColumns.ACTIONS])
    }

    setFirstLoad(false)
    setData(
      generateData(
        responsesData.responses,
        survey.language,
        generatedColumns,
        userDateFormat
      )
    )
  }, [responsesData, survey, userDateFormat])

  useEffect(() => {
    // set the columns order only once after the columns are generated and then control it with the columns manager.
    if (!responsesData || !columns.length || firstLoad || columnsOrder.length) {
      return
    }

    setColumnsOrder(columns.map((c) => c?.id))
  }, [columns])

  // Reset selection when sorting or the filter changes (dataset identity
  // changes).
  useEffect(() => {
    setRowSelection({})
    setPersistentSelection({})
    setPersistentSelectionHasFiles({})
  }, [sorting, filterSet])

  // Restore checkboxes from persistentSelection when page data changes
  useEffect(() => {
    if (!data.length) return
    const restoredSelection = {}
    data.forEach((row) => {
      const id = row?.id === undefined ? '' : String(row.id)
      if (persistentSelection[id]) {
        restoredSelection[id] = true
      }
    })
    setRowSelection(restoredSelection)

    // Reconcile hasFiles for already-selected responses against the latest
    // data, in case it changed (e.g. attachments deleted) without the
    // selection itself changing.
    setPersistentSelectionHasFiles((prev) => {
      const updated = { ...prev }
      data.forEach((row) => {
        const id = row?.id === undefined ? '' : String(row.id)
        if (persistentSelection[id]) {
          updated[id] = !!row.hasFiles
        }
      })
      return updated
    })
  }, [data])

  const handleResponseDelete = () => {
    isBulkActionRef.current = false
    setShowResponsesDeleteModal(true)
  }

  const handleDownloadAllFiles = (isBulkActions = true) => {
    const row = clickedRowRef.current
    const currentSelectedRowId = row.original?.id
    const selectedRowsIds = Object.keys(persistentSelection)
    const responseIdsToDownload = isBulkActions
      ? selectedRowsIds
      : [currentSelectedRowId]
    const hasFiles = isBulkActions
      ? selectedRowsIds.some((id) => persistentSelectionHasFiles[id])
      : row.original?.hasFiles

    if (hasFiles) {
      window.open(
        `${location.protocol}//${location.hostname}/responses/downloadfiles?surveyId=${survey.sid}&responseIds=${responseIdsToDownload.join(',')}`
      )
    } else {
      Toast({
        message: t('No files to download!'),
        position: 'bottom-center',
        duration: 2000,
      })
    }
  }

  const showResponseDetails = (responseTableIndex) => {
    if (responseTableIndex === pagination.pageSize && table.getCanNextPage()) {
      table.nextPage()
      setShowResponseInfoOnNextPage('first')
      return
    } else if (responseTableIndex === -1 && table.getCanPreviousPage()) {
      table.previousPage()
      setShowResponseInfoOnNextPage('last')
      return
    }

    if (responseTableIndex !== -1 && responseTableIndex < pagination.pageSize) {
      const rowInfo = table.getRowModel().rows[responseTableIndex]
      showSurveyPreview(rowInfo)
    }
  }

  const showSurveyPreview = (_row = null) => {
    const row = _row ? _row : clickedRowRef.current

    setResponseViewRowInfo(row)
    setShowSurveyDetails(true)

    if (row?.original?.id !== undefined) {
      onResponseModalOpen(row.original.id)
    }
  }

  // Close cleanup so the shared `id` is removed from the URL.
  const handleSetShowSurveyDetails = (value) => {
    setShowSurveyDetails(value)
    if (!value) {
      onResponseModalClose()
    }
  }

  // Open the detail modal for a deep-linked response once its page data loads.
  useEffect(() => {
    if (isFetching || !deepLinkResponseId || !data.length) {
      return
    }

    if (openedDeepLinkRef.current === deepLinkResponseId) {
      return
    }

    const row = table
      .getRowModel()
      .rows.find((r) => String(r?.original?.id) === String(deepLinkResponseId))

    if (row) {
      openedDeepLinkRef.current = deepLinkResponseId
      clickedRowRef.current = row
      showSurveyPreview(row)
    }
  }, [data, isFetching, deepLinkResponseId])

  // Rebind the open response detail to the refreshed row, so it shows the updated values.
  useEffect(() => {
    const openResponseId = responseViewRowInfo?.original?.id

    if (!showSurveyDetails || openResponseId === undefined) {
      return
    }

    const refreshedRow = table
      .getRowModel()
      .rows.find((r) => String(r?.original?.id) === String(openResponseId))

    if (refreshedRow && refreshedRow !== responseViewRowInfo) {
      setResponseViewRowInfo(refreshedRow)
    }
  }, [data])

  const handleOnSave = (valuesInfo, row) => {
    const updateValue = {}
    const responseId = row.original.id

    for (const key in valuesInfo) {
      updateValue[responseId] = {
        ...updateValue[[responseId]],
        [key]: valuesInfo[key],
      }
    }

    handleResponsesUpdate(updateValue)
    setShowQuestionComponent(false)
  }

  const onResponsesDeleteConfirm = () => {
    const selectedRowsIds = isBulkActionRef.current
      ? Object.keys(persistentSelection)
      : [clickedRowRef.current.original.id]

    handleResponsesDelete(selectedRowsIds, false)
    if (isBulkActionRef.current) {
      setPersistentSelection({})
      setRowSelection({})
    }
  }

  const handleOnActionFilesDeleteClick = () => {
    setShowAttachmentsDeleteModal(true)
  }

  const handleDeletingFiles = () => {
    const row = clickedRowRef.current
    const currentSelectedRowId = row.original?.id
    const selectedRowsIds = Object.keys(persistentSelection)

    const responseIdsToDeleteFiles = isBulkActionRef.current
      ? selectedRowsIds
      : [currentSelectedRowId]

    handleAttachmentsDelete(responseIdsToDeleteFiles)
    if (isBulkActionRef.current) {
      setPersistentSelection({})
      setRowSelection({})
    }
    isBulkActionRef.current = false
  }

  const handleOnColumnsManagementConfirm = (columnsInfo) => {
    const columnOrder = columnsInfo.map((column) => column.id)
    const columnVisibility = Object.assign(
      {},
      ...columnsInfo.map((column) => {
        return { [column.id]: column.checked }
      })
    )

    setColumnVisibility(columnVisibility)
    setColumnsOrder(columnOrder)
    writeColumnVisibility(survey.sid, columnsInfo)
  }

  useEffect(() => {
    if (isFetching) {
      return
    }

    try {
      const rows = table.getRowModel().rows
      if (showResponseInfoOnNextPage === 'first') {
        clickedRowRef.current = rows[0]
        showSurveyPreview(clickedRowRef.current)
      } else if (showResponseInfoOnNextPage === 'last') {
        clickedRowRef.current = rows[rows.length - 1]
        showSurveyPreview(clickedRowRef.current)
      }
    } catch (e) {
      // eslint-disable-next-line no-console
      console.error(e)
    } finally {
      setShowResponseInfoOnNextPage(false)
    }
  }, [data])

  return (
    <>
      <div className="responses-table">
        <div className="table-container">
          <table className="table table-hover align-middle">
            <ResponsesTableHeader
              pinnedColumns={pinnedColumns}
              setPinnedColumns={setPinnedColumns}
              table={table}
              sortableColumns={responsesData._meta?.sortableColumns}
            />
            <ResponsesTableBody
              cellQuestionInfoRef={cellQuestionInfoRef}
              clickedRowRef={clickedRowRef}
              setShowQuestionComponent={setShowQuestionComponent}
              sid={survey.sid}
              sortedColumnId={sortedColumnId}
              table={table}
              baseLanguage={survey.language}
              surveyDateFormat={surveySettings.dateFormats[survey.language]}
            />
          </table>
        </div>

        <div
          className={classNames(
            'd-flex justify-content-center align-content-center py-1 px-4',
            { 'd-none': hidePaginationButtons }
          )}
        >
          <PaginationButtons
            OnPageNumberClick={(number) => table.setPageIndex(number)}
            canGoNextPage={table.getCanNextPage()}
            canGoPrevPage={table.getCanPreviousPage()}
            currentPageIndex={pagination.pageIndex}
            maxNumberOfButtons={5}
            onFirstPageClick={table.firstPage}
            onLastPageClick={table.lastPage}
            onNextPageClick={table.nextPage}
            onPrevPageClick={table.previousPage}
            totalPages={table.getPageCount()}
            totalResults={responsesData._meta?.pagination?.totalItems}
            onPageSizeChange={(value) => {
              table.setPageSize(value)
              table.firstPage()
            }}
            pageSize={pagination.pageSize}
          />
        </div>
      </div>
      <BulkActions
        table={table}
        selectedCount={Object.keys(persistentSelection).length}
        onDeleteClick={() => {
          setShowResponsesDeleteModal(true)
          isBulkActionRef.current = true
        }}
        onAttachmentsDeleteClick={() => {
          setShowAttachmentsDeleteModal(true)
          isBulkActionRef.current = true
        }}
        onDownloadFilesClick={handleDownloadAllFiles}
        onUnselectAll={() => {
          setPersistentSelection({})
          setRowSelection({})
        }}
      />
      <ResponseModals
        showResponsesDeleteModal={showResponsesDeleteModal}
        isBulkAction={isBulkActionRef.current}
        selectedRowsIds={Object.keys(persistentSelection)}
        setShowResponsesDeleteModal={setShowResponsesDeleteModal}
        setShowAttachmentsDeleteModal={setShowAttachmentsDeleteModal}
        onAttachmentsDeleteConfirm={handleDeletingFiles}
        showAttachmentsDeleteModal={showAttachmentsDeleteModal}
        showFiltersColumn={showFiltersColumn}
        setShowFiltersColumn={setShowFiltersColumn}
        showSurveyDetails={showSurveyDetails}
        setShowSurveyDetails={handleSetShowSurveyDetails}
        showQuestionComponent={showQuestionComponent}
        setShowQuestionComponent={setShowQuestionComponent}
        setShowColumnManagementModal={setShowColumnManagementModal}
        showColumnManagementModal={showColumnManagementModal}
        onResponsesDeleteConfirm={() => onResponsesDeleteConfirm()}
        handleOnColumnsManagementConfirm={handleOnColumnsManagementConfirm}
        handleOnHide={() => {
          isBulkActionRef.current = false
        }}
        table={table}
        saveTimings={survey.saveTimings}
        QuestionComponent={
          <QuestionPreview
            surveySettings={surveySettings}
            language={survey.language}
            valueInfo={cellQuestionInfoRef.current}
            onSave={(valueInfo) =>
              handleOnSave(valueInfo, clickedRowRef.current)
            }
            onCancel={() => setShowQuestionComponent(false)}
            clickedRowRef={clickedRowRef}
            disableUpdatingResponses={disableUpdatingResponses}
          />
        }
        SurveyDetailsComponent={
          <ResponseDetailView
            language={survey.language}
            survey={survey}
            meta={{ ...clickedRowRef.current?.original?.meta }}
            onSave={(valueInfo) => handleOnSave(valueInfo, responseViewRowInfo)}
            OnCancel={() => setShowQuestionComponent(false)}
            canGoNextResponse={
              table.getCanNextPage() ||
              responseViewRowInfo?.index < table.getRowModel().rows.length - 1
            }
            canGoPreviousResponse={
              table.getCanPreviousPage() || responseViewRowInfo?.index > 0
            }
            rowInfo={{ ...responseViewRowInfo }}
            showResponseDetails={showResponseDetails} // to navigate between responses.
            disableUpdatingResponses={disableUpdatingResponses}
          />
        }
      />
    </>
  )
}
