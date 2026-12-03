import pluginManager from 'plugins/PluginManager'

import { getPluginQuestionStarter } from './getPluginQuestionStarter'

jest.mock('plugins/PluginManager', () => ({
  __esModule: true,
  default: { getPlugin: jest.fn() },
}))

// The settings of the question themes, as the API sends them: Strings from the database
const questionTypes = {
  listradio: { settings: { subquestions: '0', answerscales: '1' } },
  demo_list: { settings: { subquestions: '0', answerscales: '1' } },
  demo_dual: { settings: { subquestions: '1', answerscales: '2' } },
  demo_texts: { settings: { subquestions: '2', answerscales: '0' } },
  demo_no_settings: {},
}

describe('getPluginQuestionStarter', () => {
  beforeEach(() => {
    const View = () => null
    pluginManager.getPlugin.mockReturnValue({
      demo_list: { view: View },
      demo_dual: { view: View },
      demo_texts: { view: View },
      demo_no_settings: { view: View },
    })
  })

  it('starts a plugin question type like the settings of its question theme say', () => {
    expect(getPluginQuestionStarter('demo_list', questionTypes)).toEqual({
      answerScales: 1,
      subquestionScales: 0,
    })
    expect(getPluginQuestionStarter('demo_dual', questionTypes)).toEqual({
      answerScales: 2,
      subquestionScales: 1,
    })
    expect(getPluginQuestionStarter('demo_texts', questionTypes)).toEqual({
      answerScales: 0,
      subquestionScales: 2,
    })
  })

  it('starts a plugin question type without settings empty', () => {
    expect(getPluginQuestionStarter('demo_no_settings', questionTypes)).toEqual(
      { answerScales: 0, subquestionScales: 0 }
    )
  })

  it('leaves the core question themes to the lists of the question inserter', () => {
    expect(getPluginQuestionStarter('listradio', questionTypes)).toEqual({
      answerScales: 0,
      subquestionScales: 0,
    })
  })
})
