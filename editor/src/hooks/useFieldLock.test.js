import React from 'react'
import { act, renderHook, waitFor } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'

import { STATES } from 'helpers/constants/constants'

import { useFieldLock } from './useFieldLock'

const ACTIVE_DISABLED = 'Deactivate survey to edit'
const NO_PERMISSION = 'No permission.'

const permissionKey = ['appState', STATES.HAS_SURVEY_UPDATE_PERMISSION]

// Leaves the permission unset, as before PermissionsProvider loaded it
const UNSET = Symbol('unset')

/**
 * Renders the hook with the given props and survey update permission.
 * @param {Object} props The lock props passed to the hook.
 * @param {boolean|symbol} permission The stored permission, or UNSET to leave it unset.
 * @returns {Object} The renderHook result and the query client.
 */
const renderFieldLock = (props = {}, permission = true) => {
  const client = new QueryClient()
  if (permission !== UNSET) {
    client.setQueryData(permissionKey, permission)
  }
  const wrapper = ({ children }) => (
    <QueryClientProvider client={client}>{children}</QueryClientProvider>
  )

  return { ...renderHook(() => useFieldLock(props), { wrapper }), client }
}

describe('useFieldLock', () => {
  const originalT = global.t

  // The test setup stubs t() to return nothing: Use the message itself
  beforeAll(() => {
    global.t = (message) => message
  })

  afterAll(() => {
    global.t = originalT
  })

  test('leaves a field unlocked without any lock reason', () => {
    const { result } = renderFieldLock()

    expect(result.current).toMatchObject({ isDisabled: false, toolTip: '' })
  })

  test('locks a permission-bound field without survey update permission', () => {
    const { result } = renderFieldLock({ noPermissionDisabled: true }, false)

    expect(result.current).toMatchObject({
      isDisabled: true,
      toolTip: NO_PERMISSION,
    })
  })

  test('keeps a permission-bound field unlocked with survey update permission', () => {
    const { result } = renderFieldLock({ noPermissionDisabled: true }, true)

    expect(result.current).toMatchObject({ isDisabled: false, toolTip: '' })
  })

  test('keeps a field unlocked without permission when it is not permission-bound', () => {
    const { result } = renderFieldLock({}, false)

    expect(result.current).toMatchObject({ isDisabled: false, toolTip: '' })
  })

  test('locks a permission-bound field while the permission is not loaded yet', () => {
    const { result } = renderFieldLock({ noPermissionDisabled: true }, UNSET)

    expect(result.current.isDisabled).toBe(true)
  })

  test('locks a field without access even with survey update permission', () => {
    const { result } = renderFieldLock({ noAccessDisabled: true }, true)

    expect(result.current).toMatchObject({
      isDisabled: true,
      toolTip: NO_PERMISSION,
    })
  })

  // Deactivating the survey wouldn't unlock it: The permission comes first
  test('names the missing permission as the reason, also on an active survey', () => {
    const { result } = renderFieldLock(
      { activeDisabled: true, noPermissionDisabled: true },
      false
    )

    expect(result.current).toMatchObject({
      isDisabled: true,
      toolTip: NO_PERMISSION,
    })
  })

  test('names the active survey as the reason with the permission', () => {
    const { result } = renderFieldLock(
      { activeDisabled: true, noPermissionDisabled: true },
      true
    )

    expect(result.current).toMatchObject({
      isDisabled: true,
      toolTip: ACTIVE_DISABLED,
    })
  })

  test('locks a plainly disabled field without naming a reason', () => {
    const { result } = renderFieldLock({ disabled: true }, true)

    expect(result.current).toMatchObject({ isDisabled: true, toolTip: '' })
  })

  test('follows a change of the survey update permission', async () => {
    const { result, client } = renderFieldLock(
      { noPermissionDisabled: true },
      true
    )
    expect(result.current.isDisabled).toBe(false)

    act(() => {
      client.setQueryData(permissionKey, false)
    })

    // React Query notifies subscribers on the next tick
    await waitFor(() =>
      expect(result.current).toMatchObject({
        isDisabled: true,
        toolTip: NO_PERMISSION,
      })
    )
  })

  test('makes a permission-locked text field read-only, not disabled', () => {
    const { result } = renderFieldLock({ noPermissionDisabled: true }, false)

    expect(result.current.isReadOnly).toBe(true)
  })

  test('keeps a field locked on an active survey disabled, not read-only', () => {
    const { result } = renderFieldLock(
      { activeDisabled: true, noPermissionDisabled: true },
      false
    )

    expect(result.current.isDisabled).toBe(true)
    expect(result.current.isReadOnly).toBe(false)
  })

  test('is not read-only with survey update permission', () => {
    const { result } = renderFieldLock({ noPermissionDisabled: true }, true)

    expect(result.current.isReadOnly).toBe(false)
  })

  test('reports the permission lock also on an active survey', () => {
    const { result } = renderFieldLock(
      { activeDisabled: true, noPermissionDisabled: true },
      false
    )

    expect(result.current.isPermissionLocked).toBe(true)
  })

  test('reports a missing access as a permission lock', () => {
    const { result } = renderFieldLock({ noAccessDisabled: true }, true)

    expect(result.current.isPermissionLocked).toBe(true)
  })

  test('reports no permission lock with survey update permission', () => {
    const { result } = renderFieldLock(
      { activeDisabled: true, noPermissionDisabled: true },
      true
    )

    expect(result.current.isPermissionLocked).toBe(false)
  })
})
