// Import shared mocks
import 'tests/mocks'

import { useState } from 'react'
import { fireEvent, screen, within } from '@testing-library/react'

import { renderWithProviders, setAppState } from 'tests/testUtils'
import { STATES } from 'helpers'

import { SurveyCodeForm } from './SurveyCodeForm'
import { SurveyTitleSelector } from './SurveyTitleSelector'

const makeSurvey = (sid, code = '') => ({
  sid,
  code,
  languageSettings: { en: { sid, language: 'en', title: `Survey ${sid}` } },
})

const selectorProps = {
  surveyList: [],
  activeLanguage: 'en',
  onSurveyTitleChange: () => {},
  handleSurveySwitch: () => {},
  getError: () => undefined,
  canEditSurveyCode: true,
  showCode: true,
}

// The test wrapper passes its own `survey` to the rendered element, so render through this
const SelectorHarness = ({ selector }) => (
  <SurveyTitleSelector
    surveyId={1}
    survey={makeSurvey(1)}
    onSurveyCodeSave={jest.fn()}
    {...selectorProps}
    {...selector}
  />
)
const renderSelector = (props = {}) =>
  renderWithProviders(<SelectorHarness selector={props} />)

const getAddButton = () =>
  screen.getByRole('button', { name: 'Add internal title' })
const queryForm = () => screen.queryByRole('region', { name: 'Internal title' })
const getInput = () => document.getElementById('internal-title-input')

describe('SurveyTitleSelector internal title', () => {
  test('The add button has an accessible name and opens the form by click, e.g. from the keyboard', async () => {
    await renderSelector()

    expect(queryForm()).not.toBeInTheDocument()
    // Enter and Space on a button fire a click, not a mousedown
    fireEvent.click(getAddButton())
    expect(queryForm()).toBeInTheDocument()
  })

  test('The add button is out of reach when it cannot be used', async () => {
    await renderSelector({ showCode: false })
    expect(getAddButton()).toBeDisabled()
  })

  test('The add button is out of reach without the edit right', async () => {
    await renderSelector({ canEditSurveyCode: false })
    expect(getAddButton()).toBeDisabled()
  })

  test('The badge opens the form with the keyboard', async () => {
    await renderSelector({ survey: makeSurvey(1, 'ACME') })

    const badge = screen.getByRole('button', {
      name: 'Internal title: ACME',
    })
    expect(badge).toHaveAttribute('tabindex', '0')
    fireEvent.keyDown(badge, { key: 'Enter' })

    expect(queryForm()).toBeInTheDocument()
    expect(getInput()).toHaveValue('ACME')
  })

  test('The badge cannot be focused or used without the edit right', async () => {
    await renderSelector({
      survey: makeSurvey(1, 'ACME'),
      canEditSurveyCode: false,
    })

    const badge = screen.getByRole('button', {
      name: 'Internal title: ACME',
    })
    expect(badge).toHaveAttribute('aria-disabled', 'true')
    expect(badge).not.toHaveAttribute('tabindex')
    fireEvent.keyDown(badge, { key: 'Enter' })
    fireEvent.click(badge)
    expect(queryForm()).not.toBeInTheDocument()
  })

  test('Closes the form when switching to another survey', async () => {
    const onSurveyCodeSave = jest.fn()
    const Harness = () => {
      const [surveyId, setSurveyId] = useState(1)
      return (
        <>
          <button type="button" onClick={() => setSurveyId(2)}>
            Switch survey
          </button>
          <SurveyTitleSelector
            {...selectorProps}
            surveyId={surveyId}
            survey={makeSurvey(surveyId)}
            onSurveyCodeSave={onSurveyCodeSave}
          />
        </>
      )
    }
    await renderWithProviders(<Harness />)

    fireEvent.click(getAddButton())
    fireEvent.change(getInput(), {
      target: { value: 'Draft for survey 1' },
    })
    fireEvent.click(screen.getByText('Switch survey'))

    expect(queryForm()).not.toBeInTheDocument()
    expect(onSurveyCodeSave).not.toHaveBeenCalled()
  })
})

// The title is survey text, the internal title a survey setting: A user may
// have only the settings permission
describe('SurveyTitleSelector internal title without the texts permission', () => {
  afterEach(() => setAppState(STATES.HAS_SURVEY_LOCALE_UPDATE_PERMISSION, true))

  // The read-only title can't be focused, which shows the add button otherwise
  test('The add button is shown and opens the form by mouse while there is no code', async () => {
    await renderSelector()
    await setAppState(STATES.HAS_SURVEY_LOCALE_UPDATE_PERMISSION, false)

    expect(getAddButton()).not.toHaveClass('opacity-0')
    fireEvent.mouseDown(getAddButton())
    expect(queryForm()).toBeInTheDocument()
  })

  test('The add button stays hidden once there is a code: The badge opens it', async () => {
    await renderSelector({ survey: makeSurvey(1, 'ACME') })
    await setAppState(STATES.HAS_SURVEY_LOCALE_UPDATE_PERMISSION, false)

    expect(getAddButton()).toHaveClass('opacity-0')
  })

  test('The add button stays hidden without the settings permission', async () => {
    await renderSelector({ canEditSurveyCode: false })
    await setAppState(STATES.HAS_SURVEY_LOCALE_UPDATE_PERMISSION, false)

    expect(getAddButton()).toHaveClass('opacity-0')
  })
})

describe('SurveyCodeForm', () => {
  test('Enter saves the trimmed value, but not while an IME candidate is confirmed', async () => {
    const onSave = jest.fn()
    await renderWithProviders(
      <SurveyCodeForm isNew onSave={onSave} onCancel={() => {}} />
    )

    const input = getInput()
    fireEvent.change(input, { target: { value: ' 調査 ' } })

    fireEvent.keyDown(input, { key: 'Enter', isComposing: true })
    expect(onSave).not.toHaveBeenCalled()

    fireEvent.keyDown(input, { key: 'Enter' })
    expect(onSave).toHaveBeenCalledWith('調査')
  })
})

describe('SurveyTitleSelector survey menu', () => {
  const surveyList = [makeSurvey(1), makeSurvey(2)]
  const getMenuEntry = (name) =>
    within(document.querySelector('.survey-switch-menu')).getByRole('button', {
      name,
    })

  test('The chevron opens the list of surveys with the current one marked', async () => {
    await renderSelector({ surveyList })

    fireEvent.click(screen.getByRole('button', { name: 'Surveys' }))

    expect(getMenuEntry('Survey 1')).toHaveAttribute('aria-current', 'page')
    expect(getMenuEntry('Survey 2')).toBeVisible()
  })

  test('Choosing a survey switches to it', async () => {
    const handleSurveySwitch = jest.fn()
    await renderSelector({ surveyList, handleSurveySwitch })

    fireEvent.click(screen.getByRole('button', { name: 'Surveys' }))
    fireEvent.click(getMenuEntry('Survey 2'))

    expect(handleSurveySwitch).toHaveBeenCalledWith('2')
  })
})
