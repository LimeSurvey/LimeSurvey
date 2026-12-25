import { useQuery } from '@tanstack/react-query'
import { cloneDeep } from 'lodash'
import { useLocation, useNavigate } from 'react-router-dom'

import { getQuestionTypeInfo } from 'components'
import { EntitiesType, STATES } from 'helpers'
import { queryClient } from 'queryClient'

export const useFocused = (focused, groupIndex, questionIndex) => {
  const navigate = useNavigate()
  const location = useLocation()

  const { data } = useQuery({
    queryKey: [STATES.FOCUSED_ENTITY],
    queryFn: () => {
      return {
        focused,
        groupIndex,
        questionIndex,
      }
    },
    staleTime: Infinity,
    meta: {
      persist: true,
    },
  })

  const setFocused = (
    focusElement,
    groupIndex,
    questionIndex,
    unfocus = true,
    sidebarJump
  ) => {
    const previous = queryClient.getQueryData([STATES.FOCUSED_ENTITY])
    if (unfocus) unFocus()

    const focused = cloneDeep(focusElement) || {}
    // Editing the focused entity must not count as a new jump.
    const isSameEntity =
      previous?.focused?.qid === focused.qid &&
      previous?.focused?.gid === focused.gid
    const jump =
      sidebarJump ?? (isSameEntity ? previous?.sidebarJump : undefined)

    const newParams = buildFocusParams(
      location.search,
      focused,
      groupIndex,
      questionIndex
    )
    const newSearch = newParams.toString()

    navigate({ pathname: location.pathname, search: newSearch })

    queryClient.setQueryData([STATES.FOCUSED_ENTITY], {
      focused,
      groupIndex,
      questionIndex,
      sidebarJump: jump,
    })
  }

  const unFocus = () => {
    navigate(location.pathname)
    return queryClient.setQueryData([STATES.FOCUSED_ENTITY], {})
  }

  const buildFocusParams = (
    currentSearch,
    focused,
    groupIndex,
    questionIndex
  ) => {
    const params = new URLSearchParams(currentSearch)

    const focusKeys = [
      EntitiesType.question,
      EntitiesType.group,
      EntitiesType.welcomeScreen,
      EntitiesType.endScreen,
    ]
    focusKeys.forEach((key) => params.delete(key))

    if (questionIndex !== undefined) {
      params.set(EntitiesType.question, focused.qid)
    } else if (groupIndex !== undefined) {
      params.set(EntitiesType.group, focused.gid)
    } else if (
      focused.info?.type === getQuestionTypeInfo().WELCOME_SCREEN.type
    ) {
      params.set(EntitiesType.welcomeScreen, 'true')
    } else if (focused.info?.type === getQuestionTypeInfo().END_SCREEN.type) {
      params.set(EntitiesType.endScreen, 'true')
    }

    return params
  }

  return {
    setFocused,
    // A new value on every sidebar click, so selecting the focused entity
    // again still scrolls to it.
    jumpTo: (focusElement, groupIndex, questionIndex) =>
      setFocused(
        focusElement,
        groupIndex,
        questionIndex,
        true,
        performance.now()
      ),
    unFocus,
    focused: data?.focused || {},
    ...data,
  }
}
