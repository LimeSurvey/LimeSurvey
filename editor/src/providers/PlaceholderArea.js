import { createContext, useContext, useMemo } from 'react'

export const PLACEHOLDER_AREAS = {
  SURVEY: 'survey',
  QUESTION: 'question',
}

const PlaceholderAreaContext = createContext({
  type: PLACEHOLDER_AREAS.QUESTION,
})

/**
 * Marks an area of the editor whose rich text fields offer the placeholders
 * of that context in their "Placeholder fields" menu.
 * @param {Object} props Component properties.
 * @param {string} props.type The context, from PLACEHOLDER_AREAS.
 * @param {number} [props.questionNumber] The question's number, to offer the answers of the questions before it.
 * @param {React.ReactNode} props.children The area's content.
 * @returns {JSX.Element} The area.
 */
export const PlaceholderArea = ({ type, questionNumber, children }) => {
  const value = useMemo(
    () => ({ type, questionNumber }),
    [type, questionNumber]
  )

  return (
    <PlaceholderAreaContext.Provider value={value}>
      {children}
    </PlaceholderAreaContext.Provider>
  )
}

/**
 * Returns the placeholder context of the enclosing area.
 * @returns {{type: string, questionNumber?: number}} The context.
 */
export const usePlaceholderArea = () => useContext(PlaceholderAreaContext)
