import { useState } from 'react'
import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'

import 'tests/mocks'
import { renderWithProviders, setAppState } from 'tests/testUtils'
import { STATES } from 'helpers'
import { Input } from 'components/UIComponents'

import { Setting } from './Setting'
import { getOtherAttributes } from './attributes/getOtherAttributes'
import { getGeneralAttributes } from './attributes/getGeneralAttributes'

const SettingWithState = ({ attributes }) => {
  const [question, setQuestion] = useState({
    qid: 1,
    type: '|',
    attributes,
  })
  const otherAttributes = getOtherAttributes()

  return (
    <Setting
      question={question}
      handleUpdate={(value) =>
        setQuestion((current) => ({
          ...current,
          attributes: { ...current.attributes, ...value },
        }))
      }
      title="Simple"
      simpleSettings
      attributes={[
        otherAttributes.MIN_NUMBER_FILES,
        otherAttributes.MAX_NUMBER_FILES,
        otherAttributes.ALLOWED_FILE_TYPES,
        otherAttributes.MAXIMUM_FILE_SIZE_ALLOWED,
      ]}
    />
  )
}

const DependentSettingWithState = ({ onDependsToggle }) => {
  const [question, setQuestion] = useState({
    qid: 1,
    type: '|',
    attributes: {
      controller: { '': 'x' },
      dependent: { '': 'kept' },
    },
  })

  return (
    <Setting
      question={question}
      handleUpdate={(value) =>
        setQuestion((current) => ({
          ...current,
          attributes: { ...current.attributes, ...value },
        }))
      }
      title="Simple"
      simpleSettings
      attributes={[
        {
          component: Input,
          attributePath: 'attributes.controller',
          props: { dataTestId: 'controller' },
        },
        {
          component: Input,
          attributePath: 'attributes.dependent',
          props: { dataTestId: 'dependent' },
          dependsOn: { attributePath: 'attributes.controller', value: 'x' },
          onDependsToggle,
        },
      ]}
    />
  )
}

describe('Setting dependent attributes', () => {
  const toggleController = async () => {
    const controller = screen.getByTestId('controller')
    await userEvent.clear(controller)
    expect(screen.queryByTestId('dependent')).toBeNull()
    await userEvent.type(controller, 'x')
  }

  test('resets the dependent value when its condition becomes false', async () => {
    await renderWithProviders(
      <DependentSettingWithState onDependsToggle={{ onFalse: '' }} />
    )

    await toggleController()

    expect(screen.getByTestId('dependent').value).toBe('')
  })

  test('keeps the dependent value when keepValue is enabled', async () => {
    await renderWithProviders(
      <DependentSettingWithState
        onDependsToggle={{ onFalse: '', keepValue: true }}
      />
    )

    await toggleController()

    expect(screen.getByTestId('dependent').value).toBe('kept')
  })
})

describe('Setting input default values', () => {
  test('shows the default values when the attributes are not set', async () => {
    await renderWithProviders(<SettingWithState attributes={{}} />)

    expect(screen.getByTestId('min-number-of-files').value).toBe('0')
    expect(screen.getByTestId('max-number-of-files').value).toBe('1')
    expect(screen.getByTestId('maximum-file-size-allowed').value).toBe('10240')
    expect(screen.getByTestId('allowed-file-types').value).toBe(
      'png, gif, doc, odt, jpg, jpeg, pdf, heic'
    )
  })

  test('shows the stored values instead of the default values', async () => {
    await renderWithProviders(
      <SettingWithState
        attributes={{
          min_num_of_files: { '': '2' },
          max_num_of_files: { '': '5' },
          max_filesize: { '': '2048' },
          allowed_filetypes: { '': 'pdf' },
        }}
      />
    )

    expect(screen.getByTestId('min-number-of-files').value).toBe('2')
    expect(screen.getByTestId('max-number-of-files').value).toBe('5')
    expect(screen.getByTestId('maximum-file-size-allowed').value).toBe('2048')
    expect(screen.getByTestId('allowed-file-types').value).toBe('pdf')
  })

  test('keeps an emptied field empty and allows changing the value', async () => {
    await renderWithProviders(<SettingWithState attributes={{}} />)
    const input = screen.getByTestId('max-number-of-files')

    await userEvent.clear(input)
    expect(input.value).toBe('')

    await userEvent.type(input, '7')
    expect(input.value).toBe('7')
  })
})

const DerivedToggleWithState = ({ attributes }) => {
  const [question, setQuestion] = useState({ qid: 1, type: 'L', attributes })

  return (
    <Setting
      question={question}
      handleUpdate={(value) =>
        setQuestion((current) => ({
          ...current,
          attributes: { ...current.attributes, ...value },
        }))
      }
      title="Timer"
      simpleSettings
      attributes={[
        {
          component: Input,
          attributePath: 'attributes.use_warning',
          props: { dataTestId: 'use-warning', defaultValue: '0' },
          valueWhenDependentsSet: {
            value: '1',
            paths: ['attributes.warning'],
          },
        },
        {
          component: Input,
          attributePath: 'attributes.warning',
          props: { dataTestId: 'warning' },
          dependsOn: { attributePath: 'attributes.use_warning', value: '1' },
          onDependsToggle: { onFalse: '' },
        },
      ]}
    />
  )
}

describe('Setting toggle derived from its dependents', () => {
  test('is on when a dependent has a value but the toggle is not stored', async () => {
    await renderWithProviders(
      <DerivedToggleWithState attributes={{ warning: { '': '10' } }} />
    )

    expect(screen.getByTestId('use-warning').value).toBe('1')
    expect(screen.getByTestId('warning').value).toBe('10')
  })

  test('shows its default when no dependent has a value', async () => {
    await renderWithProviders(<DerivedToggleWithState attributes={{}} />)

    expect(screen.getByTestId('use-warning').value).toBe('0')
    expect(screen.queryByTestId('warning')).toBeNull()
  })

  test('uses the stored toggle value over the derived one', async () => {
    await renderWithProviders(
      <DerivedToggleWithState
        attributes={{ use_warning: { '': '0' }, warning: { '': '10' } }}
      />
    )

    expect(screen.getByTestId('use-warning').value).toBe('0')
    expect(screen.queryByTestId('warning')).toBeNull()
  })

  test('stays on while its only value is cleared and retyped', async () => {
    await renderWithProviders(
      <DerivedToggleWithState attributes={{ warning: { '': '10' } }} />
    )
    const warning = screen.getByTestId('warning')

    await userEvent.clear(warning)
    expect(screen.getByTestId('use-warning').value).toBe('1')

    await userEvent.type(screen.getByTestId('warning'), '15')
    expect(screen.getByTestId('warning').value).toBe('15')
  })
})

describe('Setting default values actions', () => {
  const renderDefaultValuesActions = () =>
    renderWithProviders(
      <Setting
        question={{ qid: 1, type: 'T', attributes: {} }}
        handleUpdate={() => {}}
        title="General"
        simpleSettings
        attributes={[getGeneralAttributes().SAVE_AS_DEFAULT]}
      />
    )

  beforeEach(async () => {
    await setAppState(STATES.IS_SURVEY_ACTIVE, false)
  })

  afterEach(async () => {
    await setAppState(STATES.HAS_SURVEY_UPDATE_PERMISSION, true)
  })

  test('hides the actions without survey update permission', async () => {
    await setAppState(STATES.HAS_SURVEY_UPDATE_PERMISSION, true)
    await renderDefaultValuesActions()

    expect(
      screen.getByRole('button', { name: 'Save as default values' })
    ).toBeEnabled()

    await setAppState(STATES.HAS_SURVEY_UPDATE_PERMISSION, false)

    expect(
      screen.queryByRole('button', { name: 'Save as default values' })
    ).toBeNull()
  })
})

describe('Setting lock tooltip', () => {
  afterEach(async () => {
    await setAppState(STATES.IS_SURVEY_ACTIVE, false)
  })

  test('shows one tooltip for a field locked on an active survey', async () => {
    await renderWithProviders(
      <Setting
        question={{ qid: 1, type: 'T', attributes: {} }}
        handleUpdate={() => {}}
        title="General"
        simpleSettings
        attributes={[
          {
            component: Input,
            attributePath: 'attributes.locked',
            disableWhenActive: true,
            props: { dataTestId: 'locked' },
          },
        ]}
      />
    )
    await setAppState(STATES.IS_SURVEY_ACTIVE, true)

    await userEvent.hover(screen.getByTestId('locked'))

    expect(
      await screen.findAllByText('Deactivate survey to edit')
    ).toHaveLength(1)
  })

  test.each([
    [false, 1],
    [true, 0],
  ])(
    'locks the theme on an active survey unless another theme can be chosen (can switch: %s)',
    async (canSwitchQuestionTheme, lockTipCount) => {
      await renderWithProviders(
        <Setting
          question={{
            qid: 1,
            type: 'L',
            questionThemeName: 'bootstrap_buttons',
            attributes: {},
          }}
          handleUpdate={() => {}}
          title="General"
          simpleSettings
          canSwitchQuestionTheme={canSwitchQuestionTheme}
          attributes={[
            {
              component: Input,
              attributePath: 'questionThemeName',
              props: { dataTestId: 'question-theme' },
            },
          ]}
        />
      )
      await setAppState(STATES.IS_SURVEY_ACTIVE, true)

      await userEvent.hover(screen.getByTestId('question-theme'))

      if (lockTipCount) {
        expect(
          await screen.findAllByText('Deactivate survey to edit')
        ).toHaveLength(lockTipCount)
      } else {
        expect(screen.queryByText('Deactivate survey to edit')).toBeNull()
      }
    }
  )

  test('explains why an action of an unsaved question is disabled', async () => {
    await setAppState(STATES.IS_SURVEY_ACTIVE, false)
    await setAppState(STATES.HAS_SURVEY_UPDATE_PERMISSION, true)
    await renderWithProviders(
      <Setting
        question={{ qid: 'temp__1', type: 'T', attributes: {} }}
        handleUpdate={() => {}}
        title="General"
        simpleSettings
        attributes={[getGeneralAttributes().SAVE_AS_DEFAULT]}
      />
    )

    await userEvent.hover(
      screen.getByRole('button', { name: 'Save as default values' })
    )

    expect(
      await screen.findByText('Available once the question is saved.')
    ).toBeInTheDocument()
    expect(screen.queryByText('Deactivate survey to edit')).toBeNull()
  })
})
