import {
  hasOwnQuestionCondition,
  hasQuestionCondition,
} from './questionConditionHelpers'

describe('hasOwnQuestionCondition', () => {
  const subquestions = [{ relevance: 'Q1_SQ001 == "Y"' }]

  test.each([
    ['scenarios', { scenarios: [{ scid: 1 }], subquestions }, true],
    ['a question relevance', { relevance: 'Q1 == "Y"', subquestions }, true],
    ['only a subquestion relevance', { relevance: '1', subquestions }, false],
    ['a missing question', undefined, false],
  ])('%s', (_, question, expected) => {
    expect(hasOwnQuestionCondition(question)).toBe(expected)
  })
})

describe('hasQuestionCondition', () => {
  test.each([
    ['no condition', {}, false],
    ['condition designer scenarios', { scenarios: [{ scid: 1 }] }, true],
    ['a question relevance', { relevance: 'Q1 == "Y"' }, true],
    ['the default question relevance', { relevance: '1' }, false],
    [
      'a subquestion relevance',
      {
        relevance: '1',
        subquestions: [{ relevance: '' }, { relevance: 'Q1_SQ001 == "Y"' }],
      },
      true,
    ],
    [
      'only default subquestion relevances',
      {
        subquestions: [
          { relevance: '1' },
          { relevance: ' 1 ' },
          { relevance: ' ' },
          {},
        ],
      },
      false,
    ],
  ])('%s', (_, question, expected) => {
    expect(hasQuestionCondition(question)).toBe(expected)
  })

  test('handles a missing question', () => {
    expect(hasQuestionCondition(undefined)).toBe(false)
  })
})
