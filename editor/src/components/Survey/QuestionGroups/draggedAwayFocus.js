import { createContext, useContext, useRef } from 'react'

export const DraggedAwayFocusContext = createContext({ current: null })

/**
 * Tells a focused group or question that is mounted again after a reorder
 * unloaded it not to scroll to itself.
 *
 * @param {string} key The focus key: a question id, or `group-<gid>`.
 * @param {number|undefined} sidebarJump The current sidebar jump, a newer one
 *   scrolls again.
 * @returns {{current: boolean}} Whether to skip the scroll of the mount.
 */
export const useSkipScrollOnRemount = (key, sidebarJump) => {
  const draggedAway = useContext(DraggedAwayFocusContext).current
  return useRef(
    draggedAway?.key === key && draggedAway?.sidebarJump === sidebarJump
  )
}
