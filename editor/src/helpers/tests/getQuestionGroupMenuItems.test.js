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
  test('offers duplicating and deleting with all content permissions', () => {
    expect(
      getLabels({ hasCreatePermission: true, hasDeletePermission: true })
    ).toEqual(['Group actions', 'Duplicate group', 'Delete group'])
  })

  test('hides duplicating without the content create permission', () => {
    expect(
      getLabels({ hasCreatePermission: false, hasDeletePermission: true })
    ).toEqual(['Group actions', 'Delete group'])
  })

  test('hides deleting without the content delete permission', () => {
    expect(
      getLabels({ hasCreatePermission: true, hasDeletePermission: false })
    ).toEqual(['Group actions', 'Duplicate group'])
  })

  test('offers no group actions without create or delete permission', () => {
    expect(
      getLabels({ hasCreatePermission: false, hasDeletePermission: false })
    ).toEqual([])
  })
})
