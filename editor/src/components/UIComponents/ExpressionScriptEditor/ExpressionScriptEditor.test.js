import { render, waitFor } from '@testing-library/react'

import 'tests/mocks'

import { ExpressionScriptEditor } from './ExpressionScriptEditor'

const validResult = { valid: true, diagnostics: [] }

describe('ExpressionScriptEditor', () => {
  test('validates the value without options by default', async () => {
    const validateExpression = jest.fn().mockResolvedValue(validResult)
    render(
      <ExpressionScriptEditor
        value="{Q1 > 0}"
        validateExpression={validateExpression}
        validationDelay={0}
      />
    )

    await waitFor(() =>
      expect(validateExpression).toHaveBeenCalledWith(
        '{Q1 > 0}',
        expect.any(AbortSignal),
        undefined
      )
    )
  })

  test.each([true, '1'])(
    'asks for a validation without braces when withoutBraces is %p',
    async (withoutBraces) => {
      const validateExpression = jest.fn().mockResolvedValue(validResult)
      render(
        <ExpressionScriptEditor
          value="{Q1 > 0}"
          validateExpression={validateExpression}
          validationDelay={0}
          withoutBraces={withoutBraces}
        />
      )

      await waitFor(() =>
        expect(validateExpression).toHaveBeenCalledWith(
          '{Q1 > 0}',
          expect.any(AbortSignal),
          { withoutBraces: true }
        )
      )
    }
  )

  test('does not validate an empty value', async () => {
    const validateExpression = jest.fn()
    render(
      <ExpressionScriptEditor
        value="  "
        validateExpression={validateExpression}
        validationDelay={0}
        withoutBraces
      />
    )

    await new Promise((resolve) => setTimeout(resolve, 10))
    expect(validateExpression).not.toHaveBeenCalled()
  })
})
