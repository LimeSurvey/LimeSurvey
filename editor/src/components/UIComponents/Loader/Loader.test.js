import { render, screen } from '@testing-library/react'

import pluginManager from 'plugins/PluginManager'
import { PLUGIN_SLOTS } from 'plugins/slots'
import { Loader } from './Loader'

describe('Loader', () => {
  const originalT = globalThis.t

  beforeEach(() => {
    globalThis.t = (text) => text
  })

  afterEach(() => {
    globalThis.t = originalT
    pluginManager.plugins.delete(PLUGIN_SLOTS.LOADER_BRANDING)
  })

  test('shows only the ring by default, in the given size', () => {
    render(<Loader size={24} className="text-white" />)

    const ring = screen.getByTestId('loader-ring')
    expect(ring).toHaveAttribute('width', '24')
    expect(ring).toHaveClass('text-white')
    expect(screen.queryByRole('status')).toBeNull()
    expect(screen.queryByTestId('loader-branding')).toBeNull()
  })

  test('announces its label and shows the LimeSurvey branding', () => {
    render(<Loader showBranding label="Loading survey..." />)

    expect(screen.getByRole('status')).toHaveTextContent('Loading survey...')
    expect(screen.getByText('Powered by')).toBeInTheDocument()
  })

  test('a plugin can remove the branding', () => {
    pluginManager.plugins.set(PLUGIN_SLOTS.LOADER_BRANDING, () => null)
    render(<Loader showBranding label="Loading survey..." />)

    expect(screen.getByTestId('loader-ring')).toBeInTheDocument()
    expect(screen.queryByTestId('loader-branding')).toBeNull()
  })

  test('a plugin can replace the branding', () => {
    pluginManager.plugins.set(PLUGIN_SLOTS.LOADER_BRANDING, () => 'My brand')
    render(<Loader showBranding />)

    expect(screen.getByText('My brand')).toBeInTheDocument()
    expect(screen.queryByTestId('loader-branding')).toBeNull()
  })
})
