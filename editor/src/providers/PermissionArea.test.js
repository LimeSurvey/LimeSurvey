import { screen } from '@testing-library/react'

import 'tests/mocks'
import { renderWithProviders, setAppState } from 'tests/testUtils'
import { STATES } from 'helpers'
import { Input } from 'components/UIComponents/Input/Input'
import { Select } from 'components/UIComponents/Select/Select'

import { PermissionArea } from './PermissionArea'

const SETTINGS = STATES.HAS_SURVEY_SETTINGS_UPDATE_PERMISSION
const CONTENT = STATES.HAS_SURVEY_UPDATE_PERMISSION

describe('PermissionArea', () => {
  afterEach(async () => {
    await setAppState(CONTENT, true)
    await setAppState(SETTINGS, true)
  })

  const renderFields = async () => {
    await renderWithProviders(
      <div>
        <PermissionArea permission={SETTINGS}>
          <Input dataTestId="settings-input" noPermissionDisabled />
        </PermissionArea>
        <Input dataTestId="content-input" noPermissionDisabled />
      </div>
    )
    await setAppState(CONTENT, false)
    await setAppState(SETTINGS, true)
  }

  test('Should lock a field by the permission of its area', async () => {
    await renderFields()

    expect(screen.getByTestId('settings-input')).not.toHaveAttribute('readonly')
  })

  test('Should lock a field outside any area by the content permission', async () => {
    await renderFields()

    expect(screen.getByTestId('content-input')).toHaveAttribute('readonly')
  })

  test('Should lock a select by the permission of its area', async () => {
    await renderWithProviders(
      <PermissionArea permission={SETTINGS}>
        <Select options={[{ value: '1', label: 'One' }]} noPermissionDisabled />
      </PermissionArea>
    )
    await setAppState(CONTENT, true)
    await setAppState(SETTINGS, false)

    expect(document.querySelector('.select-component input')).toBeDisabled()
  })
})
