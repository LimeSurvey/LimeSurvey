import { hasSubquestions } from './hasSubquestions'

describe('hasSubquestions', () => {
  test.each([
    ['F', 'Array'],
    ['A', 'Array (5 point choice)'],
    ['B', 'Array (10 point choice)'],
    ['C', 'Array (Yes/No/Uncertain)'],
    ['E', 'Array (Increase/Same/Decrease)'],
    ['H', 'Array by column'],
    ['1', 'Array dual scale'],
    [':', 'Array (Numbers)'],
    [';', 'Array (Texts)'],
    ['M', 'Multiple choice'],
    ['P', 'Multiple choice with comments'],
    ['K', 'Multiple numerical input'],
    ['Q', 'Multiple short text'],
    ['R', 'Ranking'],
  ])('is true for type %s (%s)', (type) => {
    expect(hasSubquestions(type)).toBe(true)
  })

  test.each([
    ['L', 'List (Radio)'],
    ['!', 'List (Dropdown)'],
    ['O', 'List with comment'],
    ['5', '5 point choice'],
    ['Y', 'Yes/No'],
    ['S', 'Short text'],
    ['X', 'Text display'],
    [undefined, 'no type'],
  ])('is false for type %s (%s)', (type) => {
    expect(hasSubquestions(type)).toBe(false)
  })
})
