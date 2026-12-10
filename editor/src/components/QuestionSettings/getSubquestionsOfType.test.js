import { getSubquestionsOfType } from './getSubquestionsOfType'

// Same shape as the survey's subquestionScales from the API
const scales = { ':': 2, ';': 2, 'M': 1, 'F': 1, 'S': 0 }

const subquestions = [
  { qid: 1, scaleId: 0 },
  { qid: 2, scaleId: 0 },
  { qid: 3, scaleId: 1 },
]

describe('getSubquestionsOfType', () => {
  test.each(['M', 'F'])('drops the columns for %s', (newType) => {
    expect(
      getSubquestionsOfType(scales, newType, subquestions).map((s) => s.qid)
    ).toEqual([1, 2])
  })

  test('keeps rows and columns for a type with two scales', () => {
    expect(getSubquestionsOfType(scales, ';', subquestions)).toEqual(
      subquestions
    )
  })

  test('leaves the list unchanged for a type without subquestions', () => {
    expect(getSubquestionsOfType(scales, 'S', subquestions)).toBe(subquestions)
  })

  test('keeps all subquestions when the scales are unknown', () => {
    expect(getSubquestionsOfType(undefined, 'M', subquestions)).toBe(
      subquestions
    )
  })
})
