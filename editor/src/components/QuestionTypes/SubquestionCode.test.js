import 'tests/mocks'

import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'

import {
  SubquestionCodeInput,
  SubquestionRelevanceInput,
} from './subquestionCodeComponents'

describe('Subquestion code accessibility', () => {
  const originalTranslate = globalThis.t

  beforeAll(() => {
    globalThis.t = (text) => text
  })

  afterAll(() => {
    globalThis.t = originalTranslate
  })

  test('editable codes have unique accessible names and disable autocomplete', () => {
    render(
      <>
        <SubquestionCodeInput code="SQ001" onChange={jest.fn()} />
        <SubquestionCodeInput code="SQ002" onChange={jest.fn()} />
      </>
    )

    expect(
      screen.getByRole('textbox', { name: 'Subquestion code SQ001' })
    ).toHaveAttribute('autocomplete', 'off')
    expect(
      screen.getByRole('textbox', { name: 'Subquestion code SQ002' })
    ).toHaveAttribute('autocomplete', 'off')
  })
})

describe('Subquestion relevance input', () => {
  const originalTranslate = globalThis.t

  beforeAll(() => {
    globalThis.t = (text) => text
  })

  afterAll(() => {
    globalThis.t = originalTranslate
  })

  test('shows the relevance with a label naming the subquestion', () => {
    render(
      <SubquestionRelevanceInput
        code="SQ001"
        relevance='Q1 == "Y"'
        onChange={jest.fn()}
      />
    )

    expect(
      screen.getByRole('textbox', {
        name: 'Relevance equation of subquestion SQ001',
      })
    ).toHaveValue('Q1 == "Y"')
  })

  test.each([[''], [null], [undefined]])(
    'shows the placeholder 1 when the relevance is %p',
    (relevance) => {
      render(
        <SubquestionRelevanceInput
          code="SQ001"
          relevance={relevance}
          onChange={jest.fn()}
        />
      )

      const field = screen.getByRole('textbox')
      expect(field).toHaveValue('')
      expect(field).toHaveAttribute('placeholder', '1')
    }
  )

  test('reports each change', async () => {
    const values = []
    const onChange = jest.fn((e) => values.push(e.target.value))
    render(
      <SubquestionRelevanceInput
        code="SQ001"
        relevance=""
        onChange={onChange}
      />
    )

    await userEvent.type(screen.getByRole('textbox'), '0')

    expect(values).toEqual(['0'])
  })
})
