import { useEffect, useMemo, useRef, useState } from 'react'
import { useParams } from 'react-router-dom'
import classNames from 'classnames'

import { queryClient } from 'queryClient'
import { useAppState, useBuffer, useErrors, useShowScriptEdit } from 'hooks'
import {
  isTrue,
  L10ns,
  createBufferOperation,
  decodeHTMLEntities,
  Entities,
  getQuestionPreviewUrl,
  hasTempId,
  STATES,
} from 'helpers'
import { ContentEditor } from 'components/UIComponents'
import { ArrowRightIcon } from 'components/icons'
import {
  hasOwnQuestionCondition,
  hasQuestionCondition,
} from 'components/ConditionDesigner/utils'
import { getPlaceholdersConfig } from 'shared/getPlaceholdersConfig'

import { TestValidation } from './QuestionSchema'
import { QuestionScriptModal } from './QuestionScriptModal'
import { useSaveQuestionScripts } from './useSaveQuestionScripts'

export const QuestionHeader = ({
  handleUpdate,
  language,
  question,
  onError = () => {},
  isFocused = false,
  questionNumber,
  setIsTitleFocused,
}) => {
  const { addToBuffer } = useBuffer()
  const { surveyId } = useParams()
  const [errors, setErrors] = useState('')
  const { getError } = useErrors()

  const titleRef = useRef(null)
  const [codeToQuestion] = useAppState(STATES.CODE_TO_QUESTION)
  const [attributeDescriptions] = useAppState(STATES.ATTRIBUTE_DESCRIPTIONS)
  const [allLanguages] = useAppState(STATES.ALL_AVAILABLE_LANGUAGES)
  const [userDetails] = useAppState(STATES.USER_DETAIL)
  const [hasScriptUpdatePermission] = useAppState(
    STATES.HAS_SCRIPT_UPDATE_PERMISSION
  )
  const showScriptEdit = useShowScriptEdit()
  const { saveScripts, getServerScript, serverSameScript } =
    useSaveQuestionScripts(question, handleUpdate)
  const [showScriptModal, setShowScriptModal] = useState(false)

  const focusTitle = useMemo(
    () => isFocused && hasTempId(question.qid),
    [isFocused]
  )

  const updateTitle = (updated) => {
    if (!question.l10ns[language]) {
      question.l10ns[language] = {}
    }

    question.l10ns[language].question = updated.question

    const operation = createBufferOperation(question.qid)
      .questionL10n()
      .update({ [language]: { question: updated.question } })

    handleUpdate({ question })
    addToBuffer(operation)
  }

  const updateDescription = (updated) => {
    if (!question.l10ns[language]) {
      question.l10ns[language] = {}
    }

    question.l10ns[language].help = updated.help
    const operation = createBufferOperation(question.qid)
      .questionL10n()
      .update({ [language]: { help: updated.help } })

    handleUpdate({ question })
    addToBuffer(operation)
  }

  const getSurveyLanguages = () => {
    const survey = queryClient.getQueryData([STATES.SURVEY])?.survey
    const languageNames = allLanguages?.[userDetails?.lang]
    const codes = [
      survey?.language || language,
      ...(survey?.additionalLanguages?.split(' ').filter(Boolean) || []),
    ]

    return codes.map((code) => ({
      code,
      label: decodeHTMLEntities(languageNames?.[code]?.description || code),
    }))
  }

  const scriptLanguages = showScriptModal ? getSurveyLanguages() : []
  const scripts = Object.fromEntries(
    scriptLanguages.map(({ code }) => [
      code,
      question.l10ns?.[code]?.script || '',
    ])
  )
  const serverScripts = Object.fromEntries(
    scriptLanguages.map(({ code }) => [code, getServerScript(code)])
  )

  useEffect(() => {
    onError(errors)
  }, [errors, onError])

  const questionTitle = L10ns({
    prop: 'question',
    language,
    l10ns: question.l10ns,
  })

  const questionDescription = L10ns({
    prop: 'help',
    language,
    l10ns: question.l10ns,
  })

  const { questionTitlePlaceholder } = getPlaceholdersConfig()

  return (
    <div
      data-testid="question-header"
      className="question-header d-flex flex-row"
    >
      <div className="questoin-header-title-container d-flex flex-column">
        <div className="question-title question-title-row d-flex align-items-center">
          <div className="question-number d-flex align-items-center">
            <div data-testid="question-number">{questionNumber}</div>
            <ArrowRightIcon className="text-primary fill-current" />
          </div>
          <h2
            className="title-default-heading"
            data-error={getError(question.qid, Entities.questionL10n)}
          >
            <ContentEditor
              id={`question-title-${question.qid}`}
              testId="question-content-editor"
              className={classNames(
                question.attributes?.cssclass?.value,
                { 'error-focus': errors },
                'question-title'
              )}
              innerRef={titleRef}
              placeholder={questionTitlePlaceholder}
              showToolbar={true}
              update={(question) => updateTitle({ question })}
              value={questionTitle}
              testValidation={TestValidation}
              setErrors={setErrors}
              language={language}
              replaceVariables={true}
              noPermissionDisabled={true}
              showToolTip={false}
              focus={focusTitle}
              onFocus={() => setIsTitleFocused(true)}
              onBlur={() => setIsTitleFocused(false)}
              questionNumber={questionNumber}
              codeToQuestion={codeToQuestion}
              attributeDescriptions={attributeDescriptions}
              onOpenScriptEditor={
                showScriptEdit ? () => setShowScriptModal(true) : undefined
              }
            />
          </h2>
          <div
            style={{ display: 'contents' }}
            onClick={(event) => event.stopPropagation()}
            onMouseDown={(event) => event.stopPropagation()}
            onPointerDown={(event) => event.stopPropagation()}
            onTouchStart={(event) => event.stopPropagation()}
          >
            <QuestionScriptModal
              show={showScriptModal}
              onClose={() => setShowScriptModal(false)}
              languages={scriptLanguages}
              scripts={scripts}
              sameScript={Boolean(question.sameScript)}
              serverScripts={serverScripts}
              serverSameScript={serverSameScript}
              readOnly={!hasScriptUpdatePermission}
              getPreviewUrl={(previewLanguage) =>
                getQuestionPreviewUrl({
                  surveyId,
                  question,
                  language: previewLanguage,
                })
              }
              previewWindowName={`question-preview-${question.qid}`}
              canPreview={
                !hasTempId(question.qid?.toString()) &&
                !hasTempId(question.gid?.toString())
              }
              onSave={saveScripts}
            />
          </div>
          {hasOwnQuestionCondition(question) ? (
            <span
              className="ms-2 condition-badge"
              onClick={() => {
                const scrollInterval = setInterval(() => {
                  if (
                    window.location.href.includes(`?question=${question.qid}`)
                  ) {
                    const target = document.querySelector('#condition-designer')
                    if (target) {
                      target.scrollIntoView({
                        behavior: 'smooth',
                        block: 'start',
                      })
                      clearInterval(scrollInterval)
                    }
                  }
                }, 100)
              }}
              style={{ cursor: 'pointer' }}
            >
              C
            </span>
          ) : (
            hasQuestionCondition(question) && (
              <span className="ms-2 condition-badge">C</span>
            )
          )}
          {isTrue(question.mandatory) ? (
            <span className="ms-2" style={{ fontSize: '24px' }}>
              *
            </span>
          ) : (
            ''
          )}
        </div>
        <div
          className={classNames(
            'question-description d-flex align-items-center'
          )}
        >
          <ContentEditor
            id={`question-help-description-${question.qid}`}
            className="question-description-content-editor"
            testId={'question-help-description-content-editor'}
            placeholder={t('Optional help description')}
            update={(help) => updateDescription({ help })}
            value={questionDescription}
            noPermissionDisabled={true}
            showToolTip={false}
          />
        </div>
      </div>
    </div>
  )
}
