// placeholder.js
// Utility functions for managing and formatting question placeholders
// within the context of a survey.

export const extractPlaceholders = (text) => {
  return (text.match(/{([^}]+)}/g) || []).map((match) =>
    match.slice(1, -1).replace(/TOKEN:/g, '')
  )
}

export const getQuestionPlaceholders = (language, question) => {
  const questionText = question?.l10ns?.[language]?.question
  return questionText ? extractPlaceholders(questionText) : []
}

export const isPlaceholderInUse = (language, question, placeholderKey) => {
  return getQuestionPlaceholders(language, question).includes(placeholderKey)
}

// Placeholders are highlighted with a <badge> tag so researchers can see at a
// glance that a question or answer uses one. See the `badge` rule in
// themes/contenteditor/content-editor.scss for the styling.
const PLACEHOLDER_REGEX = /(\{[^{}]+\})/g
const PLACEHOLDER_BADGE_REGEX = /<badge>(\{[^{}]+\})<\/badge>/g

export const wrapPlaceholdersInBadges = (text = '') => {
  return removePlaceholderBadges(text).replace(
    PLACEHOLDER_REGEX,
    '<badge>$1</badge>'
  )
}

export const removePlaceholderBadges = (text = '') => {
  return text.replace(PLACEHOLDER_BADGE_REGEX, '$1')
}

const EXPRESSION_REGEX = /\{(?!\s)[^{}]*(?<!\s)\}/g
const ENTITIES = { '&': '&amp;', '<': '&lt;', '>': '&gt;' }
const CHARS = { '&amp;': '&', '&lt;': '<', '&gt;': '>' }

// Quoted values can use any attribute name. Require known names for unquoted
// and boolean attributes to distinguish comparisons such as {Q1 <b and Q2 > 3}.
const TAG_NAMES = 'a|b|br|div|em|font|i|img|p|s|small|span|strong|sub|sup|u'
const ATTRIBUTE_NAMES =
  'align|alt|border|class|color|dir|download|face|height|hidden|href|id|lang|name|rel|size|src|style|target|title|width|(?:aria|data)-[\\w-]+'
const QUOTED_ATTRIBUTE = `[^\\s"'<>/=]+\\s*=\\s*(?:"[^"<>]*"|'[^'<>]*')`
const UNQUOTED_ATTRIBUTE = `(?:${ATTRIBUTE_NAMES})(?:\\s*=\\s*[^\\s"'<>=\`]+)?`
const HTML_TAG_REGEX = new RegExp(
  `(<\\/?(?:${TAG_NAMES})(?:\\s+(?:${QUOTED_ATTRIBUTE}|${UNQUOTED_ATTRIBUTE}))*\\s*\\/?>)`,
  'i'
)
const OPERATOR_REGEX = /&(?![a-z][a-z\d]*;|#\d+;|#x[\da-f]+;)|<|>/gi

export const encodeExpressionsForEditor = (text = '') =>
  text.replace(EXPRESSION_REGEX, (expression) =>
    expression
      .split(HTML_TAG_REGEX)
      .map((part, index) =>
        index % 2
          ? part
          : part.replace(OPERATOR_REGEX, (char) => ENTITIES[char])
      )
      .join('')
  )

export const decodeExpressionsFromEditor = (text = '') =>
  text.replace(EXPRESSION_REGEX, (expression) =>
    expression.replace(/&(?:lt|gt|amp);/g, (entity) => CHARS[entity])
  )
