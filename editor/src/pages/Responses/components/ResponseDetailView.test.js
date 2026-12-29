import 'tests/mocks'

import { render, screen } from '@testing-library/react'

import pluginManager from 'plugins/PluginManager'
import { PLUGIN_SLOTS } from 'plugins/slots'

import { ResponseDetailView } from './ResponseDetailView'

jest.mock('plugins/PluginManager', () => ({
  __esModule: true,
  default: { getPlugin: jest.fn(), hasPlugin: jest.fn() },
}))

const rowInfo = {
  index: 0,
  original: { id: 42, meta: {} },
  getAllCells: () => [],
}

describe('ResponseDetailView', () => {
  beforeAll(() => {
    globalThis.t = (text) => text
  })

  test('renders the detail extra slot with the survey and the response', () => {
    const DetailExtra = ({ survey, response }) => (
      <p>
        Extra for survey {survey.sid}, response {response.id}
      </p>
    )
    pluginManager.getPlugin.mockImplementation((slot) =>
      slot === PLUGIN_SLOTS.RESPONSE_DETAIL_EXTRA ? DetailExtra : undefined
    )

    render(
      <ResponseDetailView
        language="en"
        survey={{ sid: 7 }}
        rowInfo={rowInfo}
        showResponseDetails={() => {}}
      />
    )

    expect(
      screen.getByText('Extra for survey 7, response 42')
    ).toBeInTheDocument()
  })
})
