import { render, screen } from '@testing-library/react'

import pluginManager from 'plugins/PluginManager'
import { PLUGIN_SLOTS } from 'plugins/slots'

import { TableCell } from './TableCell'

jest.mock('plugins/PluginManager', () => ({
  __esModule: true,
  default: { getPlugin: jest.fn() },
}))

/**
 * A plugin cell component that shows the first value, so the test can find it.
 * @param {Object} props
 * @param {{value: string}[]} props.values The values of the cell
 */
const PluginCell = ({ values }) => <span>Plugin cell: {values[0].value}</span>

/**
 * Returns a table cell with the given values, as the responses table passes it.
 * @param {Object[]} values The values of the cell (see generateData)
 * @returns {Object} The cell
 */
const createCell = (values) => ({
  getContext: () => ({ getValue: () => values }),
  column: { id: 'Q1', columnDef: {} },
})

describe('TableCell', () => {
  beforeEach(() => {
    global.t = (text) => text
    pluginManager.getPlugin.mockImplementation((slot) =>
      slot === PLUGIN_SLOTS.QUESTION_TYPES
        ? {
            demo_signature: { view: () => null, cell: PluginCell },
            demo_text: { view: () => null },
            longfreetext: { cell: PluginCell },
          }
        : undefined
    )
  })

  afterEach(() => {
    pluginManager.getPlugin.mockReset()
  })

  test('shows the answers of a plugin question type with its cell component', () => {
    render(
      <TableCell
        cell={createCell([{ value: 'data:image/png;base64,AAAA', key: 'Q1' }])}
        question={{ questionThemeName: 'demo_signature' }}
      />
    )

    expect(
      screen.getByText('Plugin cell: data:image/png;base64,AAAA')
    ).toBeInTheDocument()
  })

  test('shows the answers as text for a plugin question type without cell component', () => {
    render(
      <TableCell
        cell={createCell([{ value: 'A text answer', key: 'Q1' }])}
        question={{ questionThemeName: 'demo_text' }}
      />
    )

    expect(screen.getByText('A text answer')).toBeInTheDocument()
    expect(screen.queryByText(/Plugin cell/)).not.toBeInTheDocument()
  })

  test("doesn't let a plugin replace the cell of a core question theme", () => {
    render(
      <TableCell
        cell={createCell([{ value: 'A long text answer', key: 'Q1' }])}
        question={{ questionThemeName: 'longfreetext' }}
      />
    )

    expect(screen.getByText('A long text answer')).toBeInTheDocument()
    expect(screen.queryByText(/Plugin cell/)).not.toBeInTheDocument()
  })
})
