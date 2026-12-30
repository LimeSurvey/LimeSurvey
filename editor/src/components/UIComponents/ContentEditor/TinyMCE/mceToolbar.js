import {
  boldIcon,
  italicIcon,
  underlineIcon,
  verticalThreeDots,
} from './tinyMCEIcons'

export const mceToolbar = (editor) => {
  // The link button, its dialog and its right-click menu are TinyMCE's own, so
  // their texts are translated through TinyMCE: Without a language option, it
  // looks them up under 'en'
  editor.editorManager.addI18n('en', {
    'Insert/edit link': t('Insert/edit link'),
    'URL': t('URL'),
    'Text to display': t('Text to display'),
    'Title': t('Title'),
    'Open link in...': t('Open link in...'),
    'Current window': t('Current window'),
    'New window': t('New window'),
    'Save': t('Save'),
    'Cancel': t('Cancel'),
    'Close': t('Close'),
    'Link...': t('Link...'),
    'Remove link': t('Remove link'),
    'Open link': t('Open link'),
  })

  editor.ui.registry.addIcon('verticalThreeDots', verticalThreeDots)
  editor.ui.registry.addIcon('boldIcon', boldIcon)
  editor.ui.registry.addIcon('italicIcon', italicIcon)
  editor.ui.registry.addIcon('underlineIcon', underlineIcon)

  editor.ui.registry.addToggleButton('customItalic', {
    icon: 'italicIcon',
    onAction: (api) => {
      editor.execCommand('mceToggleFormat', !api.isActive(), 'italic')
    },
    onSetup: (api) => {
      api.setActive(editor.formatter.match('italic'))
      const changed = editor.formatter.formatChanged('italic', (state) =>
        api.setActive(state)
      )
      return () => changed.unbind()
    },
  })

  editor.ui.registry.addToggleButton('customBold', {
    icon: 'boldIcon',
    onAction: (api) => {
      editor.execCommand('mceToggleFormat', api.isActive(), 'bold')
    },
    onSetup: (api) => {
      api.setActive(editor.formatter.match('bold'))
      const changed = editor.formatter.formatChanged('bold', (state) =>
        api.setActive(state)
      )
      return () => changed.unbind()
    },
  })

  editor.ui.registry.addToggleButton('customUnderline', {
    icon: 'underlineIcon',
    onAction: (api) => {
      editor.execCommand('mceToggleFormat', !api.isActive(), 'underline')
    },
    onSetup: (api) => {
      api.setActive(editor.formatter.match('underline'))
      const changed = editor.formatter.formatChanged('underline', (state) =>
        api.setActive(state)
      )
      return () => changed.unbind()
    },
  })

  editor.ui.registry.addMenuButton('alignmentMenu', {
    icon: 'align-left',
    type: 'menubutton',
    fetch: (callback) => {
      callback([
        {
          type: 'menuitem',
          text: t('Align text left'),
          icon: 'align-left',
          onAction: () => {
            const selectedNode = editor.selection.getNode()
            if (selectedNode) {
              selectedNode.classList.remove('text-start')
              selectedNode.classList.remove('text-end')
              selectedNode.classList.remove('text-center')
              selectedNode.classList.add('text-start')
            }
            editor.focus()
          },
        },
        {
          type: 'menuitem',
          text: t('Align text center'),
          icon: 'align-center',
          onAction: () => {
            const selectedNode = editor.selection.getNode()
            if (selectedNode) {
              selectedNode.classList.remove('text-start')
              selectedNode.classList.remove('text-end')
              selectedNode.classList.remove('text-center')
              selectedNode.classList.add('text-center')
            }
            editor.focus()
          },
        },
        {
          type: 'menuitem',
          text: t('Align text right'),
          icon: 'align-right',
          onAction: () => {
            const selectedNode = editor.selection.getNode()
            if (selectedNode) {
              selectedNode.classList.remove('text-start')
              selectedNode.classList.remove('text-center')
              selectedNode.classList.remove('text-end')
              selectedNode.classList.add('text-end')
            }
            editor.focus()
          },
        },
      ])
    },
  })
}
