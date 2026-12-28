import { useState } from 'react'
import classNames from 'classnames'

import { Button } from 'components'
import { TAB_KEYS } from './utils'
import { useParams } from 'react-router-dom'
import { panelItemsKeys } from './Sidebars'
import { StatisticsDetailModal } from './components/ResponsesStatistics/StatisticsDetailModal.js'
import { StatisticsFiltersBuilder } from './components/ResponsesStatistics/StatisticsFiltersModal'
import { TimeFrameButton } from './components/TimeFrame'

// Per-tab switch for the filter button. Both tabs can act on the filter now;
// kept so either can be turned off on its own.
const SHOW_RESPONSES_FILTER_BUTTON = true
const SHOW_STATISTICS_FILTER_BUTTON = true

export const ResponsesHeader = ({
  tabKey,
  survey,
  questionOptions = [],
  appliedFilters = [],
  setAppliedFilters = () => {},
  timeFrame = null,
  setTimeFrame = () => {},
}) => {
  const { menu } = useParams()
  const [showFilterModal, setShowFilterModal] = useState(false)

  const isStatistics = tabKey === TAB_KEYS.STATISTICS
  const showFilterButton = isStatistics
    ? SHOW_STATISTICS_FILTER_BUTTON
    : SHOW_RESPONSES_FILTER_BUTTON

  if (menu === panelItemsKeys.overview) {
    return null
  }

  const applyFilters = (filters) => {
    setAppliedFilters(filters)
    setShowFilterModal(false)
  }

  return (
    <div className="d-flex justify-content-between">
      <div
        className={classNames('d-flex gap-2 align-items-center', {
          'opacity-0 disabled': tabKey === TAB_KEYS.OVERVIEW,
        })}
      >
        {survey?.datestamp && (
          <div>
            <TimeFrameButton timeFrame={timeFrame} onChange={setTimeFrame} />
          </div>
        )}
        {showFilterButton && (
          <div>
            <Button
              className={`btn filter-button`}
              onClick={() => setShowFilterModal(true)}
              variant="light"
            >
              <i className="ri-filter-2-line me-2"></i>
              {t('Filter')}
            </Button>
          </div>
        )}
      </div>
      <StatisticsDetailModal
        show={showFilterModal}
        onHide={() => setShowFilterModal(false)}
        title={
          <span className="responses-statistics-modal-title">
            {t('Filter')}
          </span>
        }
        modalClassname="responses-statistics-filters-modal"
      >
        <div className="responses-statistics-filters-modal-body">
          {showFilterModal && (
            <StatisticsFiltersBuilder
              survey={survey}
              questionOptions={questionOptions}
              appliedFilters={appliedFilters}
              onApply={applyFilters}
            />
          )}
        </div>
      </StatisticsDetailModal>
    </div>
  )
}
