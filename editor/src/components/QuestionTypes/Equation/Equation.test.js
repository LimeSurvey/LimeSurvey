import { render } from '@testing-library/react'

import { ContentEditor } from 'components/UIComponents'
import { Equation } from './Equation'

jest.mock('components/UIComponents', () => ({
  ContentEditor: jest.fn(() => null),
}))

describe('Equation response', () => {
  // Editing a response needs the response update permission, which the
  // responses page checks, not the survey content update permission
  test('Should not be locked by the survey content update permission', () => {
    render(
      <Equation
        values={[{ key: 'Q1', value: '42' }]}
        onValueChange={jest.fn()}
        participantMode={true}
      />
    )

    expect(ContentEditor).toHaveBeenCalledWith(
      expect.objectContaining({ value: '42', noPermissionDisabled: false }),
      expect.anything()
    )
  })
})
