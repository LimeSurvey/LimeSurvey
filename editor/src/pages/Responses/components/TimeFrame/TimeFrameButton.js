import React, { useState } from 'react'

import { Button, TooltipContainer } from 'components'
import { DateRangePanelModal } from 'components/UIComponents/DateRangePicker/DateRangePanelModal'

import { toDate, toDayKey } from '../ResponsesStatistics/dateTimeUtils'
import { useDateLocale } from '../../utils/useDateLocale'
import { formatTimeFrame } from './timeFrame'

// "All time" button: picks the time frame the results are filtered to.
export const TimeFrameButton = ({ timeFrame, onChange }) => {
  const [showPicker, setShowPicker] = useState(false)
  const locale = useDateLocale()

  const confirm = ({ from, to }) => {
    const picked = { from: toDayKey(from), to: toDayKey(to) }
    if (picked.from !== timeFrame?.from || picked.to !== timeFrame?.to) {
      onChange(picked)
    }
    setShowPicker(false)
  }

  return (
    <>
      <TooltipContainer
        tip={timeFrame ? formatTimeFrame(timeFrame, locale) : null}
        placement="bottom"
      >
        <Button
          className="btn time-frame-button"
          onClick={() => setShowPicker(true)}
          variant="light"
        >
          <i className="ri-calendar-line me-2" aria-hidden="true"></i>
          {t('All time')}
        </Button>
      </TooltipContainer>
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
