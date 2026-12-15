import { hasSubquestions } from './hasSubquestions'

describe('hasSubquestions', () => {
  test.each([
    ['F', 'Array'],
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
    ['A', 'Array (5 point choice), not supported in the editor'],
    ['B', 'Array (10 point choice), not supported in the editor'],
    ['C', 'Array (Yes/No/Uncertain), not supported in the editor'],
    ['E', 'Array (Increase/Same/Decrease), not supported in the editor'],
    [undefined, 'no type'],
  ])('is false for type %s (%s)', (type) => {
    expect(hasSubquestions(type)).toBe(false)
  })
})
