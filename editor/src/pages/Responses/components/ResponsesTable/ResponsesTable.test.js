import 'tests/mocks'

import { render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'

import { Toast } from 'helpers'
import { getResponsesExtraColumns } from 'shared/getResponsesExtraColumns'
import { useResponseExtraActions } from 'shared/useResponseExtraActions'
import { ResponsesTable } from './ResponsesTable'

// The extension points the cloud edition overrides: CE ships them empty
jest.mock('shared/getResponsesExtraColumns', () => ({
  getResponsesExtraColumns: jest.fn(() => []),
}))
jest.mock('shared/useResponseExtraActions', () => ({
  useResponseExtraActions: jest.fn(() => []),
}))

jest.mock('helpers', () => ({
  ...jest.requireActual('helpers'),
  Toast: jest.fn(),
}))

// ResponsesTable pulls in ResponsesStatistics (via the components barrel),
// which imports recharts. recharts' d3-* dependencies ship ESM-only builds
// that Jest can't parse, so stub it out - this test never renders charts.
jest.mock('recharts', () => new Proxy({}, { get: () => () => null }))

// The user's date format preference is unknown: The fallback formats are shown
jest.mock('hooks', () => ({
  ...jest.requireActual('hooks'),
  useUserDateFormat: (fallback) => fallback,
  useUserDateFnsFormat: () => 'PP',
}))

const survey = {
  sid: 999,
  language: 'en',
  languages: ['en'],
  datestamp: false,
  questionGroups: [
    {
      questions: [
        {
          qid: 1,
          title: 'FU',
          questionThemeName: 'file_upload',
          l10ns: { en: { question: 'Upload a file' } },
        },
      ],
    },
  ],
}

const fileUploadAnswer = (files) => ({
  G01Q01: {
    key: 'G01Q01',
    qid: 1,
    sqid: null,
    actual_aid: null,
    value: JSON.stringify(files),
  },
})

const buildResponsesData = () => ({
  responses: [
    {
      id: 1,
      answers: fileUploadAnswer([
        {
          name: 'photo.png',
          size: 1200,
          title: '',
          comment: '',
          isDeleted: false,
        },
      ]),
    },
    {
      id: 2,
      answers: fileUploadAnswer([]),
    },
  ],
  surveyQuestions: { G01Q01: { qid: 1 } },
  timingFields: [],
  _meta: { pagination: { totalItems: 2 } },
})

const noop = () => {}
// Stable references: ResponsesTable resets the whole selection whenever
// `sorting`/`columnsFilters` change identity (as it would with real `useState`
// values in the parent), so tests that rerender must reuse the same arrays.
const stableSorting = []
const stableColumnsFilters = []

const renderResponsesTableElement = (responsesData) => (
  <ResponsesTable
    survey={survey}
    showFilters={false}
    sortedColumnId={null}
    sorting={stableSorting}
    setSorting={noop}
    responsesData={responsesData}
    pagination={{ pageIndex: 0, pageSize: 10 }}
    setPagination={noop}
    columnsFilters={stableColumnsFilters}
    setColumnsFilters={noop}
    hideActions={true}
  />
)

const renderResponsesTable = (responsesData = buildResponsesData()) =>
  render(renderResponsesTableElement(responsesData))

describe('ResponsesTable - bulk "Download files" action', () => {
  beforeAll(() => {
    globalThis.t = (text) => text
  })

  beforeEach(() => {
    Toast.mockClear()
    window.open = jest.fn()
  })

  test('downloads every selected response after using the header "select all" checkbox', async () => {
    const user = userEvent.setup()
    renderResponsesTable()

    // checkboxes[0] is the header "select all" checkbox; it toggles every
    // row without ever clicking an individual row cell.
    const checkboxes = screen.getAllByRole('checkbox')
    await user.click(checkboxes[0])

    await user.click(screen.getByRole('button', { name: 'Download files' }))

    expect(Toast).not.toHaveBeenCalled()
    expect(window.open).toHaveBeenCalledWith(
      expect.stringContaining('responseIds=1,2')
    )
  })

  test('shows a message when none of the selected responses have files', async () => {
    const user = userEvent.setup()
    renderResponsesTable()

    // checkboxes[2] is the row checkbox for response id 2, which has no files.
    const checkboxes = screen.getAllByRole('checkbox')
    await user.click(checkboxes[2])

    await user.click(screen.getByRole('button', { name: 'Download files' }))

    expect(window.open).not.toHaveBeenCalled()
    expect(Toast).toHaveBeenCalledWith(
      expect.objectContaining({ message: 'No files to download!' })
    )
  })

  test("reconciles a selected response's hasFiles status when responsesData changes without reselecting it", async () => {
    const user = userEvent.setup()
    const { rerender } = renderResponsesTable()

    // Select response id 1, which currently has a file.
    const checkboxes = screen.getAllByRole('checkbox')
    await user.click(checkboxes[1])

    // Its file gets removed elsewhere (e.g. an attachment delete) and the
    // table receives fresh data for the still-selected response, without any
    // selection change happening.
    const updatedResponsesData = buildResponsesData()
    updatedResponsesData.responses[0].answers = fileUploadAnswer([])
    rerender(renderResponsesTableElement(updatedResponsesData))

    await user.click(screen.getByRole('button', { name: 'Download files' }))

    expect(window.open).not.toHaveBeenCalled()
    expect(Toast).toHaveBeenCalledWith(
      expect.objectContaining({ message: 'No files to download!' })
    )
  })
})

// The responses table with its actions column, inside the react-query provider its row menus need
const renderFullTable = (props = {}) =>
  render(
    <QueryClientProvider client={new QueryClient()}>
      <ResponsesTable
        survey={survey}
        showFilters={false}
        sortedColumnId={null}
        sorting={stableSorting}
        setSorting={noop}
        responsesData={buildResponsesData()}
        pagination={{ pageIndex: 0, pageSize: 10 }}
        setPagination={noop}
        columnsFilters={stableColumnsFilters}
        setColumnsFilters={noop}
        {...props}
      />
    </QueryClientProvider>
  )

const extraColumn = {
  id: 'extraColumn',
  header: 'Extra',
  accessorFn: (row) => row.id,
  cell: ({ row }) => `Extra ${row.original.id}`,
  // Overridden by the table: Sorting and filtering run on the server, which doesn't know the column
  enableSorting: true,
  enableColumnFilter: true,
}

describe('ResponsesTable - extra columns (shared/getResponsesExtraColumns)', () => {
  beforeAll(() => {
    globalThis.t = (text) => text
  })

  beforeEach(() => {
    getResponsesExtraColumns.mockImplementation(() => [extraColumn])
  })

  afterEach(() => {
    getResponsesExtraColumns.mockReset()
    getResponsesExtraColumns.mockImplementation(() => [])
  })

  test('gets the survey and shows the extra columns after the question columns', () => {
    renderResponsesTable()

    expect(getResponsesExtraColumns).toHaveBeenCalledWith({ survey })
    const headers = screen
      .getAllByRole('columnheader')
      .map((header) => header.textContent)
    const questionIndex = headers.findIndex((text) =>
      text.includes('Upload a file')
    )
    const extraIndex = headers.findIndex((text) => text.includes('Extra'))
    expect(questionIndex).toBeGreaterThan(-1)
    expect(extraIndex).toBeGreaterThan(questionIndex)
    expect(screen.getByText('Extra 1')).toBeInTheDocument()
    expect(screen.getByText('Extra 2')).toBeInTheDocument()
  })

  test('extra columns cannot be sorted, even if the server lists them as sortable', () => {
    const responsesData = buildResponsesData()
    responsesData._meta.sortableColumns = ['extraColumn']

    renderResponsesTable(responsesData)

    const header = screen
      .getAllByRole('columnheader')
      .find((th) => th.textContent.includes('Extra'))
    expect(header).not.toHaveAttribute('aria-sort')
    expect(
      within(header).queryByRole('button', { name: /^Sort by/ })
    ).toBeNull()
  })

  test('extra columns can be neither sorted nor filtered, even if the column asks for it', () => {
    // The actions hook gets the table of each row: Read the column's state from TanStack itself
    let table
    useResponseExtraActions.mockImplementation((args) => {
      table = args.table
      return []
    })

    renderFullTable()

    const column = table.getColumn('extraColumn')
    expect(column.getCanFilter()).toBe(false)
    expect(column.getCanSort()).toBe(false)
    useResponseExtraActions.mockImplementation(() => [])
  })

  test('shows no extra columns when showExtraColumns is false, as in the overview preview', () => {
    renderFullTable({ hideActions: true, showExtraColumns: false })

    expect(screen.queryByText('Extra')).not.toBeInTheDocument()
  })
})

describe('ResponsesTable - extra response actions (shared/useResponseExtraActions)', () => {
  beforeAll(() => {
    globalThis.t = (text) => text
  })

  afterEach(() => {
    useResponseExtraActions.mockReset()
    useResponseExtraActions.mockImplementation(() => [])
  })

  test('gets the survey, the row response and the table, and shows its items right before deleting the response', async () => {
    useResponseExtraActions.mockImplementation(({ response }) => [
      { label: `Extra for ${response.id}`, onClick: () => {} },
    ])
    const user = userEvent.setup()
    renderFullTable()

    await user.click(screen.getAllByTestId('meatball-menu-button')[1])

    expect(useResponseExtraActions).toHaveBeenCalledWith(
      expect.objectContaining({
        survey,
        response: expect.objectContaining({ id: 2 }),
        table: expect.objectContaining({ getRowModel: expect.any(Function) }),
      })
    )
    const labels = screen
      .getAllByRole('button')
      .map((button) => button.textContent.trim())
      .filter((label) => label)
    const extraIndex = labels.indexOf('Extra for 2')
    expect(extraIndex).toBeGreaterThan(-1)
    expect(labels[extraIndex + 1]).toBe('Delete this response')
  })
})
