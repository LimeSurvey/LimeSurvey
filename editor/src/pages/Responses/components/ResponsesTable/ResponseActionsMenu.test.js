import 'tests/mocks'

import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'

import { ResponseActionsMenu } from './ResponseActionsMenu'

const response = { id: 42 }
// The delete action isn't last here, so the test shows plugin actions are placed before it, not at the end
const items = [
  { label: 'View/edit response details', onClick: jest.fn() },
  {
    label: 'Delete this response',
    onClick: jest.fn(),
    className: 'delete-response-action',
  },
  { label: 'Core action after delete', onClick: jest.fn() },
]

const openMenu = async (user, getExtraActions) => {
  // The menu reads app state through react-query
  render(
    <QueryClientProvider client={new QueryClient()}>
      <ResponseActionsMenu
        items={items}
        response={response}
        getExtraActions={getExtraActions}
        actionsTitle="Response actions"
        // As in the responses table: Its actions don't depend on the survey being active
        shouldDisableIfSurveyActive={false}
      />
    </QueryClientProvider>
  )
  await user.click(screen.getByTestId('meatball-menu-button'))
}

const menuLabels = () =>
  screen
    .getAllByRole('button')
    .map((button) => button.textContent.trim())
    .filter((label) => label)

const coreLabels = [
  'View/edit response details',
  'Delete this response',
  'Core action after delete',
]

describe('ResponseActionsMenu', () => {
  beforeAll(() => {
    globalThis.t = (text) => text
  })

  test('adds the extra actions of the response before deleting it', async () => {
    const extraAction = jest.fn()
    const getExtraActions = jest.fn(() => [
      { label: 'Extra action', onClick: extraAction },
    ])
    const user = userEvent.setup()

    await openMenu(user, getExtraActions)

    expect(getExtraActions).toHaveBeenCalledWith(response)
    expect(menuLabels()).toEqual([
      'View/edit response details',
      'Extra action',
      'Delete this response',
      'Core action after delete',
    ])
    await user.click(screen.getByText('Extra action'))
    expect(extraAction).toHaveBeenCalled()
  })

  test('shows only the core actions without extra actions', async () => {
    const user = userEvent.setup()

    await openMenu(user, undefined)

    expect(menuLabels()).toEqual(coreLabels)
  })

  test('ignores extra entries without a label or a click handler', async () => {
    const user = userEvent.setup()

    await openMenu(user, () => [
      null,
      { label: 'No handler' },
      { onClick: jest.fn() },
    ])

    expect(menuLabels()).toEqual(coreLabels)
  })

  test('shows the core actions when the extra actions fail', async () => {
    const user = userEvent.setup()

    await openMenu(user, () => {
      throw new Error('broken plugin')
    })

    expect(menuLabels()).toEqual(coreLabels)
  })
})
