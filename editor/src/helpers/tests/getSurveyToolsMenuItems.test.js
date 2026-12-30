import { getSurveyToolsMenuItems } from '../getSurveyToolsMenuItems'

global.t = (message) => message

const getLabels = (items) => items.map((item) => item.label)

const getExportLabels = (items) =>
  getLabels(items.find((item) => item.label === 'Export')?.submenu ?? [])

const getItems = (effective, isSurveyActive = true) =>
  getSurveyToolsMenuItems({
    surveyId: 123,
    isSurveyActive,
    effective,
    onImport: jest.fn(),
    onShowSurveyLogic: jest.fn(),
  })

describe('getSurveyToolsMenuItems', () => {
  test('offers every export, the import and the survey logic overview with all permissions', () => {
    const items = getItems({
      surveyExport: true,
      surveyArchiveExport: true,
      surveyCreate: true,
    })

    expect(getLabels(items)).toEqual([
      'Export',
      'Import',
      'Survey logic overview',
    ])
    expect(getExportLabels(items)).toEqual([
      'Survey structure (.lss)',
      'Survey archive',
      'queXML format (.xml)',
      'Tab-separated-values format (.txt)',
      'Printable survey (.html)',
      'Printable survey',
    ])
  })

  test('offers only the printable survey and the survey logic overview to a read-only user', () => {
    const items = getItems({})

    expect(getLabels(items)).toEqual(['Export', 'Survey logic overview'])
    expect(getExportLabels(items)).toEqual(['Printable survey'])
  })

  // As the classic printable survey page, which needs the survey content
  // read permission
  test('hides the printable survey without the survey content read permission', () => {
    const items = getItems({
      surveyPermissions: { surveysettings: { read: true } },
    })

    expect(getLabels(items)).toEqual([])
  })

  test('offers the printable survey with the survey content read permission', () => {
    const items = getItems({
      surveyPermissions: { surveycontent: { read: true } },
    })

    expect(getExportLabels(items)).toEqual(['Printable survey'])
  })

  // As the classic survey logic overview page, which needs the survey content
  // read permission
  test('hides the survey logic overview without the survey content read permission', () => {
    const items = getItems({
      surveyCreate: true,
      surveyPermissions: {
        surveysettings: { read: true },
        surveycontent: { read: false },
      },
    })

    expect(getLabels(items)).toEqual(['Import'])
  })

  test('offers the survey logic overview with the survey content read permission', () => {
    const items = getItems({
      surveyPermissions: { surveycontent: { read: true } },
    })

    expect(getLabels(items)).toContain('Survey logic overview')
  })

  test('hides the survey archive without the archive export permission', () => {
    const items = getItems({ surveyExport: true })

    expect(getExportLabels(items)).not.toContain('Survey archive')
    expect(getExportLabels(items)).toContain('Survey structure (.lss)')
  })

  test('disables the survey archive of an inactive survey', () => {
    const items = getItems(
      { surveyExport: true, surveyArchiveExport: true },
      false
    )
    const archive = items
      .find((item) => item.label === 'Export')
      .submenu.find((item) => item.label === 'Survey archive')

    expect(archive.disabled.state).toBe(true)
  })

  test('hides the import without the survey create permission', () => {
    expect(getLabels(getItems({ surveyExport: true }))).not.toContain('Import')
  })

  test('links each export to its export action of the survey', () => {
    const items = getItems({
      surveyExport: true,
      surveyArchiveExport: true,
      surveyCreate: true,
    })
    const urls = Object.fromEntries(
      items
        .find((item) => item.label === 'Export')
        .submenu.map((item) => [item.label, item.url])
    )

    expect(urls['Survey structure (.lss)']).toMatch(
      /\/admin\/export\/sa\/survey\/action\/exportstructurexml\/surveyid\/123$/
    )
    expect(urls['Survey archive']).toMatch(
      /\/admin\/export\/sa\/survey\/action\/exportarchive\/surveyid\/123$/
    )
    expect(urls['queXML format (.xml)']).toMatch(
      /\/admin\/export\/sa\/survey\/action\/exportstructurequexml\/surveyid\/123$/
    )
    expect(urls['Tab-separated-values format (.txt)']).toMatch(
      /\/admin\/export\/sa\/survey\/action\/exportstructuretsv\/surveyid\/123$/
    )
    expect(urls['Printable survey (.html)']).toMatch(
      /\/admin\/export\/sa\/survey\/action\/exportprintables\/surveyid\/123$/
    )
    expect(urls['Printable survey']).toMatch(
      /\/admin\/printablesurvey\/sa\/index\/surveyid\/123$/
    )
  })

  test('opens the survey import from the Import entry', () => {
    const onImport = jest.fn()
    const items = getSurveyToolsMenuItems({
      surveyId: 123,
      isSurveyActive: true,
      effective: { surveyCreate: true },
      onImport,
    })

    items.find((item) => item.label === 'Import').onClick()

    expect(onImport).toHaveBeenCalledTimes(1)
  })

  test('opens the survey logic overview from its entry', () => {
    const onShowSurveyLogic = jest.fn()
    const items = getSurveyToolsMenuItems({
      surveyId: 123,
      isSurveyActive: true,
      effective: { surveyPermissions: { surveycontent: { read: true } } },
      onImport: jest.fn(),
      onShowSurveyLogic,
    })

    items.find((item) => item.label === 'Survey logic overview').onClick()

    expect(onShowSurveyLogic).toHaveBeenCalledTimes(1)
  })

  test('offers only the printable survey and the survey logic overview while the permissions are not loaded', () => {
    const items = getSurveyToolsMenuItems({
      surveyId: 123,
      isSurveyActive: true,
      effective: undefined,
      onImport: jest.fn(),
      onShowSurveyLogic: jest.fn(),
    })

    expect(getLabels(items)).toEqual(['Export', 'Survey logic overview'])
    expect(getExportLabels(items)).toEqual(['Printable survey'])
  })

  test('enables the survey archive of an active survey', () => {
    const archive = getItems({ surveyExport: true, surveyArchiveExport: true })
      .find((item) => item.label === 'Export')
      .submenu.find((item) => item.label === 'Survey archive')

    expect(archive.disabled.state).toBe(false)
  })
})
