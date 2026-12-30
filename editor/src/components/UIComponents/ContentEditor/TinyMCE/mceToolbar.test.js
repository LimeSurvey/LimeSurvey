import { waitFor } from '@testing-library/react'

import { mceToolbar } from './mceToolbar'

// The texts and labels in TinyMCE's toolbar, dialogs and menus
const getShownTexts = () =>
  [...document.querySelectorAll('.tox *')]
    .flatMap((element) => [
      element.getAttribute('aria-label'),
      ...[...element.childNodes]
        .filter((node) => node.nodeType === Node.TEXT_NODE)
        .map((node) => node.data),
    ])
    .filter((text) => text?.trim())

describe('mceToolbar', () => {
  // The link texts are TinyMCE's own, so this uses the real TinyMCE: The test
  // also fails when an update of TinyMCE changes or adds a text
  test('Translates the link button, dialog and right-click menu', async () => {
    globalThis.t = (text) => `Translated: ${text}`
    // TinyMCE needs it while loading, so it is imported afterwards
    window.matchMedia = () => ({ matches: false })
    const { default: tinymce } = await import('tinymce')
    await import('tinymce/themes/silver')
    await import('tinymce/models/dom')
    await import('tinymce/icons/default')
    await import('tinymce/plugins/link')
    document.body.innerHTML = '<div id="title"><a href="#">Menu</a></div>'

    const [editor] = await tinymce.init({
      selector: '#title',
      inline: true,
      menubar: false,
      license_key: 'gpl',
      skin: false,
      plugins: ['link'],
      toolbar: 'link',
      setup: mceToolbar,
    })
    editor.ui.show()
    editor.selection.select(editor.dom.select('a')[0])
    editor.execCommand('mceLink')
    // Opens the list of windows as well, so that all texts are shown
    await waitFor(() => document.querySelector('.tox-listbox').click())
    await waitFor(() => expect(getShownTexts().join()).toContain('New window'))

    // The right-click menu can't be opened here, so its items are looked up
    const { menuItems } = editor.ui.registry.getAll()
    const menuTexts = [
      menuItems.link,
      menuItems.unlink,
      menuItems.openlink,
    ].map(({ text }) => tinymce.translate(text))

    expect(
      [...getShownTexts(), ...menuTexts].filter(
        (text) => !text.startsWith('Translated: ')
      )
    ).toEqual([])
  })
})
