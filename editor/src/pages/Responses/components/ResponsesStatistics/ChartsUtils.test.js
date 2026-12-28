import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import {
  BAR_MIN_CATEGORY_WIDTH,
  CustomTooltip,
  FocusableChartItem,
  BAR_SCROLL_THRESHOLD,
  getBarChartMinWidth,
  getCategoryAxisWidth,
  getStatisticsGraphsForType,
  hasOtherAnswers,
  isOtherItem,
  LABEL_CHAR_WIDTH,
  rankLabel,
  statisticsGraphs,
  TEXT_QUESTION_TYPES,
} from './ChartsUtils'
import {
  QT_D_DATE,
  QT_J_MAP,
  QT_Q_MULTIPLE_SHORT_TEXT,
  QT_S_SHORT_FREE_TEXT,
} from 'helpers'

global.t = (key) => key

describe('getBarChartMinWidth', () => {
  test('keeps the responsive chart width through the density threshold', () => {
    expect(getBarChartMinWidth(BAR_SCROLL_THRESHOLD)).toBeUndefined()
  })

  test('grows dense charts so their categories remain readable', () => {
    const count = BAR_SCROLL_THRESHOLD + 1

    expect(getBarChartMinWidth(count)).toBe(count * BAR_MIN_CATEGORY_WIDTH)
  })
})

describe('TEXT_QUESTION_TYPES', () => {
  test('includes Map and Browser Detection question types', () => {
    expect(TEXT_QUESTION_TYPES).toEqual(
      expect.arrayContaining([QT_J_MAP, QT_S_SHORT_FREE_TEXT])
    )
  })
})

describe('getStatisticsGraphsForType', () => {
  test('uses only the response list for multiple short text', () => {
    expect(getStatisticsGraphsForType(QT_Q_MULTIPLE_SHORT_TEXT)).toEqual([
      statisticsGraphs.GRID,
    ])
  })

  test('offers the same views for Map as for short text', () => {
    expect(getStatisticsGraphsForType(QT_J_MAP)).toEqual(
      getStatisticsGraphsForType(QT_S_SHORT_FREE_TEXT)
    )
  })

  test('gives date/time questions a calendar and a table', () => {
    expect(getStatisticsGraphsForType(QT_D_DATE)).toEqual([
      statisticsGraphs.CALENDAR,
      statisticsGraphs.TABLE,
    ])
  })
})

describe('getCategoryAxisWidth', () => {
  const options = { maxWidth: 150, imageWidth: 80, gap: 8 }
  const images = [
    { key: 'A1', title: 'https://example.com/a.png' },
    { key: 'A2', title: 'https://example.com/b.png' },
  ]

  test('fits short text labels', () => {
    const data = [
      { key: 'Y', title: 'Yes' },
      { key: 'N', title: 'No answer' },
    ]

    expect(getCategoryAxisWidth(data, options)).toBe(9 * LABEL_CHAR_WIDTH + 8)
  })

  test('caps long text labels at the max width', () => {
    const data = [{ key: 'A1', title: 'No answer for this particular option' }]

    expect(getCategoryAxisWidth(data, options)).toBe(150)
  })

  test('uses the image width when every image chart row shows an image', () => {
    expect(getCategoryAxisWidth(images, { ...options, isImage: true })).toBe(80)
  })

  test.each(['NoAnswer', 'other'])(
    'widens an image chart for its "%s" text label',
    (key) => {
      const data = [...images, { key, title: 'Label longer than images' }]

      expect(getCategoryAxisWidth(data, { ...options, isImage: true })).toBe(
        150
      )
    }
  )
})

describe('isOtherItem', () => {
  it('is true only for the "other" item that carries its answers', () => {
    expect(isOtherItem({ key: 'other', value: 0, otherAnswers: [] })).toBe(true)
    expect(isOtherItem({ key: 'other' })).toBe(false)
    expect(isOtherItem({ key: 'A1', otherAnswers: [] })).toBe(false)
  })
})

describe('hasOtherAnswers', () => {
  it('is true only when somebody chose "other"', () => {
    expect(hasOtherAnswers({ key: 'other', value: 2, otherAnswers: [] })).toBe(
      true
    )
    expect(hasOtherAnswers({ key: 'other', value: 0, otherAnswers: [] })).toBe(
      false
    )
    expect(hasOtherAnswers({ key: 'A1', value: 2, otherAnswers: [] })).toBe(
      false
    )
  })
})

describe('CustomTooltip', () => {
  const OTHER_HINT = 'Click to view all "other" answers'
  const otherPayload = [
    {
      payload: { key: 'other', value: 31, percentage: 23.1, otherAnswers: [] },
    },
  ]

  it('shows the "other" hint on the other item when enabled', () => {
    render(<CustomTooltip active payload={otherPayload} showOtherHint />)
    expect(screen.getByText(OTHER_HINT)).toBeInTheDocument()
  })

  it('hides the "other" hint when not enabled', () => {
    render(<CustomTooltip active payload={otherPayload} />)
    expect(screen.queryByText(OTHER_HINT)).not.toBeInTheDocument()
  })

  it('hides the "other" hint on regular items', () => {
    render(
      <CustomTooltip
        active
        payload={[{ payload: { key: 'A1', value: 5, percentage: 10 } }]}
        showOtherHint
      />
    )
    expect(screen.queryByText(OTHER_HINT)).not.toBeInTheDocument()
  })

  it('shows the "other" hint instead of the comments hint on the other item', () => {
    render(
      <CustomTooltip
        active
        payload={otherPayload}
        showOtherHint
        showCommentsHint
      />
    )
    expect(screen.getByText(OTHER_HINT)).toBeInTheDocument()
    expect(screen.queryByText('Click to view comments')).not.toBeInTheDocument()
  })

  it('says there is nothing to display when nobody chose "other"', () => {
    render(
      <CustomTooltip
        active
        payload={[
          {
            payload: {
              key: 'other',
              value: 0,
              percentage: 0,
              otherAnswers: [],
            },
          },
        ]}
        showOtherHint
      />
    )
    expect(
      screen.getByText('No "other" answers to display')
    ).toBeInTheDocument()
    expect(screen.queryByText(OTHER_HINT)).not.toBeInTheDocument()
  })
})

describe('FocusableChartItem', () => {
  const renderItem = (props) =>
    render(
      <svg>
        <FocusableChartItem {...props}>
          <rect />
        </FocusableChartItem>
      </svg>
    )

  const other = {
    key: 'other',
    title: 'Other',
    value: 3,
    percentage: 30,
    otherAnswers: [{ text: 'Darts', count: 3 }],
  }

  test('"Other" is a button that reads like its tooltip and opens the list on Enter', async () => {
    const onViewOther = jest.fn()
    renderItem({ item: other, onViewOther, otherListId: 'list' })

    const button = screen.getByRole('button', {
      name: 'Other, 3 participants selected this option, Percentage: 30%',
    })
    expect(button).toHaveAttribute('aria-expanded', 'false')
    expect(button).not.toHaveAttribute('aria-controls')

    await userEvent.tab()
    expect(button).toHaveFocus()
    await userEvent.keyboard('{Enter}')
    expect(onViewOther).toHaveBeenCalledTimes(1)
  })

  test('an open "Other" points to its list', () => {
    renderItem({
      item: other,
      onViewOther: jest.fn(),
      isOtherOpen: true,
      otherListId: 'list',
    })

    const button = screen.getByRole('button')
    expect(button).toHaveAttribute('aria-expanded', 'true')
    expect(button).toHaveAttribute('aria-controls', 'list')
  })

  test('an "Other" nobody chose is labelled, but not a Tab stop and opens nothing', async () => {
    const onViewOther = jest.fn()
    renderItem({
      item: { ...other, value: 0, percentage: 0, otherAnswers: [] },
      onViewOther,
    })

    expect(screen.queryByRole('button')).not.toBeInTheDocument()
    const item = screen.getByRole('img', {
      name: 'Other, 0 participants selected this option, Percentage: 0%, No "other" answers to display',
    })

    expect(item).not.toHaveAttribute('tabindex')
    item.focus()
    await userEvent.keyboard('{Enter}')
    expect(onViewOther).not.toHaveBeenCalled()
  })

  test('a regular bar is a button only when a click does something', async () => {
    const item = { key: 'A1', title: 'Boxing', value: 1, percentage: 10 }
    const onActivate = jest.fn()
    const { unmount } = renderItem({ item, onActivate })

    await userEvent.tab()
    await userEvent.keyboard(' ')
    expect(onActivate).toHaveBeenCalledTimes(1)
    expect(
      screen.getByRole('button', {
        name: 'Boxing, 1 participant selected this option, Percentage: 10%',
      })
    ).toBeInTheDocument()
    unmount()

    renderItem({ item })
    expect(screen.queryByRole('button')).not.toBeInTheDocument()
    expect(screen.getByRole('img')).toHaveAttribute('tabindex', '0')
  })
})

describe('rankLabel', () => {
  const originalTranslate = globalThis.t
  afterEach(() => {
    globalThis.t = originalTranslate
  })

  test('uses the translated "Rank %s" label', () => {
    globalThis.t = (text) => (text === 'Rank %s' ? 'Classement %s' : text)
    expect(rankLabel(2)).toBe('Classement 2')
  })
})
