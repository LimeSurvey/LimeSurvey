// Import shared mocks
import 'tests/mocks'

import { useState } from 'react'
import { renderWithProviders } from 'tests/testUtils'
import { queryClient } from 'queryClient'
import { STATES } from 'helpers'
import { ToggleButtons } from './ToggleButtons'
import { act, fireEvent, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'

function BasicWrapper() {
  const [value, setValue] = useState(-1)
  return (
    <div data-testid="toggle-buttons-toggle-group">
      <p className="d-none" data-testid="output">
        {JSON.stringify(value)}
      </p>
      <ToggleButtons
        id="toggle-buttons"
        value={value}
        onChange={(v) => setValue(v)}
      />
    </div>
  )
}

function WithThreeOptionsWrapper() {
  const [value, setValue] = useState(-1)
  return (
    <div data-testid="toggle-buttons-toggle-group-three-options">
      <p className="d-none" data-testid="output">
        {JSON.stringify(value)}
      </p>
      <ToggleButtons
        id="toggle-buttons"
        labelText="Toggle Button With Three Options"
        value={value}
        onOffToggle={false}
        onChange={(v) => setValue(v)}
      />
    </div>
  )
}

describe('ToggleButtons', () => {
  describe('Basic (two options)', () => {
    test('Should display exactly two input fields', async () => {
      await renderWithProviders(<BasicWrapper />)
      const buttonsGroup = screen.getByTestId('toggle-buttons-toggle-group')
      const inputs = buttonsGroup.querySelectorAll('input')
      expect(inputs).toHaveLength(2)
    })

    test('Should output true when clicking on the on button', async () => {
      await renderWithProviders(<BasicWrapper />)
      const onButton = screen.getByTestId(
        'toggleButton-toggle-buttons-option-0'
      )
      const output = screen.getByTestId('output')

      await userEvent.click(onButton)
      expect(output).toHaveTextContent('true')
    })

    test('Should output false when clicking on the off button', async () => {
      await renderWithProviders(<BasicWrapper />)
      const offButton = screen.getByTestId(
        'toggleButton-toggle-buttons-option-1'
      )
      const output = screen.getByTestId('output')

      await userEvent.click(offButton)
      expect(output).toHaveTextContent('false')
    })

    test('Should output true when clicking on the on button after clicking on the off button', async () => {
      await renderWithProviders(<BasicWrapper />)
      const onButton = screen.getByTestId(
        'toggleButton-toggle-buttons-option-0'
      )
      const offButton = screen.getByTestId(
        'toggleButton-toggle-buttons-option-1'
      )
      const output = screen.getByTestId('output')

      await userEvent.click(offButton)
      expect(output).toHaveTextContent('false')

      await userEvent.click(onButton)
      expect(output).toHaveTextContent('true')
    })
  })

  describe('With three options', () => {
    test('Should display exactly three input fields', async () => {
      await renderWithProviders(<WithThreeOptionsWrapper />)
      const buttonsGroup = screen.getByTestId(
        'toggle-buttons-toggle-group-three-options'
      )
      const inputs = buttonsGroup.querySelectorAll('input')
      expect(inputs).toHaveLength(3)
    })

    test('Should output "1" when clicking on the first option', async () => {
      await renderWithProviders(<WithThreeOptionsWrapper />)
      const onButton = screen.getByTestId(
        'toggleButton-toggle-buttons-option-0'
      )
      const output = screen.getByTestId('output')

      await userEvent.click(onButton)
      expect(output).toHaveTextContent('"1"')
    })

    test('Should output "0" when clicking on the second option', async () => {
      await renderWithProviders(<WithThreeOptionsWrapper />)
      const offButton = screen.getByTestId(
        'toggleButton-toggle-buttons-option-1'
      )
      const output = screen.getByTestId('output')

      await userEvent.click(offButton)
      expect(output).toHaveTextContent('"0"')
    })
  })
})

describe('ToggleButtons with activeDisabled', () => {
  test('Should be disabled when activeDisabled is set', async () => {
    await renderWithProviders(
      <ToggleButtons id="locked" activeDisabled={true} />
    )

    expect(
      document.getElementById('toggleButton-locked-option-0')
    ).toBeDisabled()
  })

  test('Should not change when its locked option is clicked', async () => {
    const onChange = jest.fn()
    const update = jest.fn()
    // In a wrapper: The test wrapper would replace the update prop of its child
    await renderWithProviders(
      <div>
        <ToggleButtons
          id="locked-click"
          activeDisabled={true}
          onChange={onChange}
          update={update}
        />
      </div>
    )

    // The label takes the click, although its input is disabled
    fireEvent.click(screen.getByTestId('toggleButton-locked-click-option-0'))

    expect(onChange).not.toHaveBeenCalled()
    expect(update).not.toHaveBeenCalled()
  })

  // The label is the visible control: Keyboard and screen reader users must
  // not reach a locked option as a usable button
  test('Should mark the label of a locked option as disabled and take it out of the tab order', async () => {
    await renderWithProviders(
      <ToggleButtons id="locked-label" activeDisabled={true} />
    )

    const label = screen.getByTestId('toggleButton-locked-label-option-0')
    expect(label).toHaveAttribute('aria-disabled', 'true')
    expect(label).toHaveAttribute('tabindex', '-1')
    expect(
      document.getElementById('toggleButton-locked-label-option-0')
    ).toBeDisabled()
  })

  test('Should make the radio the only tab stop of an option', async () => {
    await renderWithProviders(<ToggleButtons id="one-stop" />)

    // The label is the visible button, the radio is what the keyboard reaches
    expect(
      screen.getByTestId('toggleButton-one-stop-option-0')
    ).toHaveAttribute('tabindex', '-1')
    const radio = document.getElementById('toggleButton-one-stop-option-0')
    expect(radio).toBeEnabled()
    expect(radio).not.toHaveAttribute('tabindex')
  })

  test('Should put the radios of a group without id or label into one group', async () => {
    await renderWithProviders(
      <ToggleButtons
        toggleOptions={[
          { name: 'A', value: 'a' },
          { name: 'B', value: 'b' },
        ]}
      />
    )

    const [first, second] = screen.getAllByRole('radio')
    expect(first.name).toBeTruthy()
    expect(first.name).toBe(second.name)
  })

  test('Should give the options of groups without id their own ids', async () => {
    const onFirst = jest.fn()
    const onSecond = jest.fn()
    const toggleOptions = [
      { name: 'A', value: 'a' },
      { name: 'B', value: 'b' },
    ]
    await renderWithProviders(
      <>
        <ToggleButtons
          value="a"
          onChange={onFirst}
          toggleOptions={toggleOptions}
        />
        <ToggleButtons
          value="a"
          onChange={onSecond}
          toggleOptions={toggleOptions}
        />
      </>
    )

    const radios = screen.getAllByRole('radio')
    expect(new Set(radios.map((radio) => radio.id)).size).toBe(4)

    // The label of the second group's "B" reaches its own radio
    fireEvent.click(radios[3].labels[0])
    expect(onSecond).toHaveBeenCalledWith('b')
    expect(onFirst).not.toHaveBeenCalled()
  })

  test('Should apply a click on the already selected option, once', async () => {
    const onChange = jest.fn()
    await renderWithProviders(
      <ToggleButtons
        id="selected"
        value="a"
        onChange={onChange}
        toggleOptions={[
          { name: 'A', value: 'a' },
          { name: 'B', value: 'b' },
        ]}
      />
    )

    fireEvent.click(screen.getByTestId('toggleButton-selected-option-0'))
    expect(onChange).toHaveBeenCalledTimes(1)
    expect(onChange).toHaveBeenCalledWith('a')

    onChange.mockClear()
    fireEvent.click(screen.getByTestId('toggleButton-selected-option-1'))
    expect(onChange).toHaveBeenCalledTimes(1)
    expect(onChange).toHaveBeenCalledWith('b')
  })

  test('Should change the value when the radio itself is changed', async () => {
    const onChange = jest.fn()
    await renderWithProviders(
      <ToggleButtons
        id="keyboard"
        value="a"
        onChange={onChange}
        toggleOptions={[
          { name: 'A', value: 'a' },
          { name: 'B', value: 'b' },
        ]}
      />
    )

    // What the arrow keys or the space bar do on a focused radio
    fireEvent.click(document.getElementById('toggleButton-keyboard-option-1'))
    expect(onChange).toHaveBeenCalledWith('b')
  })

  test('Should keep the label of a single disabled option apart from the others', async () => {
    await renderWithProviders(
      <ToggleButtons
        id="one-locked"
        toggleOptions={[
          { name: 'A', value: 'a', disabled: true },
          { name: 'B', value: 'b' },
        ]}
      />
    )

    const locked = screen.getByTestId('toggleButton-one-locked-option-0')
    const open = screen.getByTestId('toggleButton-one-locked-option-1')
    expect(locked).toHaveAttribute('aria-disabled', 'true')
    expect(open).toHaveAttribute('aria-disabled', 'false')
    // The radios are the tab stops: Only the locked one is out of reach
    expect(
      document.getElementById('toggleButton-one-locked-option-0')
    ).toBeDisabled()
    expect(
      document.getElementById('toggleButton-one-locked-option-1')
    ).toBeEnabled()
  })

  test('Should stay enabled without activeDisabled', async () => {
    await renderWithProviders(<ToggleButtons id="unlocked" />)

    expect(
      document.getElementById('toggleButton-unlocked-option-0')
    ).toBeEnabled()
  })
})

describe('ToggleButtons with noPermissionDisabled', () => {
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

  test('Should be disabled without survey update permission', async () => {
    await renderWithProviders(
      <ToggleButtons id="no-permission" noPermissionDisabled={true} />
    )
    setHasSurveyUpdatePermission(false)

    await waitFor(() =>
      expect(
        document.getElementById('toggleButton-no-permission-option-0')
      ).toBeDisabled()
    )
  })

  test('Should stay enabled with survey update permission', async () => {
    await renderWithProviders(
      <ToggleButtons id="permission" noPermissionDisabled={true} />
    )

    expect(
      document.getElementById('toggleButton-permission-option-0')
    ).toBeEnabled()
  })
})
