import React from 'react'

import { MeatballMenu } from 'components/MeatballMenu/MeatballMenu'

/** Class of the core action the extra actions are placed before */
const DELETE_RESPONSE_ACTION_CLASS = 'delete-response-action'

/**
 * Get the valid extra actions of a response. A failing plugin adds none, so it can't break the table.
 *
 * @param {function(object): object[]} getExtraActions Returns the extra actions of a response
 * @param {object} response The response of the row
 * @returns {object[]} Menu items with a label and a click handler
 */
const getValidExtraActions = (getExtraActions, response) => {
  if (typeof getExtraActions !== 'function') {
    return []
  }
  let actions
  try {
    actions = getExtraActions(response)
  } catch (error) {
    // eslint-disable-next-line no-console
    console.error('Extra response actions could not be added', error)
    return []
  }
  return Array.isArray(actions)
    ? actions.filter(
        (item) => item?.label && typeof item.onClick === 'function'
      )
    : []
}

/**
 * The "Response actions" menu of a response in the responses table.
 *
 * Extra actions of plugins (see useExtraResponseActions) are shown before deleting the response,
 * or at the end if there is no delete action.
 */
export const ResponseActionsMenu = ({
  items,
  response,
  getExtraActions,
  ...menuProps
}) => {
  const extraActions = getValidExtraActions(getExtraActions, response)
  if (!extraActions.length) {
    return <MeatballMenu items={items} {...menuProps} />
  }
  const deleteIndex = items.findIndex(
    (item) => item.className === DELETE_RESPONSE_ACTION_CLASS
  )
  const insertIndex = deleteIndex === -1 ? items.length : deleteIndex
  const allItems = [
    ...items.slice(0, insertIndex),
    ...extraActions,
    ...items.slice(insertIndex),
  ]
  return <MeatballMenu items={allItems} {...menuProps} />
}
