import 'tests/mocks'

import { render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'

import { toDayKey } from '../ResponsesStatistics/dateTimeUtils'
import { TimeFrameButton } from './TimeFrameButton'

describe('TimeFrameButton', () => {
  beforeAll(() => {
    globalThis.t = (text) => text
  })

  test('reads "All time" and opens the date picker', async () => {
    const user = userEvent.setup()
    render(<TimeFrameButton timeFrame={null} onChange={jest.fn()} />)

    await user.click(screen.getByRole('button', { name: 'All time' }))

    expect(
      await screen.findByRole('dialog', { name: 'Set time frame' })
    ).toBeInTheDocument()
  })

  test('hands the picked range on as days', async () => {
    const user = userEvent.setup()
    const onChange = jest.fn()
    render(<TimeFrameButton timeFrame={null} onChange={onChange} />)

    await user.click(screen.getByRole('button', { name: 'All time' }))
    const picker = await screen.findByRole('dialog', {
      name: 'Set time frame',
    })
    await user.click(within(picker).getByRole('button', { name: 'Today' }))
    await user.click(within(picker).getByRole('button', { name: 'Confirm' }))

    const today = toDayKey(new Date())
    expect(onChange).toHaveBeenCalledWith({ from: today, to: today })
  })

  // A new object for the same range would refetch and reset the table's page.
  test('changes nothing when the same range is confirmed again', async () => {
    const user = userEvent.setup()
    const onChange = jest.fn()
    const today = toDayKey(new Date())
    render(
      <TimeFrameButton
        timeFrame={{ from: today, to: today }}
        onChange={onChange}
      />
    )

    await user.click(screen.getByRole('button', { name: 'All time' }))
    const picker = await screen.findByRole('dialog', {
      name: 'Set time frame',
    })
    await user.click(within(picker).getByRole('button', { name: 'Confirm' }))

    expect(onChange).not.toHaveBeenCalled()
  })

  test('keeps its label and shows the range on hover once set', async () => {
    const user = userEvent.setup()
    render(
      <TimeFrameButton
        timeFrame={{ from: '2026-04-10', to: '2026-04-22' }}
        onChange={jest.fn()}
      />
    )

    await user.hover(screen.getByRole('button', { name: 'All time' }))

    expect(await screen.findByRole('tooltip')).toHaveTextContent(
      '10 Apr 2026 – 22 Apr 2026'
    )
  })

  test('shows no tooltip while no range is set', async () => {
    const user = userEvent.setup()
    render(<TimeFrameButton timeFrame={null} onChange={jest.fn()} />)

    await user.hover(screen.getByRole('button', { name: 'All time' }))

    expect(screen.queryByRole('tooltip')).not.toBeInTheDocument()
  })
})
