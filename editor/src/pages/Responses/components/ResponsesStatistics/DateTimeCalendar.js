import {
  createContext,
  useContext,
  useId,
  useMemo,
  useRef,
  useState,
} from 'react'
import { DayButton, DayPicker } from '@daypicker/react'
import { endOfYear, startOfMonth, startOfYear } from 'date-fns'
import classNames from 'classnames'

import { useUserDateFnsFormat } from 'hooks'

import { useDayPickerSetup } from 'components/UIComponents/DateRangePicker/DateRangeCalendar'
import { DateRangePanelModal } from 'components/UIComponents/DateRangePicker/DateRangePanelModal'

import { DateTimeRangeModal } from './DateTimeRangeModal.js'
import {
  formatDay,
  formatResponseCount,
  toDate,
  toDayKey,
} from './dateTimeUtils'

const DayCountsContext = createContext({})

const DayCountButton = ({ children, ...props }) => {
  const days = useContext(DayCountsContext)
  const count = props.modifiers.outside ? 0 : days[toDayKey(props.day.date)]

  return (
    <DayButton {...props}>
      <span className="responses-statistics-calendar-day-number">
        {children}
      </span>
      {count > 0 && (
        <span className="responses-statistics-calendar-day-count">
          {formatResponseCount(count)}
        </span>
      )}
    </DayButton>
  )
}

/**
 * Calendar view of a Date/time question: the range of entered dates above a
 * month grid whose days show how many answers entered that date. A day with
 * answers of a question that records times opens its time breakdown, and
 * "View responses by date range" opens the breakdown of a picked range.
 */
export const DateTimeCalendar = ({
  surveyId,
  question = {},
  filters,
  filterSet,
  stats,
  calendarState = {},
  onCalendarStateChange,
}) => {
  const [breakdownRange, setBreakdownRange] = useState(null)
  // The range picker; `returnTo` is the breakdown range it was opened from,
  // shown again on Cancel. Only one of the two modals is open at a time.
  const [rangePicker, setRangePicker] = useState(null)
  const [isFromDay, setIsFromDay] = useState(false)
  const calendarRef = useRef(null)
  const openerRef = useRef(null)
  const rangeLabelId = useId()
  const days = useMemo(() => stats?.days ?? {}, [stats])
  const earliest = stats?.earliest ?? null
  const latest = stats?.latest ?? null

  const month =
    calendarState.month ?? startOfMonth(toDate(latest) ?? new Date())
  const { locale, formatters, components, weekStartsOn } =
    useDayPickerSetup(month)
  const dateFormat = useUserDateFnsFormat()
  const selected = toDate(calendarState.selectedDate)
  const startMonth = startOfYear(
    toDate(earliest) && toDate(earliest) < month ? toDate(earliest) : month
  )
  const endMonth = endOfYear(
    toDate(latest) && toDate(latest) > month ? toDate(latest) : month
  )

  const update = (changes) =>
    onCalendarStateChange?.({ ...calendarState, month, ...changes })

  const goTo = (dayKey) =>
    update({ month: startOfMonth(toDate(dayKey)), selectedDate: dayKey })

  const handleDayClick = (date, modifiers, event) => {
    if (question.hasTime && !modifiers.outside && days[toDayKey(date)]) {
      const dayKey = toDayKey(date)
      openerRef.current = event.currentTarget
      setIsFromDay(true)
      setBreakdownRange({ from: dayKey, to: dayKey })
    }
  }

  const openPickerFromLink = (event) => {
    openerRef.current = event.currentTarget
    setIsFromDay(false)
    setRangePicker({ returnTo: null })
  }

  const restoreFocus = () => {
    if (breakdownRange || rangePicker) {
      return
    }
    const opener = openerRef.current?.isConnected
      ? openerRef.current
      : calendarRef.current?.querySelector('.rdp-selected .rdp-day_button')
    opener?.focus()
  }

  const openPickerFromBreakdown = () => {
    setRangePicker({ returnTo: breakdownRange })
    setBreakdownRange(null)
  }

  const cancelRangePicker = () => {
    setBreakdownRange(rangePicker?.returnTo ?? null)
    setRangePicker(null)
  }

  // The picker starts from the breakdown it was opened from, or the last range.
  const pickerRange = rangePicker?.returnTo ?? calendarState.range

  const confirmRange = ({ from, to }) => {
    const range = { from: toDayKey(from), to: toDayKey(to) }
    setRangePicker(null)
    setBreakdownRange(range)
    update(
      isFromDay && range.from === range.to
        ? {
            month: startOfMonth(toDate(range.from)),
            selectedDate: range.from,
            range,
          }
        : { range }
    )
  }

  const calendarComponents = useMemo(
    () => ({ ...components, DayButton: DayCountButton }),
    [components]
  )

  const labels = useMemo(() => {
    const dayLabelFormat = new Intl.DateTimeFormat(locale.code, {
      dateStyle: 'full',
    })
    return {
      labelDayButton: (date) => {
        const count = days[toDayKey(date)]
        const label = dayLabelFormat.format(date)
        return count ? `${label}, ${formatResponseCount(count)}` : label
      },
    }
  }, [days, locale.code])

  return (
    <>
      <div className="responses-statistics-calendar" ref={calendarRef}>
        <div className="responses-statistics-calendar-range">
          <span
            id={rangeLabelId}
            className="responses-statistics-calendar-range-label"
          >
            {t('Range of responses:')}
          </span>
          <div
            className="responses-statistics-calendar-range-fields"
            role="group"
            aria-labelledby={rangeLabelId}
          >
            <div className="responses-statistics-calendar-range-field">
              <input
                type="text"
                readOnly
                className="form-control"
                value={formatDay(earliest, locale.code, dateFormat)}
                aria-label={t('Earliest date')}
              />
              <button
                type="button"
                className="responses-statistics-calendar-range-link"
                disabled={!earliest}
                onClick={() => goTo(earliest)}
              >
                <i className="ri-arrow-left-line" aria-hidden="true"></i>
                {t('Go to earliest date')}
              </button>
            </div>
            <span className="responses-statistics-calendar-range-until">
              {t('until')}
            </span>
            <div className="responses-statistics-calendar-range-field">
              <input
                type="text"
                readOnly
                className="form-control"
                value={formatDay(latest, locale.code, dateFormat)}
                aria-label={t('Latest date')}
              />
              <button
                type="button"
                className={classNames(
                  'responses-statistics-calendar-range-link',
                  'responses-statistics-calendar-range-link--end'
                )}
                disabled={!latest}
                onClick={() => goTo(latest)}
              >
                {t('Go to latest date')}
                <i className="ri-arrow-right-line" aria-hidden="true"></i>
              </button>
            </div>
            <button
              type="button"
              className="responses-statistics-calendar-range-picker-link"
              aria-haspopup="dialog"
              onClick={openPickerFromLink}
            >
              <i className="ri-calendar-line" aria-hidden="true"></i>
              {t('View responses by date range')}
            </button>
          </div>
        </div>

        <DayCountsContext.Provider value={days}>
          <DayPicker
            mode="single"
            required
            captionLayout="dropdown"
            navLayout="around"
            showOutsideDays
            locale={locale}
            weekStartsOn={weekStartsOn}
            formatters={formatters}
            components={calendarComponents}
            labels={labels}
            selected={selected}
            onSelect={(date) =>
              date && update({ selectedDate: toDayKey(date) })
            }
            onDayClick={handleDayClick}
            month={month}
            onMonthChange={(newMonth) => update({ month: newMonth })}
            startMonth={startMonth}
            endMonth={endMonth}
            modifiers={{ hasResponses: (date) => !!days[toDayKey(date)] }}
            modifiersClassNames={{
              hasResponses: 'responses-statistics-calendar-day--has-responses',
            }}
          />
        </DayCountsContext.Provider>

        <DateTimeRangeModal
          surveyId={surveyId}
          question={question}
          filters={filters}
          filterSet={filterSet}
          range={breakdownRange}
          isRangeFlow={!isFromDay}
          onOpenPicker={openPickerFromBreakdown}
          onHide={() => setBreakdownRange(null)}
          onExited={restoreFocus}
          restoreFocus={false}
        />
      </div>
      <DateRangePanelModal
        show={!!rangePicker}
        onHide={cancelRangePicker}
        onExited={restoreFocus}
        restoreFocus={false}
        label={t('View responses by date range')}
        initialRange={{
          from: toDate(pickerRange?.from),
          to: toDate(pickerRange?.to),
        }}
        initialMonth={toDate(pickerRange?.from) ?? month}
        onConfirm={confirmRange}
      />
    </>
  )
}
