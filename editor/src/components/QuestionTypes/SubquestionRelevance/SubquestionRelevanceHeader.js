import { useId, useRef, useState } from 'react'
import classNames from 'classnames'
import { Overlay, Popover } from 'react-bootstrap'

import { CloseIcon, ExternalLinkIcon } from 'components/icons'

export const RELEVANCE_HELP_URL =
  'https://www.limesurvey.org/manual/ExpressionScript_examples#Relevance'

const RELEVANCE_EXAMPLE = 'Q1_SQ001 == "Y"'

export const SubquestionRelevanceHeader = ({ className = '' }) => {
  const [isHelpOpen, setIsHelpOpen] = useState(false)
  const target = useRef(null)
  const content = useRef(null)
  const titleId = useId()

  const [exampleBefore, exampleAfter = ''] = t('Example: %s').split('%s')
  const [filterBefore, filterTerm = '', filterAfter = ''] = t(
    'To show only the options checked in another question, use %sArray filter%s in Question settings › Advanced › Logic. No equation needed.'
  ).split('%s')

  const closeHelp = (returnFocus = true) => {
    setIsHelpOpen(false)
    if (returnFocus) target.current?.focus()
  }

  return (
    <div className={classNames('subquestion-relevance-header', className)}>
      <span>{t('Relevance equation')}</span>
      <button
        ref={target}
        type="button"
        className={classNames('subquestion-relevance-help-button', {
          active: isHelpOpen,
        })}
        aria-label={t('Help for Relevance equation')}
        aria-expanded={isHelpOpen}
        onClick={() => (isHelpOpen ? closeHelp() : setIsHelpOpen(true))}
      >
        <i className="ri-information-line" aria-hidden="true" />
      </button>
      <Overlay
        target={target.current}
        show={isHelpOpen}
        placement="bottom-end"
        rootClose
        onHide={(e) => closeHelp(e?.type === 'keyup')}
        onEntered={() => content.current?.focus()}
      >
        <Popover
          className="subquestion-relevance-help"
          role="dialog"
          aria-labelledby={titleId}
        >
          <Popover.Body className="d-flex">
            <i
              className="ri-information-fill subquestion-relevance-help-icon"
              aria-hidden="true"
            />
            <div
              ref={content}
              tabIndex={-1}
              className="subquestion-relevance-help-content"
            >
              <p id={titleId} className="subquestion-relevance-help-title">
                {t('Relevance equation')}
              </p>
              <p>
                {t(
                  'Shows or hides this subquestion. When the equation’s condition is not met, the subquestion is hidden and its answer is cleared.'
                )}
              </p>
              <p>{t('“1” means “always show”. That’s the default.')}</p>
              <p className="mb-0">
                {exampleBefore}
                <code className="subquestion-relevance-help-example">
                  {RELEVANCE_EXAMPLE}
                </code>
                {exampleAfter}
              </p>
              <p>
                {t('shows this subquestion only if SQ001 was checked in Q1.')}
              </p>
              <p>
                {filterBefore}
                <strong>{filterTerm}</strong>
                {filterAfter}
              </p>
              <p>
                {t(
                  'If all subquestions are hidden, the question is hidden too.'
                )}
              </p>
              <a
                href={RELEVANCE_HELP_URL}
                target="_blank"
                rel="noopener noreferrer"
                className="subquestion-relevance-help-link"
                aria-label={t(
                  'Learn more about relevance equation (opens in new tab)'
                )}
              >
                {t('Learn more about relevance equation')}
                <ExternalLinkIcon className="fill-current" />
              </a>
            </div>
            <button
              type="button"
              className="subquestion-relevance-help-close"
              aria-label={t('Close')}
              onClick={() => closeHelp()}
            >
              <CloseIcon className="fill-current" />
            </button>
          </Popover.Body>
        </Popover>
      </Overlay>
    </div>
  )
}
