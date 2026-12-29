import questionTypesData from 'helpers/data/question-types.json'
import { getQuestionTypeInfo } from './getQuestionTypeInfo'

// The question type selector is configured in the backend: Each question theme declares its category
// and order in its config.xml (see ReactQuestionTypeConfig). The fixture of these question types, used in
// demo mode, storybook, tests and while the API loads, is checked against the backend by the PHP test
// QuestionTypeListTest::testEditorFixtureMatchesTheCommand. These tests keep the fixture in sync with
// the question types the editor can render.
describe('Question types fixture', () => {
  const questionTypeInfos = Object.values(getQuestionTypeInfo())
  const offeredQuestionTypes = Object.values(
    questionTypesData.questionTypes
  ).filter((questionType) => questionType.category)

  test('Should have categories and offered question types', () => {
    expect(questionTypesData.categories.length).toBeGreaterThan(0)
    expect(offeredQuestionTypes.length).toBeGreaterThan(0)
  })

  test('Should only offer question types the editor can render, with the same type', () => {
    offeredQuestionTypes.forEach((questionType) => {
      const types = questionTypeInfos
        .filter((info) => info.theme === questionType.name)
        .map((info) => info.type)

      expect({
        themeName: questionType.name,
        renderable: types.includes(questionType.type),
      }).toEqual({ themeName: questionType.name, renderable: true })
    })
  })

  test('Should only offer question types in a known category', () => {
    const categoryNames = questionTypesData.categories.map(
      (category) => category.name
    )

    offeredQuestionTypes.forEach((questionType) => {
      expect(categoryNames).toContain(questionType.category)
    })
  })
})
