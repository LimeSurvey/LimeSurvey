import { labelConditionPopup } from './conditionAlertHelpers'

describe('labelConditionPopup', () => {
  const createPopup = (content) => {
    const popup = document.createElement('div')
    popup.setAttribute('aria-labelledby', 'swal2-title')
    popup.setAttribute('aria-describedby', 'swal2-html-container')
    popup.setAttribute('aria-live', 'assertive')
    popup.innerHTML = content
    return popup
  }

  test('Should name the popup after its title and describe it by its message', () => {
    const popup = createPopup(
      '<div class="condition-designer-overlay-title"><h2>Confirm</h2></div>' +
        '<p class="condition-designer-overlay-message">Are you sure?</p>'
    )

    labelConditionPopup(popup)

    const title = popup.querySelector('h2')
    const message = popup.querySelector('.condition-designer-overlay-message')
    expect(title.id).toBeTruthy()
    expect(popup).toHaveAttribute('aria-labelledby', title.id)
    expect(popup).toHaveAttribute('aria-describedby', message.id)
    expect(popup).not.toHaveAttribute('aria-live')
  })

  test('Should not describe a popup without a message by its whole content', () => {
    const popup = createPopup(
      '<div class="condition-designer-overlay-title"><h2>Confirm</h2></div>'
    )

    labelConditionPopup(popup)

    expect(popup).not.toHaveAttribute('aria-describedby')
  })
})
