import React, {
  useEffect,
  useLayoutEffect,
  useMemo,
  useRef,
  useState,
} from 'react'
import { format } from 'util'
import classNames from 'classnames'
import { OverlayTrigger, Tooltip } from 'react-bootstrap'

import { isFilterComplete } from '../ResponsesStatistics/StatisticsFiltersModal/utils'
import { TIME_FRAME_ID, describeTimeFrame } from '../TimeFrame/timeFrame'
import { useDateLocale } from '../../utils/useDateLocale'
import { countChipsOnOneLine } from './countChipsOnOneLine'
import { describeFilter } from './describeFilter'

const CHIP_GAP = 8

const ChipTooltip = ({ chip }) => (
  <div className="responses-active-filters-tooltip-content">
    <div>{chip.heading}</div>
    {chip.text && <div>{chip.text}</div>}
    {chip.lines.length > 0 && (
      <ul>
        {chip.lines.map((line, index) => (
          <li key={index}>{line}</li>
        ))}
      </ul>
    )}
  </div>
)

const chipDetails = ({ label, heading, text, lines }) =>
  [
    heading && !label.includes(heading) ? heading : null,
    text && text !== label ? text : null,
    ...lines,
  ]
    .filter(Boolean)
    .join(', ')

export const ActiveFilters = ({
  appliedFilters = [],
  questionOptions = [],
  survey,
  expanded = false,
  setExpanded = () => {},
  onRemove,
  timeFrame = null,
  onClearTimeFrame = () => {},
  className,
}) => {
  const locale = useDateLocale()
  const chips = useMemo(
    () =>
      [
        ...(timeFrame
          ? [{ id: TIME_FRAME_ID, ...describeTimeFrame(timeFrame, locale) }]
          : []),
        ...appliedFilters.filter(isFilterComplete).map((filter) => ({
          id: filter.id,
          ...describeFilter(filter, { questionOptions, survey, locale }),
        })),
      ].map((chip) => ({ ...chip, details: chipDetails(chip) })),
    [appliedFilters, questionOptions, survey, timeFrame, locale]
  )
  const [visibleCount, setVisibleCount] = useState(chips.length)
  const measureRef = useRef(null)
  const removeButtonsRef = useRef(new Map())
  const pendingFocusRef = useRef(null)

  useEffect(() => {
    const pending = pendingFocusRef.current
    if (!pending) return
    pendingFocusRef.current = null

    const target =
      (pending.chipId && removeButtonsRef.current.get(pending.chipId)) ||
      document.querySelector(pending.fallback)
    target?.focus()
  }, [chips])

  useLayoutEffect(() => {
    const measure = measureRef.current
    if (!measure) {
      setExpanded(false)
      return undefined
    }

    const update = () => {
      if (!measure.clientWidth) {
        setVisibleCount(chips.length)
        return
      }
      const chipWidths = [
        ...measure.querySelectorAll('.responses-active-filters-chip'),
      ].map((chip) => chip.offsetWidth)
      const toggle = measure.querySelector('.responses-active-filters-toggle')
      const count = countChipsOnOneLine(
        chipWidths,
        measure.clientWidth,
        toggle?.offsetWidth ?? 0,
        CHIP_GAP
      )
      setVisibleCount(count)
      if (count >= chips.length) {
        setExpanded(false)
      }
    }

    update()
    const observer = new ResizeObserver(update)
    observer.observe(measure)
    return () => observer.disconnect()
  }, [chips])

  if (!chips.length) {
    return null
  }

  const hasMore = visibleCount < chips.length
  const isExpanded = expanded && hasMore
  const shownChips = isExpanded ? chips : chips.slice(0, visibleCount)

  const removeChip = (id) => {
    // A visible neighbour, so the focus never lands on a chip hidden behind
    // "Show more". Only when the removed chip was the only one shown, take
    // the next chip: it becomes the first, and the first is always shown.
    const index = shownChips.findIndex((chip) => chip.id === id)
    const neighbour =
      shownChips[index + 1] ?? shownChips[index - 1] ?? chips[index + 1]
    const isTimeFrame = id === TIME_FRAME_ID
    pendingFocusRef.current = {
      chipId: neighbour?.id,
      fallback: isTimeFrame ? '.time-frame-button' : '.filter-button',
    }
    if (isTimeFrame) {
      onClearTimeFrame()
    } else {
      onRemove(id)
    }
  }

  return (
    <div className={classNames('responses-active-filters', className)}>
      <div
        ref={measureRef}
        className="responses-active-filters-measure"
        aria-hidden="true"
      >
        {chips.map((chip) => (
          <span key={chip.id} className="responses-active-filters-chip">
            <span className="responses-active-filters-chip-label">
              {chip.label}
            </span>
            <button
              type="button"
              className="responses-active-filters-chip-remove"
              tabIndex={-1}
            >
              <i className="ri-close-line" />
            </button>
          </span>
        ))}
        <button
          type="button"
          className="responses-active-filters-toggle"
          tabIndex={-1}
        >
          {t('Show more')}
        </button>
      </div>
      <ul
        className={classNames('responses-active-filters-list', {
          'is-collapsed': hasMore && !isExpanded,
        })}
        aria-label={t('Active filters')}
      >
        {shownChips.map((chip) => (
          <li key={chip.id} className="responses-active-filters-chip">
            <OverlayTrigger
              placement="bottom"
              offset={[0, 10]}
              overlay={
                <Tooltip
                  id={`responses-active-filter-${chip.id}`}
                  className="responses-active-filters-tooltip"
                >
                  <ChipTooltip chip={chip} />
                </Tooltip>
              }
            >
              <span
                className="responses-active-filters-chip-label"
                tabIndex={0}
              >
                {chip.label}
                {chip.details && (
                  <span className="visually-hidden">, {chip.details}</span>
                )}
              </span>
            </OverlayTrigger>
            <button
              type="button"
              className="responses-active-filters-chip-remove"
              aria-label={format(t('Remove filter %s'), chip.label)}
              ref={(button) => {
                if (button) {
                  removeButtonsRef.current.set(chip.id, button)
                } else {
                  removeButtonsRef.current.delete(chip.id)
                }
              }}
              onClick={() => removeChip(chip.id)}
            >
              <i className="ri-close-line" aria-hidden="true" />
            </button>
          </li>
        ))}
        {hasMore && (
          <li className="responses-active-filters-more">
            <button
              type="button"
              className="responses-active-filters-toggle"
              aria-expanded={isExpanded}
              onClick={() => setExpanded(!isExpanded)}
            >
              {isExpanded ? t('Show less') : t('Show more')}
            </button>
          </li>
        )}
      </ul>
    </div>
  )
}
