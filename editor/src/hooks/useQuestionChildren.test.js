import { mapValues, pick } from 'lodash'
import { act, renderHook } from '@testing-library/react'
import { QueryClientProvider } from '@tanstack/react-query'

import {
  createBufferOperation,
  Entities,
  getAnswerExample,
  getQuestionExample,
  Operations,
  SCALE_1,
  SCALE_2,
  STATES,
} from 'helpers'
import { queryClient } from 'queryClient'
import {
  IMAGE_OPTION_ALT_ATTRIBUTE,
  IMAGE_OPTION_SETTINGS_ATTRIBUTE,
} from 'components/QuestionTypes/imageOptionSettings'
import { getOperationScheme } from 'helpers/Buffer/getOperationScheme'
import { OperationsBuffer } from 'helpers/Buffer/OperationsBuffer'

import {
  createChildrenUpdateOperation,
  useQuestionChildren,
} from './useQuestionChildren'

const QID = 5

// Children as returned by the survey detail endpoint for a question that was
// converted to "Array dual scale" (type '1') from another array type.
const serverAnswer = (aid, code, scaleId) => ({
  aid,
  qid: QID,
  code,
  sortOrder: 0,
  assessmentValue: 0,
  scaleId,
  l10ns: { en: { id: aid * 10, aid, answer: code, language: 'en' } },
})

const serverSubquestion = {
  qid: 7,
  parentQid: QID,
  sid: 1,
  type: 'T',
  title: 'SQ001',
  preg: null,
  other: false,
  mandatory: null,
  encrypted: false,
  sortOrder: 0,
  scaleId: SCALE_1,
  sameDefault: false,
  questionThemeName: null,
  moduleName: null,
  gid: 2,
  relevance: '1',
  sameScript: false,
  l10ns: {
    en: {
      id: 9,
      qid: 7,
      question: 'Row',
      help: null,
      script: null,
      language: 'en',
    },
  },
  attributes: [],
  answers: [],
  scenarios: [],
  conditiontext: '',
}

const addOperationWithoutErrors = (operation) => {
  const consoleError = jest.spyOn(console, 'error').mockImplementation()
  const buffer = new OperationsBuffer()
  buffer.addOperation(operation)
  expect(consoleError).not.toHaveBeenCalled()
  consoleError.mockRestore()
  return buffer.getOperations()
}

describe('converted Array dual scale children operations', () => {
  test('answer update with server answers and new answers on both scales is valid', () => {
    const answers = [
      serverAnswer(11, 'A1', SCALE_1),
      getAnswerExample({ qid: QID, languages: ['en'], scaleId: SCALE_1 }),
      serverAnswer(12, 'A1', SCALE_2),
      getAnswerExample({ qid: QID, languages: ['en'], scaleId: SCALE_2 }),
    ]

    const [operation] = addOperationWithoutErrors(
      createChildrenUpdateOperation(QID, Entities.answer, answers)
    )

    expect(operation.entity).toBe(Entities.answer)
    expect(operation.props.map((a) => a.scaleId)).toEqual([0, 0, 1, 1])
  })

  test('subquestion update strips read-only conditiontext and is valid', () => {
    const subquestions = [
      serverSubquestion,
      getQuestionExample({ gid: 2, parentQid: QID, languages: ['en'] }),
    ]

    const [operation] = addOperationWithoutErrors(
      createChildrenUpdateOperation(QID, Entities.subquestion, subquestions)
    )

    expect(operation.entity).toBe(Entities.subquestion)
    expect(operation.props[0]).not.toHaveProperty('conditiontext')
    expect(subquestions[0]).toHaveProperty('conditiontext')
  })
})

describe('other operations reported while editing a converted question', () => {
  test('a new question create operation only sends question/help l10ns', () => {
    const question = getQuestionExample({
      gid: 2,
      type: '1',
      questionThemeName: 'arrays/dualscale',
      languages: ['en'],
      answers: [
        getAnswerExample({ qid: 'temp__1', languages: ['en'] }),
        getAnswerExample({
          qid: 'temp__1',
          languages: ['en'],
          scaleId: SCALE_2,
        }),
      ],
      subquestions: [
        getQuestionExample({ gid: 2, parentQid: 'temp__1', languages: ['en'] }),
      ],
    })

    addOperationWithoutErrors(
      createBufferOperation(question.qid)
        .question()
        .create({
          question: { ...question, tempId: question.qid },
          questionL10n: mapValues(question.l10ns, (l10n) =>
            pick(l10n, ['question', 'help'])
          ),
          attributes: {},
          answers: [...question.answers],
          subquestions: [...question.subquestions],
        })
    )
  })

  test('language setting update must use a null id', () => {
    addOperationWithoutErrors(
      createBufferOperation(null)
        .languageSetting()
        .update({ en: { title: 'Survey' } })
    )

    const { error } = getOperationScheme(
      Operations.update,
      Entities.languageSetting
    ).validate(
      createBufferOperation(1)
        .languageSetting()
        .update({ en: { title: 'Survey' } })
    )
    expect(error.message).toBe('"id" must be [null]')
  })
})

describe('image settings of image select options', () => {
  const wrapper = ({ children }) => (
    <QueryClientProvider client={queryClient}>{children}</QueryClientProvider>
  )

  const imageAttributes = {
    [IMAGE_OPTION_SETTINGS_ATTRIBUTE]: {
      en: JSON.stringify({ A1: { width: 400 }, A2: { width: 200 } }),
      de: JSON.stringify({ A1: { width: 400 } }),
    },
    [IMAGE_OPTION_ALT_ATTRIBUTE]: { en: JSON.stringify({ A1: 'Lime' }) },
  }

  // The save queue only takes changes the user may make
  const contentPermissionStates = [
    STATES.HAS_SURVEY_UPDATE_PERMISSION,
    STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION,
    STATES.HAS_SURVEY_CONTENT_DELETE_PERMISSION,
  ]

  beforeAll(() => {
    contentPermissionStates.forEach((state) =>
      queryClient.setQueryData(['appState', state], true)
    )
  })

  afterAll(() => {
    queryClient.removeQueries({ queryKey: [STATES.SURVEY] })
    queryClient.removeQueries({ queryKey: [STATES.BUFFER] })
    contentPermissionStates.forEach((state) =>
      queryClient.removeQueries({ queryKey: ['appState', state] })
    )
  })

  const renderChildren = (questionThemeName) => {
    // addToBuffer() only buffers operations while a survey is loaded.
    queryClient.setQueryData([STATES.SURVEY], { survey: { sid: 1 } })
    queryClient.setQueryData([STATES.BUFFER], [])
    const handleUpdate = jest.fn()
    const answers = [serverAnswer(11, 'A1', 0), serverAnswer(12, 'A2', 0)]
    const { result } = renderHook(
      () =>
        useQuestionChildren({
          question: {
            qid: QID,
            questionThemeName,
            attributes: imageAttributes,
            answers,
          },
          handleUpdate,
          surveySettings: { languages: ['en'] },
          language: 'en',
        }),
      { wrapper }
    )
    return { result, handleUpdate, answers }
  }

  const getAttributeOperation = () =>
    queryClient
      .getQueryData([STATES.BUFFER])
      .find((operation) => operation.entity === Entities.questionAttribute)

  test('renaming an option code moves its image settings', () => {
    const { result, handleUpdate, answers } = renderChildren(
      'image_select-listradio'
    )

    result.current.handleChildCodeUpdate({
      newCode: 'B1',
      childIndex: 0,
      childArray: answers,
      entityType: Entities.answer,
      entityTitleKey: 'answer',
    })

    const { attributes } = handleUpdate.mock.calls[0][0]
    expect(JSON.parse(attributes[IMAGE_OPTION_SETTINGS_ATTRIBUTE].en)).toEqual({
      B1: { width: 400 },
      A2: { width: 200 },
    })
    expect(JSON.parse(attributes[IMAGE_OPTION_ALT_ATTRIBUTE].en)).toEqual({
      B1: 'Lime',
    })
    const operation = getAttributeOperation()
    expect(operation.props).toEqual({
      [IMAGE_OPTION_SETTINGS_ATTRIBUTE]: {
        en: attributes[IMAGE_OPTION_SETTINGS_ATTRIBUTE].en,
        de: JSON.stringify({ B1: { width: 400 } }),
      },
      [IMAGE_OPTION_ALT_ATTRIBUTE]: {
        en: attributes[IMAGE_OPTION_ALT_ATTRIBUTE].en,
      },
    })
    expect(
      getOperationScheme(
        Operations.update,
        Entities.questionAttribute
      ).validate(operation).error
    ).toBeUndefined()
  })

  test('renaming moves the settings from the code the question has, also when the children lag behind', () => {
    // Sets up the buffer and gives the answers as the children show them.
    const { handleUpdate, answers } = renderChildren('image_select-listradio')
    // The question already has A1 → A10, the children passed in still show A1.
    const questionAnswers = [{ ...answers[0], code: 'A10' }, answers[1]]
    const attributes = {
      [IMAGE_OPTION_SETTINGS_ATTRIBUTE]: {
        en: JSON.stringify({ A10: { width: 400 } }),
      },
    }
    const { result: laggingResult } = renderHook(
      () =>
        useQuestionChildren({
          question: {
            qid: QID,
            questionThemeName: 'image_select-listradio',
            attributes,
            answers: questionAnswers,
          },
          handleUpdate,
          surveySettings: { languages: ['en'] },
          language: 'en',
        }),
      { wrapper }
    )
    laggingResult.current.handleChildCodeUpdate({
      newCode: 'A105',
      childIndex: 0,
      childArray: answers,
      entityType: Entities.answer,
      entityTitleKey: 'answer',
    })

    const { attributes: updated } = handleUpdate.mock.calls[0][0]
    expect(JSON.parse(updated[IMAGE_OPTION_SETTINGS_ATTRIBUTE].en)).toEqual({
      A105: { width: 400 },
    })
  })

  test('renaming finds the option by its appKey, also when two new options got the same temporary ID', () => {
    const { handleUpdate } = renderChildren('image_select-listradio')
    const newAnswers = [
      { ...serverAnswer('temp1', 'A1', 0), appKey: 'key-1' },
      { ...serverAnswer('temp1', 'A2', 0), appKey: 'key-2' },
    ]
    const attributes = {
      [IMAGE_OPTION_SETTINGS_ATTRIBUTE]: {
        en: JSON.stringify({ A1: { width: 100 }, A2: { width: 200 } }),
      },
    }
    const { result } = renderHook(
      () =>
        useQuestionChildren({
          question: {
            qid: QID,
            questionThemeName: 'image_select-listradio',
            attributes,
            answers: newAnswers,
          },
          handleUpdate,
          surveySettings: { languages: ['en'] },
          language: 'en',
        }),
      { wrapper }
    )
    result.current.handleChildCodeUpdate({
      newCode: 'A20',
      childIndex: 1,
      childArray: newAnswers,
      entityType: Entities.answer,
      entityTitleKey: 'answer',
    })

    const { attributes: updated } = handleUpdate.mock.calls[0][0]
    expect(JSON.parse(updated[IMAGE_OPTION_SETTINGS_ATTRIBUTE].en)).toEqual({
      A1: { width: 100 },
      A20: { width: 200 },
    })
  })

  test('an option that is gone never takes the settings of another option with the same temporary ID', () => {
    const { handleUpdate } = renderChildren('image_select-listradio')
    const attributes = {
      [IMAGE_OPTION_SETTINGS_ATTRIBUTE]: {
        en: JSON.stringify({ A1: { width: 100 } }),
      },
    }
    // The question only has A1 left. The children passed in still show the
    // deleted A2, with the same temporary ID. Outside the render: A new array
    // on each render would make the hook update its children endlessly.
    const questionAnswers = [
      { ...serverAnswer('temp1', 'A1', 0), appKey: 'key-1' },
    ]
    const { result } = renderHook(
      () =>
        useQuestionChildren({
          question: {
            qid: QID,
            questionThemeName: 'image_select-listradio',
            attributes,
            answers: questionAnswers,
          },
          handleUpdate,
          surveySettings: { languages: ['en'] },
          language: 'en',
        }),
      { wrapper }
    )
    result.current.handleChildCodeUpdate({
      newCode: 'A20',
      childIndex: 0,
      childArray: [{ ...serverAnswer('temp1', 'A2', 0), appKey: 'key-2' }],
      entityType: Entities.answer,
      entityTitleKey: 'answer',
    })

    expect(handleUpdate.mock.calls[0][0]).not.toHaveProperty('attributes')
  })

  test('deleting an option removes its image settings', () => {
    const { result, handleUpdate, answers } = renderChildren(
      'image_select-listradio'
    )

    result.current.handleChildDelete(11, answers, Entities.answer)

    const { answers: updatedAnswers, attributes } =
      handleUpdate.mock.calls[0][0]
    expect(updatedAnswers.map((answer) => answer.code)).toEqual(['A2'])
    expect(JSON.parse(attributes[IMAGE_OPTION_SETTINGS_ATTRIBUTE].en)).toEqual({
      A2: { width: 200 },
    })
    expect(attributes[IMAGE_OPTION_ALT_ATTRIBUTE].en).toBe('')
    expect(getAttributeOperation()).toBeDefined()
  })

  test('a new image resets the image settings of the option in its language only', () => {
    const { result, handleUpdate, answers } = renderChildren(
      'image_select-listradio'
    )

    result.current.handleChildLUpdate(
      '/upload/surveys/1/images/new.jpg',
      0,
      answers,
      Entities.answer
    )

    const { answers: updatedAnswers, attributes } =
      handleUpdate.mock.calls[0][0]
    expect(updatedAnswers[0].l10ns.en.answer).toBe(
      '/upload/surveys/1/images/new.jpg'
    )
    expect(JSON.parse(attributes[IMAGE_OPTION_SETTINGS_ATTRIBUTE].en)).toEqual({
      A2: { width: 200 },
    })
    expect(attributes[IMAGE_OPTION_ALT_ATTRIBUTE].en).toBe('')
    // The German image didn't change: Its settings stay.
    expect(JSON.parse(attributes[IMAGE_OPTION_SETTINGS_ATTRIBUTE].de)).toEqual({
      A1: { width: 400 },
    })
    expect(
      getAttributeOperation().props[IMAGE_OPTION_SETTINGS_ATTRIBUTE]
    ).toEqual({ en: JSON.stringify({ A2: { width: 200 } }) })
  })

  test('a finished upload builds on the attributes saved while it was running', () => {
    queryClient.setQueryData([STATES.SURVEY], { survey: { sid: 1 } })
    queryClient.setQueryData([STATES.BUFFER], [])
    const answers = [serverAnswer(11, 'A1', 0), serverAnswer(12, 'A2', 0)]
    const firstUpdate = jest.fn()
    const latestUpdate = jest.fn()
    const { result, rerender } = renderHook(
      ({ question, handleUpdate }) =>
        useQuestionChildren({
          question,
          handleUpdate,
          surveySettings: { languages: ['en'] },
          language: 'en',
        }),
      {
        wrapper,
        initialProps: {
          question: {
            qid: QID,
            questionThemeName: 'image_select-listradio',
            attributes: imageAttributes,
            answers,
          },
          handleUpdate: firstUpdate,
        },
      }
    )
    // The upload of A1's new image starts with the handler of this render.
    const uploadHandler = result.current.handleChildLUpdate
    // Meanwhile, A2's image settings and the question title are saved.
    const newerAttributes = {
      ...imageAttributes,
      [IMAGE_OPTION_SETTINGS_ATTRIBUTE]: {
        ...imageAttributes[IMAGE_OPTION_SETTINGS_ATTRIBUTE],
        en: JSON.stringify({ A1: { width: 400 }, A2: { width: 999 } }),
      },
    }
    rerender({
      question: {
        qid: QID,
        title: 'Newer title',
        questionThemeName: 'image_select-listradio',
        attributes: newerAttributes,
        answers,
      },
      handleUpdate: latestUpdate,
    })

    uploadHandler(
      '/upload/surveys/1/images/new.jpg',
      0,
      answers,
      Entities.answer
    )

    expect(firstUpdate).not.toHaveBeenCalled()
    const { attributes } = latestUpdate.mock.calls[0][0]
    expect(JSON.parse(attributes[IMAGE_OPTION_SETTINGS_ATTRIBUTE].en)).toEqual({
      A2: { width: 999 },
    })
    expect(
      getAttributeOperation().props[IMAGE_OPTION_SETTINGS_ATTRIBUTE]
    ).toEqual({ en: JSON.stringify({ A2: { width: 999 } }) })
  })

  test('an upload finishing after another question was focused saves without focusing this one', () => {
    queryClient.setQueryData([STATES.SURVEY], { survey: { sid: 1 } })
    queryClient.setQueryData([STATES.BUFFER], [])
    const answers = [serverAnswer(11, 'A1', 0), serverAnswer(12, 'A2', 0)]
    const question = {
      qid: QID,
      questionThemeName: 'image_select-listradio',
      attributes: imageAttributes,
      answers,
    }
    const handleUpdate = jest.fn()
    const handleUpdateWithoutFocus = jest.fn()
    const { result, rerender } = renderHook(
      ({ isFocused }) =>
        useQuestionChildren({
          question,
          handleUpdate,
          handleUpdateWithoutFocus,
          isFocused,
          surveySettings: { languages: ['en'] },
          language: 'en',
        }),
      { wrapper, initialProps: { isFocused: true } }
    )
    // The upload starts while the question is focused, then another
    // question is focused.
    const uploadHandler = result.current.handleChildLUpdate
    rerender({ isFocused: false })

    uploadHandler(
      '/upload/surveys/1/images/new.jpg',
      0,
      answers,
      Entities.answer
    )

    expect(handleUpdate).not.toHaveBeenCalled()
    expect(handleUpdateWithoutFocus).toHaveBeenCalledTimes(1)
    expect(
      handleUpdateWithoutFocus.mock.calls[0][0].answers[0].l10ns.en.answer
    ).toBe('/upload/surveys/1/images/new.jpg')

    // While the question is focused, changes focus it as before.
    rerender({ isFocused: true })
    result.current.handleChildLUpdate(
      '/upload/surveys/1/images/other.jpg',
      1,
      answers,
      Entities.answer
    )
    expect(handleUpdate).toHaveBeenCalledTimes(1)
  })

  /**
   * Renders the hook for an image select question that the test can change,
   * like the editor does while an image uploads.
   *
   * @param {Object[]} answers the answers to start with
   * @returns {Object} the hook result, rerender, and the handleUpdate mock
   */
  const renderUploadingQuestion = (answers) => {
    queryClient.setQueryData([STATES.SURVEY], { survey: { sid: 1 } })
    queryClient.setQueryData([STATES.BUFFER], [])
    const handleUpdate = jest.fn()
    const question = {
      qid: QID,
      questionThemeName: 'image_select-listradio',
      attributes: imageAttributes,
      answers,
    }
    const hook = renderHook(
      (props) =>
        useQuestionChildren({
          question: props.question,
          handleUpdate,
          surveySettings: { languages: ['en'] },
          language: 'en',
        }),
      { wrapper, initialProps: { question } }
    )
    return { ...hook, question, handleUpdate }
  }

  test('an upload finishing after a rename updates the renamed option', () => {
    const answers = [serverAnswer(11, 'A1', 0), serverAnswer(12, 'A2', 0)]
    const { result, rerender, question, handleUpdate } =
      renderUploadingQuestion(answers)
    // The upload of A1's image starts with the children of this render.
    const uploadHandler = result.current.handleChildLUpdate
    const uploadChildren = result.current.children
    // Meanwhile, A1 is renamed to B1: Its settings move along.
    rerender({
      question: {
        ...question,
        attributes: {
          ...imageAttributes,
          [IMAGE_OPTION_SETTINGS_ATTRIBUTE]: {
            en: JSON.stringify({ B1: { width: 400 }, A2: { width: 200 } }),
          },
        },
        answers: [{ ...answers[0], code: 'B1' }, answers[1]],
      },
    })

    uploadHandler(
      '/upload/surveys/1/images/new.jpg',
      0,
      uploadChildren,
      Entities.answer
    )

    const { answers: updatedAnswers, attributes } =
      handleUpdate.mock.calls.at(-1)[0]
    expect(updatedAnswers.map((answer) => answer.code)).toEqual(['B1', 'A2'])
    expect(updatedAnswers[0].l10ns.en.answer).toBe(
      '/upload/surveys/1/images/new.jpg'
    )
    // The new image of B1 starts without settings, A2 keeps its own.
    expect(JSON.parse(attributes[IMAGE_OPTION_SETTINGS_ATTRIBUTE].en)).toEqual({
      A2: { width: 200 },
    })
  })

  test('an upload finishing after its option was deleted changes nothing', () => {
    const answers = [serverAnswer(11, 'A1', 0), serverAnswer(12, 'A2', 0)]
    const { result, rerender, question, handleUpdate } =
      renderUploadingQuestion(answers)
    const uploadHandler = result.current.handleChildLUpdate
    const uploadChildren = result.current.children
    rerender({ question: { ...question, answers: [answers[1]] } })
    handleUpdate.mockClear()

    uploadHandler(
      '/upload/surveys/1/images/new.jpg',
      0,
      uploadChildren,
      Entities.answer
    )

    expect(handleUpdate).not.toHaveBeenCalled()
    expect(getAttributeOperation()).toBeUndefined()
  })

  test('the same image keeps the image settings', () => {
    const { result, handleUpdate, answers } = renderChildren(
      'image_select-listradio'
    )

    result.current.handleChildLUpdate(
      answers[0].l10ns.en.answer,
      0,
      answers,
      Entities.answer
    )

    expect(handleUpdate.mock.calls[0][0]).not.toHaveProperty('attributes')
  })

  test('other themes leave the attributes alone', () => {
    const { result, handleUpdate, answers } = renderChildren('listradio')

    result.current.handleChildCodeUpdate({
      newCode: 'B1',
      childIndex: 0,
      childArray: answers,
      entityType: Entities.answer,
      entityTitleKey: 'answer',
    })
    result.current.handleChildDelete(12, answers, Entities.answer)

    expect(handleUpdate.mock.calls[0][0]).not.toHaveProperty('attributes')
    expect(handleUpdate.mock.calls[1][0]).not.toHaveProperty('attributes')
    expect(getAttributeOperation()).toBeUndefined()
  })
})

describe('handleLabelSetLoad', () => {
  const wrapper = ({ children }) => (
    <QueryClientProvider client={queryClient}>{children}</QueryClientProvider>
  )
  // The save queue only takes changes the user has the permission for
  const updatePermission = ['appState', STATES.HAS_SURVEY_UPDATE_PERMISSION]

  beforeAll(() => {
    queryClient.setQueryData(updatePermission, true)
  })

  afterAll(() => {
    queryClient.removeQueries({ queryKey: [STATES.SURVEY] })
    queryClient.removeQueries({ queryKey: [STATES.BUFFER] })
    queryClient.removeQueries({ queryKey: updatePermission })
  })

  const renderChildrenHook = (question) => {
    // addToBuffer() only buffers operations while a survey is loaded.
    queryClient.setQueryData([STATES.SURVEY], { survey: { sid: 1 } })
    queryClient.setQueryData([STATES.BUFFER], [])
    const handleUpdate = jest.fn()
    const { result } = renderHook(
      () =>
        useQuestionChildren({
          question,
          handleUpdate,
          surveySettings: { languages: ['en', 'de'] },
          language: 'en',
        }),
      { wrapper }
    )
    return { result, handleUpdate }
  }

  const getBuffer = () => queryClient.getQueryData([STATES.BUFFER])

  test('appends the labels as answers in all survey languages', () => {
    const existingAnswers = [serverAnswer(11, 'A1', SCALE_1)]
    const { result, handleUpdate } = renderChildrenHook({
      qid: QID,
      gid: 2,
      questionThemeName: 'listradio',
      answers: existingAnswers,
    })

    act(() =>
      result.current.handleLabelSetLoad(existingAnswers, Entities.answer, [
        { code: 'A1', assessmentValue: 2, l10ns: { en: 'Good', de: 'Gut' } },
        { code: 'A2', assessmentValue: 0, l10ns: { en: 'Bad' } },
      ])
    )

    const { answers } = handleUpdate.mock.calls[0][0]
    expect(answers.map((answer) => answer.code)).toEqual(['A1', 'A003', 'A2'])
    expect(answers.map((answer) => answer.sortOrder)).toEqual([0, 1, 2])
    expect(answers[1]).toMatchObject({ qid: QID, assessmentValue: 2 })
    expect(answers[1].l10ns.en.answer).toBe('Good')
    expect(answers[1].l10ns.de.answer).toBe('Gut')
    // A survey language the label lacks gets the base language text
    expect(answers[2].l10ns.de.answer).toBe('Bad')
    expect(answers[1].appKey).toBeTruthy()

    // What is queued for saving matches what is shown
    expect(getBuffer()).toHaveLength(1)
    const [operation] = getBuffer()
    expect(operation).toMatchObject({
      id: QID,
      entity: Entities.answer,
      op: Operations.update,
    })
    expect(operation.props.map((answer) => answer.code)).toEqual([
      'A1',
      'A003',
      'A2',
    ])
    expect(operation.props.map((answer) => answer.sortOrder)).toEqual([0, 1, 2])
    expect(
      operation.props.map((answer) =>
        mapValues(answer.l10ns, (l10n) => l10n.answer)
      )
    ).toEqual([
      { en: 'A1' },
      { en: 'Good', de: 'Gut' },
      { en: 'Bad', de: 'Bad' },
    ])
  })

  test('appends the labels as subquestions with the code as title', () => {
    const { result, handleUpdate } = renderChildrenHook({
      qid: QID,
      gid: 2,
      questionThemeName: 'multiplechoice',
      subquestions: [],
    })

    act(() =>
      result.current.handleLabelSetLoad([], Entities.subquestion, [
        { code: 'L1', assessmentValue: 3, l10ns: { en: 'First' } },
      ])
    )

    const [subquestion] = handleUpdate.mock.calls[0][0].subquestions
    expect(subquestion).toMatchObject({
      title: 'L1',
      parentQid: QID,
      gid: 2,
      sortOrder: 0,
    })
    expect(subquestion.l10ns.en.question).toBe('First')
    expect(subquestion).not.toHaveProperty('assessmentValue')
  })

  test('does nothing without labels', () => {
    const { result, handleUpdate } = renderChildrenHook({
      qid: QID,
      questionThemeName: 'listradio',
      answers: [],
    })

    act(() => result.current.handleLabelSetLoad([], Entities.answer, []))

    expect(handleUpdate).not.toHaveBeenCalled()
    expect(getBuffer()).toEqual([])
  })
})

describe('subquestion relevance', () => {
  const wrapper = ({ children }) => (
    <QueryClientProvider client={queryClient}>{children}</QueryClientProvider>
  )
  const subquestions = [
    serverSubquestion,
    { ...serverSubquestion, qid: 8, title: 'SQ002', sortOrder: 1 },
  ]
  const updatePermission = ['appState', STATES.HAS_SURVEY_UPDATE_PERMISSION]

  beforeAll(() => {
    queryClient.setQueryData(updatePermission, true)
  })

  afterAll(() => {
    queryClient.removeQueries({ queryKey: [STATES.SURVEY] })
    queryClient.removeQueries({ queryKey: [STATES.BUFFER] })
    queryClient.removeQueries({ queryKey: updatePermission })
  })

  const renderChildren = () => {
    queryClient.setQueryData([STATES.SURVEY], { survey: { sid: 1 } })
    queryClient.setQueryData([STATES.BUFFER], [])
    const handleUpdate = jest.fn()
    const { result } = renderHook(
      () =>
        useQuestionChildren({
          question: {
            qid: QID,
            questionThemeName: 'multiplechoice',
            subquestions,
          },
          handleUpdate,
          surveySettings: { languages: ['en'] },
          language: 'en',
        }),
      { wrapper }
    )
    return { result, handleUpdate }
  }

  const getSubquestionOperation = () =>
    queryClient
      .getQueryData([STATES.BUFFER])
      .find((operation) => operation.entity === Entities.subquestion)

  test('saves the new relevance of the subquestion', () => {
    const { result, handleUpdate } = renderChildren()

    result.current.handleChildRelevanceUpdate({
      newRelevance: 'Q1 == "Y"',
      childIndex: 1,
      childArray: subquestions,
    })

    expect(
      handleUpdate.mock.calls[0][0].subquestions.map((sq) => sq.relevance)
    ).toEqual(['1', 'Q1 == "Y"'])
    const operation = getSubquestionOperation()
    expect(operation.op).toBe(Operations.update)
    expect(operation.props.map((sq) => sq.relevance)).toEqual([
      '1',
      'Q1 == "Y"',
    ])
    expect(
      getOperationScheme(Operations.update, Entities.subquestion).validate(
        operation
      ).error
    ).toBeUndefined()
  })

  test('saves an empty relevance as empty, like the classic editor', () => {
    const { result, handleUpdate } = renderChildren()

    result.current.handleChildRelevanceUpdate({
      newRelevance: '',
      childIndex: 0,
      childArray: subquestions,
    })

    expect(handleUpdate.mock.calls[0][0].subquestions[0].relevance).toBe('')
    const operation = getSubquestionOperation()
    expect(operation.props[0].relevance).toBe('')
    expect(
      getOperationScheme(Operations.update, Entities.subquestion).validate(
        operation
      ).error
    ).toBeUndefined()
  })

  test('applies a late change to the latest subquestions', () => {
    queryClient.setQueryData([STATES.SURVEY], { survey: { sid: 1 } })
    queryClient.setQueryData([STATES.BUFFER], [])
    const handleUpdate = jest.fn()
    const newSubquestion = {
      ...serverSubquestion,
      qid: 'temp1',
      appKey: 'subquestion-new-1',
      title: 'SQ002',
      sortOrder: 1,
    }
    const openedWith = [serverSubquestion, newSubquestion]
    const { result, rerender } = renderHook(
      ({ question }) =>
        useQuestionChildren({
          question,
          handleUpdate,
          surveySettings: { languages: ['en'] },
          language: 'en',
        }),
      {
        wrapper,
        initialProps: {
          question: {
            qid: QID,
            questionThemeName: 'multiplechoice',
            subquestions: openedWith,
          },
        },
      }
    )
    const handleRelevanceFromModal = result.current.handleChildRelevanceUpdate

    rerender({
      question: {
        qid: QID,
        questionThemeName: 'multiplechoice',
        subquestions: [
          { ...serverSubquestion, title: 'SQ100' },
          { ...newSubquestion, qid: 8 },
        ],
      },
    })
    handleRelevanceFromModal({
      newRelevance: 'Q1 == "Y"',
      childIndex: 1,
      childArray: openedWith,
    })

    expect(
      handleUpdate.mock.calls[0][0].subquestions.map((sq) =>
        pick(sq, ['qid', 'title', 'relevance'])
      )
    ).toEqual([
      { qid: 7, title: 'SQ100', relevance: '1' },
      { qid: 8, title: 'SQ002', relevance: 'Q1 == "Y"' },
    ])
  })

  test('changes nothing when the subquestion is gone', () => {
    const { result, handleUpdate } = renderChildren()

    result.current.handleChildRelevanceUpdate({
      newRelevance: '0',
      childIndex: 5,
      childArray: subquestions,
    })

    expect(handleUpdate).not.toHaveBeenCalled()
    expect(getSubquestionOperation()).toBeUndefined()
  })
})
