import React, { useState } from 'react'

import { Button } from 'components'
import { DateRangePanelModal } from 'components/UIComponents/DateRangePicker/DateRangePanelModal'

import { toDate, toDayKey } from '../ResponsesStatistics/dateTimeUtils'

// "All time" button: picks the time frame the results are filtered to. The
// chosen range shows on its active-filter chip.
export const TimeFrameButton = ({ timeFrame, onChange }) => {
  const [showPicker, setShowPicker] = useState(false)

  const confirm = ({ from, to }) => {
    const picked = { from: toDayKey(from), to: toDayKey(to) }
    if (picked.from !== timeFrame?.from || picked.to !== timeFrame?.to) {
      onChange(picked)
    }
    setShowPicker(false)
  }

  return (
    <>
      <Button
        className="btn time-frame-button"
        onClick={() => setShowPicker(true)}
        variant="light"
      >
        <i className="ri-calendar-line me-2" aria-hidden="true"></i>
        {t('All time')}
      </Button>
      <DateRangePanelModal
        show={showPicker}
        onHide={() => setShowPicker(false)}
        label={t('Set time frame')}
        initialRange={{
          from: toDate(timeFrame?.from),
          to: toDate(timeFrame?.to),
        }}
        onConfirm={confirm}
      />
    </>
  )
}
