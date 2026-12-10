// Import shared mocks
import 'tests/mocks'

import React from 'react'
import { act, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'

import { renderWithProviders, setSurveyUpdatePermission } from 'tests/testUtils'
import { ContentEditor } from './ContentEditor'

// The change handler the toolbar editor got, to call it as a typed change
const mockTinyMce = {}

jest.mock('./TinyMCE/TinyMCE', () => {
  const React = require('react')

  return {
    TinyMCE: ({ testId = 'content-editor', handleOnChange }) => {
      mockTinyMce.handleOnChange = handleOnChange
      return React.createElement('div', {
        'data-testid': `${testId}-tinymce`,
      })
    },
  }
})

describe('ContentEditor', () => {
  // The toolbar editor then puts the saved text back
  test.each([
    [false, false],
    [undefined, undefined],
  ])(
    'Should tell the toolbar editor when the change was refused (update returns %s)',
    async (updateResult, expected) => {
      await setSurveyUpdatePermission(true)
      // In a wrapper: The test wrapper would replace the update prop
      await renderWithProviders(
        <div>
          <ContentEditor
            testId="content-editor"
            value="Saved text"
            showToolbar={true}
            update={() => updateResult}
          />
        </div>
      )

      expect(mockTinyMce.handleOnChange('Typed text')).toBe(expected)
    }
  )

  test('Should have the value "random text 123"', async () => {
    await renderWithProviders(
      <ContentEditor testId="content-editor" placeholder="Enter your comment" />
    )

    const contentEditor = screen.getByTestId('content-editor')

    await userEvent.type(contentEditor, 'random text 123')

    expect(contentEditor.innerHTML).toBe('random text 123')
  })

  test('Should keep the edited value after blurring and focusing again', async () => {
    const ControlledEditor = () => {
      const [value, setValue] = React.useState('Old title')

      return (
        <ContentEditor
          testId="content-editor"
          value={value}
          update={setValue}
        />
      )
    }

    await renderWithProviders(<ControlledEditor />)

    const contentEditor = screen.getByTestId('content-editor')

    await userEvent.click(contentEditor)
    await userEvent.clear(contentEditor)
    await userEvent.type(contentEditor, 'New title')
    act(() => contentEditor.blur())
    act(() => contentEditor.focus())

    expect(contentEditor.innerHTML).toBe('New title')
  })

  test('Should render TinyMCE when toolbar is enabled', async () => {
    await renderWithProviders(
      <ContentEditor
        testId="content-editor"
        placeholder="Enter your comment"
        showToolbar={true}
      />
    )

    expect(screen.getByTestId('content-editor-tinymce')).toBeInTheDocument()
  })

  describe('without survey update permission', () => {
    afterEach(async () => {
      await setSurveyUpdatePermission(true)
    })

    test('Should not be editable by default', async () => {
      await renderWithProviders(<ContentEditor testId="locked-content" />)
      await setSurveyUpdatePermission(false)

      expect(screen.getByTestId('locked-content')).toHaveAttribute(
        'contenteditable',
        'false'
      )
    })

    test('Should not explain a missing permission for display-only content', async () => {
      await renderWithProviders(
        <ContentEditor testId="display-content" disabled={true} />
      )
      await setSurveyUpdatePermission(false)

      await userEvent.hover(screen.getByTestId('display-content'))

      expect(screen.queryByText('No permission.')).toBeNull()
    })

    test('Should explain the missing permission for editable content', async () => {
      await renderWithProviders(<ContentEditor testId="locked-tip-content" />)
      await setSurveyUpdatePermission(false)

      await userEvent.hover(screen.getByTestId('locked-tip-content'))

      expect(await screen.findByText('No permission.')).toBeInTheDocument()
    })

    test('Should stay editable with survey update permission', async () => {
      await renderWithProviders(<ContentEditor testId="editable-content" />)
      await setSurveyUpdatePermission(true)

      expect(screen.getByTestId('editable-content')).toHaveAttribute(
        'contenteditable',
        'true'
      )
    })
  })
})
