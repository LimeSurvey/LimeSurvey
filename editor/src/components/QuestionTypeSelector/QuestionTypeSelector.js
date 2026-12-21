import React, { useEffect, useRef, useState } from 'react'
import classNames from 'classnames'

import { SearchIcon } from 'components/icons'
import { Input } from 'components/UIComponents'

import { getQuestionItemsList } from './constants'
import { useAppState } from 'hooks'
import { STATES } from 'helpers'

/**
 * Lists the question types grouped by category, with a search field.
 * The arrow keys move the focus between the question types.
 * @param {Object} props
 * @param {Function} props.callBack Called with {type, questionThemeName} of the selected item
 * @param {boolean} props.disableAddingQuestions Whether the items can't be selected
 * @param {boolean} props.attributeTypeSelector Whether the selector is shown in the question settings
 * @param {string} [props.onlyType] Lists only the themes of this question type, e.g. in an active survey
 * @param {React.ReactNode} [props.actions] Buttons shown next to the search field
 * @returns {JSX.Element} The question type selector.
 */
export const QuestionTypeSelector = ({
  callBack,
  disableAddingQuestions = false,
  attributeTypeSelector = false,
  onlyType,
  actions = null,
}) => {
  const [hasCreatePermission] = useAppState(
    STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION
  )
  // In the inserter, adding a question needs the content create permission.
  // The question type setting locks its field itself.
  const canAddQuestions = attributeTypeSelector || hasCreatePermission
  const [searchTerm, setSearchTerm] = useState('')
  const searchInputRef = useRef(null)
  const containerRef = useRef(null)

  const filteredItemsLists = (
    canAddQuestions ? getQuestionItemsList() : []
  ).reduce((result, currentItem) => {
    const filteredItems = currentItem.items.filter(
      (item) =>
        item.label.toLowerCase().includes(searchTerm.toLowerCase()) &&
        !item.hidden &&
        (!onlyType || item.value === onlyType)
    )

    if (filteredItems.length) {
      result.push({
        title: currentItem.title,
        icon: currentItem.icon,
        items: filteredItems,
      })
    }

    return result
  }, [])

  useEffect(() => {
    searchInputRef.current?.focus({ preventScroll: true })
  }, [])

  const handleKeyDown = (event) => {
    if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') {
      return
    }

    const items = Array.from(
      containerRef.current?.querySelectorAll('.question-type-item:enabled') ||
        []
    )
    const index = items.indexOf(document.activeElement)

    if (event.key === 'ArrowDown' && items.length) {
      event.preventDefault()
      items[Math.min(index + 1, items.length - 1)].focus()
    } else if (event.key === 'ArrowUp' && index > 0) {
      event.preventDefault()
      items[index - 1].focus()
    } else if (event.key === 'ArrowUp' && index === 0) {
      event.preventDefault()
      searchInputRef.current?.focus()
    }
  }

  return (
    <div
      ref={containerRef}
      onKeyDown={handleKeyDown}
      className={classNames('question-type-selector', {
        'question-type-selector--attribute': attributeTypeSelector,
        'border border-primary rounded border-2 shadow-sm position-relative':
          attributeTypeSelector,
      })}
    >
      {canAddQuestions && (
        <div className="question-type-selector__toolbar">
          <label htmlFor="question-type-search" className="visually-hidden">
            {t('Search for a question type')}
          </label>
          <Input
            value={searchTerm}
            placeholder={t('Search for a question type...')}
            id="question-type-search"
            inputRef={searchInputRef}
            dataTestId={'question-type-search'}
            leftIcons={
              <span aria-hidden="true" className="d-flex">
                <SearchIcon />
              </span>
            }
            onChange={(e) => setSearchTerm(e.target.value)}
            inputClass="question-inserter-search"
            className="question-type-selector__search"
            autoComplete={false}
          />
          {actions && (
            <div className="question-type-selector__actions">{actions}</div>
          )}
        </div>
      )}
      <div className="question-type-grid">
        {filteredItemsLists.map((list) => (
          <section className="question-type-category" key={list.title}>
            <h3 className="question-type-category__title">
              <span aria-hidden="true">{list.icon}</span>
              {list.title}
            </h3>
            <ul className="question-type-category__items">
              {list.items.map((listItem) => (
                <li key={listItem.theme}>
                  <button
                    type="button"
                    className="question-type-item"
                    disabled={disableAddingQuestions}
                    onClick={() =>
                      callBack({
                        type: listItem.value,
                        questionThemeName: listItem.theme,
                      })
                    }
                    data-testid={`question-type-${listItem.theme}`}
                    id={`question-type-${listItem.theme}-item`}
                  >
                    <span
                      data-testid="question-type-selector-label"
                      id={`question-type-${listItem.theme}-item-span`}
                    >
                      {listItem.label}
                    </span>
                  </button>
                </li>
              ))}
            </ul>
          </section>
        ))}
      </div>
    </div>
  )
}
