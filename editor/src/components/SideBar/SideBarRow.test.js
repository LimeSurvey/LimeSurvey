import 'tests/mocks'

import { fireEvent, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { renderWithProviders } from 'tests/testUtils'
import { queryClient } from 'queryClient'
import { STATES } from 'helpers'

import { SideBarRow } from './SideBarRow'

const setCodesVisible = (isVisible) =>
  queryClient.setQueryData(
    ['appState', STATES.SHOW_QUESTION_CODES_IN_EDITOR],
    isVisible
  )

const menuItems = [{ type: 'item', label: 'Delete', onClick: () => {} }]

describe('SideBarRow', () => {
  beforeEach(() => {
    setCodesVisible(true)
  })

  afterEach(() => {
    queryClient.removeQueries({
      queryKey: ['appState', STATES.SHOW_QUESTION_CODES_IN_EDITOR],
      exact: true,
    })
  })

  test('shows the question code badge when question codes are enabled', async () => {
    await renderWithProviders(
      <SideBarRow title="Q" code="Q006" menuItems={menuItems} />
    )
    expect(await screen.findByTestId('question-code-badge')).toHaveTextContent(
      'Q006'
    )
  })

  test('hides the question code badge when question codes are disabled', async () => {
    setCodesVisible(false)
    await renderWithProviders(
      <SideBarRow title="Q" code="Q006" menuItems={menuItems} />
    )
    await screen.findByText('Q')
    expect(screen.queryByTestId('question-code-badge')).toBeNull()
  })

  test('pinned rows have no badge and no menu', async () => {
    await renderWithProviders(<SideBarRow title="Welcome" code="" isPinned />)
    await screen.findByText('Welcome')
    expect(screen.queryByTestId('question-code-badge')).toBeNull()
    expect(screen.queryByRole('button', { name: 'Question menu' })).toBeNull()
  })

  test('exposes selection through aria-current', async () => {
    await renderWithProviders(
      <SideBarRow title="Welcome" testId="row" isPinned isFocused />
    )
    const row = await screen.findByTestId('row')
    expect(row).toHaveAttribute('aria-current', 'true')
    expect(row).toHaveClass('structure-item-selected')
  })

  test('is not marked current when not selected', async () => {
    await renderWithProviders(
      <SideBarRow title="Welcome" testId="row" isPinned />
    )
    const row = await screen.findByTestId('row')
    expect(row).not.toHaveAttribute('aria-current')
  })

  test('activates on click and Enter', async () => {
    const onRowClick = jest.fn()
    await renderWithProviders(
      <SideBarRow title="End" testId="row" isPinned onRowClick={onRowClick} />
    )
    const row = await screen.findByTestId('row')
    await userEvent.click(row)
    expect(onRowClick).toHaveBeenCalledTimes(1)
    row.focus()
    await userEvent.keyboard('{Enter}')
    expect(onRowClick).toHaveBeenCalledTimes(2)
  })

  test('group arrow exposes aria-expanded and does not activate the row', async () => {
    const onRowClick = jest.fn()
    const onTitleClick = jest.fn()
    await renderWithProviders(
      <SideBarRow
        title="Group"
        isQuestionGroup
        onRowClick={onRowClick}
        onTitleClick={onTitleClick}
        menuItems={menuItems}
      />
    )
    const arrow = await screen.findByTestId('sidebar-row-toggler-button')
    expect(arrow).toHaveAttribute('aria-expanded', 'false')
    await userEvent.click(arrow)
    expect(arrow).toHaveAttribute('aria-expanded', 'true')
    expect(onRowClick).not.toHaveBeenCalled()
    expect(onTitleClick).not.toHaveBeenCalled()
  })

  test('group arrow leaves the open state to the parent when onToggle is set', async () => {
    const onToggle = jest.fn()
    await renderWithProviders(
      <SideBarRow
        title="Group"
        isQuestionGroup
        isOpen
        onToggle={onToggle}
        menuItems={menuItems}
      >
        <span>Group content</span>
      </SideBarRow>
    )
    const arrow = await screen.findByTestId('sidebar-row-toggler-button')
    expect(arrow).toHaveAttribute('aria-expanded', 'true')

    await userEvent.click(arrow)

    expect(onToggle).toHaveBeenCalledWith(false)
    expect(arrow).toHaveAttribute('aria-expanded', 'true')
    expect(screen.getByText('Group content')).toBeInTheDocument()
  })

  test('menu toggle opens the menu without activating the row', async () => {
    const onRowClick = jest.fn()
    await renderWithProviders(
      <SideBarRow
        title="Q"
        code="Q1"
        onRowClick={onRowClick}
        menuItems={menuItems}
        menuToggleId="menu-toggle"
      />
    )
    const toggle = await screen.findByRole('button', { name: 'Question menu' })
    expect(toggle).toHaveAttribute('aria-haspopup', 'menu')
    await userEvent.click(toggle)
    expect(await screen.findByText('Delete')).toBeInTheDocument()
    expect(onRowClick).not.toHaveBeenCalled()
  })

  test('non-draggable row main is keyboard focusable and activates on Enter/Space', async () => {
    const onRowClick = jest.fn()
    await renderWithProviders(
      <SideBarRow
        title="Q"
        code="Q1"
        testId="row"
        onRowClick={onRowClick}
        menuItems={menuItems}
      />
    )
    const main = (await screen.findByTestId('row')).querySelector(
      '.structure-item-main'
    )
    expect(main).toHaveAttribute('role', 'button')
    expect(main).toHaveAttribute('tabIndex', '0')
    main.focus()
    expect(main).toHaveFocus()
    await userEvent.keyboard('{Enter}')
    await userEvent.keyboard(' ')
    expect(onRowClick).toHaveBeenCalledTimes(2)
  })

  test('non-draggable group main activates onTitleClick via keyboard', async () => {
    const onTitleClick = jest.fn()
    await renderWithProviders(
      <SideBarRow
        title="Group"
        isQuestionGroup
        testId="group"
        onTitleClick={onTitleClick}
        menuItems={menuItems}
      />
    )
    const main = (await screen.findByTestId('group')).querySelector(
      '.structure-item-main'
    )
    expect(main).toHaveAttribute('role', 'button')
    main.focus()
    await userEvent.keyboard('{Enter}')
    expect(onTitleClick).toHaveBeenCalledTimes(1)
  })

  test('draggable row main keeps dragHandleProps role and tabIndex', async () => {
    await renderWithProviders(
      <SideBarRow
        title="Q"
        code="Q1"
        testId="row"
        menuItems={menuItems}
        provided={{
          dragHandleProps: {
            'role': 'link',
            'tabIndex': -1,
            'data-rbd-drag-handle-draggable-id': 'q1',
          },
        }}
      />
    )
    const main = (await screen.findByTestId('row')).querySelector(
      '.structure-item-main'
    )
    expect(main).toHaveAttribute('role', 'link')
    expect(main).toHaveAttribute('tabIndex', '-1')
    expect(main).toHaveAttribute('data-rbd-drag-handle-draggable-id', 'q1')
  })

  test('pinned row main is not a nested button', async () => {
    await renderWithProviders(
      <SideBarRow title="Welcome" testId="row" isPinned />
    )
    const main = (await screen.findByTestId('row')).querySelector(
      '.structure-item-main'
    )
    expect(main).not.toHaveAttribute('role')
    expect(main).not.toHaveAttribute('tabIndex')
  })

  test('a question with an undefined code is still a question row', async () => {
    await renderWithProviders(
      <SideBarRow
        title="Q"
        code={undefined}
        testId="row"
        menuItems={menuItems}
      />
    )
    const row = await screen.findByTestId('row')
    expect(row).toHaveClass('structure-item-question')
    expect(row).not.toHaveAttribute('role')
  })

  test('rows stay keyboard-reachable when dragging is disabled', async () => {
    const onRowClick = jest.fn()
    await renderWithProviders(
      <SideBarRow
        title="Q"
        code="Q1"
        provided={{ dragHandleProps: null }}
        onRowClick={onRowClick}
      />
    )
    const main = document.querySelector('.structure-item-main')
    expect(main).toHaveAttribute('tabindex', '0')
    expect(main).toHaveStyle({ cursor: 'pointer' })
    main.focus()
    await userEvent.keyboard('{Enter}')
    expect(onRowClick).toHaveBeenCalledTimes(1)
  })

  test('the group test id sits on the row element', async () => {
    await renderWithProviders(
      <SideBarRow title="Group" isQuestionGroup testId="group-row" />
    )
    expect(await screen.findByTestId('group-row')).toHaveClass(
      'structure-item-group'
    )
  })

  test('opening a menu on another row closes the first one', async () => {
    await renderWithProviders(
      <>
        <SideBarRow title="A" code="A1" menuItems={menuItems} />
        <SideBarRow
          title="B"
          code="B1"
          menuItems={[{ type: 'item', label: 'Other', onClick: () => {} }]}
        />
      </>
    )
    const [a, b] = await screen.findAllByRole('button', {
      name: 'Question menu',
    })
    await userEvent.click(a)
    expect(a).toHaveAttribute('aria-expanded', 'true')
    await userEvent.click(b)
    expect(b).toHaveAttribute('aria-expanded', 'true')
    expect(a).toHaveAttribute('aria-expanded', 'false')
  })

  test('opens the question context menu on right click and closes it on an outside click', async () => {
    await renderWithProviders(
      <SideBarRow title="Q" code="Q006" testId="row" menuItems={menuItems} />
    )
    const row = await screen.findByTestId('row')
    expect(screen.queryByText('Copy question code')).toBeNull()

    fireEvent.contextMenu(row, { clientX: 10, clientY: 10 })
    expect(screen.getByText('Copy question code').closest('menu')).toHaveClass(
      'active'
    )

    await userEvent.click(document.body)
    expect(screen.queryByText('Copy question code')).toBeNull()
  })
})
