import 'tests/mocks'
import React from 'react'
import { render, screen } from '@testing-library/react'

import { getLocationAttributes } from 'components/QuestionSettings/attributes/getLocationAttributes'

import { MapQuestion } from './MapQuestion'

jest.mock('shared/mapServices', () => ({
  ...jest.requireActual('shared/mapServices'),
  MapBaseLayer: ({ service }) => <div data-testid="tiles">{service}</div>,
}))

const renderMap = (attributes) =>
  render(<MapQuestion question={{ attributes }} />)

describe('MapQuestion', () => {
  test('Should draw the tiles of the saved service', () => {
    renderMap({ location_mapservice: { '': '200' } })
    expect(screen.getByTestId('tiles').textContent).toBe('200')
  })

  test('Should use OpenStreetMap without a saved service', () => {
    renderMap({})
    expect(screen.getByTestId('tiles').textContent).toBe('100')
  })

  test('Should embed Google Maps without tiles', () => {
    const { container } = renderMap({ location_mapservice: { '': '1' } })
    expect(screen.queryByTestId('tiles')).toBeNull()
    expect(container.querySelector('iframe').src).toContain('google.com')
  })

  test('Should offer Google Maps and OpenStreetMap in the settings', () => {
    const { toggleOptions, defaultValue } =
      getLocationAttributes().USE_MAPPING_SERVICE.props
    expect(toggleOptions.map((option) => option.value)).toEqual(['1', '100'])
    expect(defaultValue).toBe('100')
  })
})
