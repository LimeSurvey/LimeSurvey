// Import shared mocks
import { act, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'

import 'tests/mocks'
import { renderWithProviders } from 'tests/testUtils'
import { queryClient } from 'queryClient'
import { STATES } from 'helpers'

import { Input } from './Input'

describe('Input', () => {
  let input

  beforeEach(async () => {
    await renderWithProviders(
      <Input
        dataTestId={'input-test'}
        placeholder="Enter your name"
        labelText={'Name'}
        onChange={() => {}}
      />
    )

    input = screen.getByTestId('input-test')
  })

  afterEach(() => {
    input.remove()
  })

  test('Should have the value "random text 123"', async () => {
    await userEvent.type(input, 'random text 123')
    expect(input.value).toBe('random text 123')
  })

  test('Should be able to clear the text', async () => {
    await userEvent.type(input, 'random text')
    await userEvent.clear(input)
    expect(input.value).toBe('')
  })
})

describe('Input Number', () => {
  let input

  beforeEach(async () => {
    await renderWithProviders(
      <Input
        dataTestId={'numeric-input'}
        placeholder="Enter your name"
        labelText={'Name'}
        type="number"
        onChange={() => {}}
      />
    )

    input = screen.getByTestId('numeric-input')
  })

  afterEach(() => {
    input.remove()
  })

  test('Should have the value "64"', async () => {
    await userEvent.type(input, '64')
    expect(input.value).toBe('64')
  })

  test('Should be able to clear the text', async () => {
    await userEvent.type(input, '64')
    await userEvent.clear(input)
    expect(input.value).toBe('')
  })
})

describe('NumericInputWithMinAndMaxValues', () => {
  let input

  beforeEach(async () => {
    await renderWithProviders(
      <Input
        placeholder="Enter a number of stars"
        labelText={'Numeric Input'}
        dataTestId={'numeric-input'}
        type="number"
        max={5}
        min={2}
        allowEmpty={true}
      />
    )

    input = screen.getByTestId('numeric-input')
  })

  afterEach(() => {
    input.remove()
  })

  test('Should have the min value if you entered a number less than min', async () => {
    await userEvent.type(input, '1')
    expect(input.value).toBe('2')
  })

  test('Should have the numbers "4" after typing "r4ndom"', async () => {
    await userEvent.type(input, 'random4')
    expect(input.value).toBe('4')
  })
})

describe('Input with defaultValue', () => {
  test('Should display defaultValue when value is omitted', async () => {
    await renderWithProviders(
      <Input
        dataTestId={'default-value-input'}
        defaultValue="foo"
        onChange={() => {}}
      />
    )

    const input = screen.getByTestId('default-value-input')
    expect(input.value).toBe('foo')
    input.remove()
  })
})

describe('Input with activeDisabled', () => {
  test('Should be disabled when activeDisabled is set', async () => {
    await renderWithProviders(
      <Input dataTestId={'active-disabled-input'} activeDisabled={true} />
    )

    expect(screen.getByTestId('active-disabled-input')).toBeDisabled()
  })

  test('Should stay enabled without activeDisabled', async () => {
    await renderWithProviders(<Input dataTestId={'plain-input'} />)

    expect(screen.getByTestId('plain-input')).toBeEnabled()
  })
})

describe('Input with noPermissionDisabled', () => {
  const setHasSurveyUpdatePermission = (value) => {
    act(() => {
      queryClient.setQueryData(
        ['appState', STATES.HAS_SURVEY_UPDATE_PERMISSION],
        value
      )
    })
  }

  afterEach(() => {
    setHasSurveyUpdatePermission(true)
  })

  test('Should be read-only, not disabled, without survey update permission', async () => {
    await renderWithProviders(
      <Input dataTestId={'no-permission-input'} noPermissionDisabled={true} />
    )
    setHasSurveyUpdatePermission(false)

    // Read-only keeps the text selectable, so it can be copied
    await waitFor(() =>
      expect(screen.getByTestId('no-permission-input')).toHaveAttribute(
        'readonly'
      )
    )
    expect(screen.getByTestId('no-permission-input')).toBeEnabled()
    // Styled as locked, though it isn't disabled
    expect(screen.getByTestId('no-permission-input')).toHaveClass(
      'permission-locked'
    )
  })

  test.each(['checkbox', 'range'])(
    'Should disable a %s input without survey update permission: Browsers ignore read-only on it',
    async (type) => {
      await renderWithProviders(
        <Input
          dataTestId={`no-permission-${type}`}
          type={type}
          noPermissionDisabled={true}
        />
      )
      setHasSurveyUpdatePermission(false)

      await waitFor(() =>
        expect(screen.getByTestId(`no-permission-${type}`)).toBeDisabled()
      )
    }
  )

  test('Should stay disabled on an active survey without survey update permission', async () => {
    await renderWithProviders(
      <Input
        dataTestId={'active-no-permission-input'}
        activeDisabled={true}
        noPermissionDisabled={true}
      />
    )
    setHasSurveyUpdatePermission(false)

    await waitFor(() =>
      expect(screen.getByTestId('active-no-permission-input')).toBeDisabled()
    )
  })

  test('Should stay enabled with survey update permission', async () => {
    await renderWithProviders(
      <Input dataTestId={'permission-input'} noPermissionDisabled={true} />
    )

    expect(screen.getByTestId('permission-input')).toBeEnabled()
    expect(screen.getByTestId('permission-input')).not.toHaveClass(
      'permission-locked'
    )
  })
})

describe('Input with readOnly', () => {
  // E.g. a value that is only shown, but should stay selectable to copy it
  test('Should be read-only, not disabled', async () => {
    await renderWithProviders(
      <Input dataTestId={'read-only-input'} readOnly={true} />
    )

    expect(screen.getByTestId('read-only-input')).toHaveAttribute('readonly')
    expect(screen.getByTestId('read-only-input')).toBeEnabled()
    // Only shown, not locked: It keeps the normal look
    expect(screen.getByTestId('read-only-input')).not.toHaveClass(
      'permission-locked'
    )
  })

  test('Should stay disabled on an active survey', async () => {
    await renderWithProviders(
      <Input
        dataTestId={'active-read-only-input'}
        readOnly={true}
        activeDisabled={true}
      />
    )

    expect(screen.getByTestId('active-read-only-input')).toBeDisabled()
  })
})
