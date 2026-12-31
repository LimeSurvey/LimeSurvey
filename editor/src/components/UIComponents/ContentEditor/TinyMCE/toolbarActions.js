import { format } from 'util'

import { decodeHtml, L10ns, RemoveHTMLTagsInString } from 'helpers'
import { PLACEHOLDER_AREAS } from 'providers/PlaceholderArea'

const getPreviousAnswerFields = (codeToQuestion, questionNumber, language) => {
  const previousAnswerFields = []
  if (!questionNumber) {
    return previousAnswerFields
  }

  const entries = Object.entries(codeToQuestion ?? {})

  for (let i = 0; i < entries.length; i++) {
    const [, { question }] = entries[i]

    if (question.questionNumber >= questionNumber) {
      // we don't break because codeToQuestion is an object, so it the questions might not be sorted by questionNumber
      continue
    }

    const questionTitle = RemoveHTMLTagsInString(
      L10ns({ prop: 'question', language, l10ns: question.l10ns })
    )

    if (question.subquestions?.length) {
      question.subquestions.map((subquestion, index) => {
        const subquestionTitle =
          RemoveHTMLTagsInString(
            L10ns({
              prop: 'question',
              language,
              l10ns: subquestion.l10ns,
            })
          ) || `A${index}`

        previousAnswerFields.push({
          title: `${question.title}: [${subquestionTitle}] ${questionTitle}`,
          value: `{${question.title}_${subquestion.title}.shown}`,
        })
      })
    }

    previousAnswerFields.push({
      title: `${question.title}: ${questionTitle}`,
      value: `{${question.title}.shown}`,
    })
  }

  return previousAnswerFields
}

export const getPlaceholderItems = (
  editor,
  {
    type = PLACEHOLDER_AREAS.QUESTION,
    questionNumber,
    codeToQuestion,
    attributeDescriptions,
    language,
  } = {}
) => {
  const isSurveyArea = type === PLACEHOLDER_AREAS.SURVEY

  const participantAttributes = Object.entries(attributeDescriptions ?? {}).map(
    ([key, value]) => ({
      type: 'menuitem',
      text: format(
        t('Participant attribute: %s'),
        value.description ? value.description : key
      ),
      onAction: () => editor.insertContent(`${`{TOKEN:${key.toUpperCase()}}`}`),
    })
  )

  const previousAnswerItems = isSurveyArea
    ? []
    : getPreviousAnswerFields(codeToQuestion, questionNumber, language).map(
        (answerField) => ({
          type: 'menuitem',
          text: decodeHtml(answerField.title),
          onAction: () => editor.insertContent(`${answerField.value}`),
        })
      )

  const questionItems = isSurveyArea
    ? []
    : [
        {
          type: 'menuitem',
          text: t('Question ID'),
          onAction: () => editor.insertContent('{QID} '),
        },
        {
          type: 'menuitem',
          text: t('Question group ID'),
          onAction: () => editor.insertContent('{GID} '),
        },
      ]

  const adminItems = isSurveyArea
    ? [
        {
          type: 'menuitem',
          text: t('Name of the survey administrator'),
          onAction: () => editor.insertContent('{ADMINNAME} '),
        },
        {
          type: 'menuitem',
          text: t('Email address of the survey administrator'),
          onAction: () => editor.insertContent('{ADMINEMAIL} '),
        },
      ]
    : []

  return [
    {
      type: 'menuitem',
      text: t('Participant email address'),
      onAction: () => editor.insertContent('{TOKEN:EMAIL} '),
    },
    {
      type: 'menuitem',
      text: t('Participant first name'),
      onAction: () => editor.insertContent('{TOKEN:FIRSTNAME} '),
    },
    {
      type: 'menuitem',
      text: t('Participant last name'),
      onAction: () => editor.insertContent('{TOKEN:LASTNAME} '),
    },
    ...participantAttributes,
    ...questionItems,
    {
      type: 'menuitem',
      text: t('Survey ID'),
      onAction: () => editor.insertContent('{SID} '),
    },
    {
      type: 'menuitem',
      text: t('Survey expiration date'),
      onAction: () => editor.insertContent('{EXPIRY} '),
    },
    ...adminItems,
    ...(previousAnswerItems.length
      ? [
          { text: t('Fields based on previous answers'), type: 'separator' },
          ...previousAnswerItems,
        ]
      : []),
  ]
}

export const toolbarActions = (
  editor,
  openHtmlEditorRef,
  placeholdersRef = {},
  openScriptEditorRef = {}
) => {
  editor.ui.registry.addMenuButton('toolbarActions', {
    icon: 'verticalThreeDots',
    type: 'menubutton',
    fetch: (callback) => {
      callback([
        { type: 'separator', text: t('Font size'), postRerender: true },
        {
          type: 'menuitem',
          text: t('Small'),
          onAction: () => editor.execCommand('FormatBlock', false, 'h3'),
        },
        {
          type: 'menuitem',
          text: t('Medium'),
          onAction: () => editor.execCommand('FormatBlock', false, 'h2'),
        },
        {
          type: 'menuitem',
          text: t('Large'),
          onAction: () => editor.execCommand('FormatBlock', false, 'h1'),
        },
        { type: 'separator' },
        { type: 'separator', text: t('Actions') },
        {
          text: t('Edit as HTML'),
          type: 'menuitem',
          onAction: () => {
            openHtmlEditorRef.current()
          },
        },
        // Only for editors that pass a script editor (the question title)
        ...(openScriptEditorRef.current
          ? [
              {
                text: t('Edit as JavaScript'),
                type: 'menuitem',
                onAction: () => {
                  openScriptEditorRef.current()
                },
              },
            ]
          : []),
        {
          text: t('Placeholder fields'),
          type: 'nestedmenuitem',
          getSubmenuItems: () =>
            getPlaceholderItems(editor, placeholdersRef.current),
        },
      ])
    },
  })
}
