import { getQuestionGroupMenuItems } from '../getQuestionGroupMenuItems'

global.t = (message) => message

const getLabels = (permissions) =>
  getQuestionGroupMenuItems({
    onDuplicate: jest.fn(),
    onDelete: jest.fn(),
    isSurveyActive: false,
    ...permissions,
  }).map((item) => item.label)

describe('getQuestionGroupMenuItems', () => {
  test('offers duplicating and deleting when both are allowed', () => {
    expect(getLabels({ mayDuplicate: true, mayDelete: true })).toEqual([
      'Group actions',
      'Duplicate group',
      'Delete group',
    ])
  })

  test('hides duplicating when it is not allowed', () => {
    expect(getLabels({ mayDuplicate: false, mayDelete: true })).toEqual([
      'Group actions',
      'Delete group',
    ])
  })

  test('hides deleting when it is not allowed', () => {
    expect(getLabels({ mayDuplicate: true, mayDelete: false })).toEqual([
      'Group actions',
      'Duplicate group',
    ])
  })

  test('offers no group actions when neither is allowed', () => {
    expect(getLabels({ mayDuplicate: false, mayDelete: false })).toEqual([])
  })
})
