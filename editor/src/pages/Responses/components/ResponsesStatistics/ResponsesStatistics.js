import React, { useEffect, useState } from 'react'

import { ToggleButtons } from 'components'
import { useStatistics } from 'hooks'
import { useIsInViewport } from 'hooks/useInViewport'

import { ResponsesHeader } from '../../ResponsesHeader'
import { ActiveFilters } from '../ActiveFilters'
import { TAB_KEYS } from '../../utils'
import { VALUE_TYPE } from './ChartsUtils'
import { StatisticsContainer } from './StatisticsContainer.js'
import { Loader } from 'components/UIComponents/Loader/Loader'

const valueTypeOptions = [
  { name: '%', value: VALUE_TYPE.PERCENTAGE },
  { name: '#', value: VALUE_TYPE.COUNT },
]

export const ResponsesStatistics = ({
  surveyId,
  filters = {},
  survey,
  questionOptions = [],
  appliedFilters = [],
  setAppliedFilters,
  filtersExpanded,
  setFiltersExpanded,
  onRemoveFilter,
  timeFrame,
  setTimeFrame,
  onClearTimeFrame,
  filterSet = [],
  onFilterError,
}) => {
  const {
    statistics,
    error,
    isFetching,
    isFetchingNextPage,
    hasNextPage,
    fetchNextPage,
  } = useStatistics(surveyId, filters, filterSet)
  const [valueType, setValueType] = useState(VALUE_TYPE.PERCENTAGE)

  useEffect(() => {
    if (error) {
      onFilterError?.(error)
    }
  }, [error, onFilterError])

  const [loadMoreRef] = useIsInViewport(null, {
    initialInView: false,
    rootMargin: '0px 0px 300px 0px',
    onChange: (inView) => {
      if (inView && hasNextPage && !isFetchingNextPage) {
        fetchNextPage()
      }
    },
  })

  const renderContent = () => {
    if (!statistics?.length) {
      return (
        <div className="responses-statistics-loading">
          {isFetching ? (
            <Loader showBranding label={t('Loading statistics...')} />
          ) : (
            <h2>
              {t(
                'No responses or compatible data available to display statistics.'
              )}
            </h2>
          )}
        </div>
      )
    }

    return (
      <StatisticsContainer
        statistics={statistics}
        surveyId={surveyId}
        valueType={valueType}
        filters={filters}
        filterSet={filterSet}
      />
    )
  }

  return (
    <>
      <div className="responses-statistics-toolbar">
        <ResponsesHeader
          tabKey={TAB_KEYS.STATISTICS}
          survey={survey}
          questionOptions={questionOptions}
          appliedFilters={appliedFilters}
          setAppliedFilters={setAppliedFilters}
          timeFrame={timeFrame}
          setTimeFrame={setTimeFrame}
        />
        <ToggleButtons
          id="statistics-value-type"
          value={valueType}
          onChange={setValueType}
          toggleOptions={valueTypeOptions}
        />
      </div>
      <ActiveFilters
        className="responses-statistics-active-filters"
        appliedFilters={appliedFilters}
        questionOptions={questionOptions}
        survey={survey}
        expanded={filtersExpanded}
        setExpanded={setFiltersExpanded}
        onRemove={onRemoveFilter}
        timeFrame={timeFrame}
        onClearTimeFrame={onClearTimeFrame}
      />
      {renderContent()}
      <div ref={loadMoreRef} className="responses-statistics-load-more">
        {isFetchingNextPage && <Loader size={32} />}
      </div>
    </>
  )
}
