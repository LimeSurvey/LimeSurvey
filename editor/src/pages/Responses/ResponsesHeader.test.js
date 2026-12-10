import 'tests/mocks'

import { render, screen } from '@testing-library/react'
import { MemoryRouter, Route, Routes } from 'react-router-dom'

import { ResponsesHeader } from './ResponsesHeader'
import { TAB_KEYS } from './utils'

const renderHeader = (survey) =>
  render(
    <MemoryRouter initialEntries={['/responses/1/results/statistics']}>
      <Routes>
        <Route
          path="/responses/:surveyId/:panel?/:menu?"
          element={
            <ResponsesHeader tabKey={TAB_KEYS.STATISTICS} survey={survey} />
          }
        />
      </Routes>
    </MemoryRouter>
  )

describe('ResponsesHeader', () => {
  beforeAll(() => {
    globalThis.t = (text) => text
  })

  test('offers the time frame next to the filter', () => {
    renderHeader({ datestamp: true })

    expect(screen.getByRole('button', { name: 'All time' })).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Filter' })).toBeInTheDocument()
  })

  test('hides the time frame when the survey has no date stamps', () => {
    renderHeader({ datestamp: false })

    expect(
      screen.queryByRole('button', { name: 'All time' })
    ).not.toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Filter' })).toBeInTheDocument()
  })
})
