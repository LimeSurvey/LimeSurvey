import { useEffect, useMemo, useRef, useState } from 'react'
import { Collapse } from 'react-bootstrap'
import classNames from 'classnames'
import { format } from 'util'
import { useFocused, useBuffer, useAppState } from 'hooks'
import { ReactComponent as DownArrow } from 'assets/icons/down-arrow.svg'
import {
  createBufferOperation,
  decodeHTMLEntities,
  L10ns,
  RemoveHTMLTagsInString,
  ScrollToElement,
  STATES,
} from 'helpers'
import { getImageObjectFromJsonData } from 'helpers/surveyImage'
import { getTooltipMessages } from 'helpers/options'
import {
  Button,
  ContentEditor,
  ImageWrapper,
  Select,
} from 'components/UIComponents'
import { getQuestionTypeInfo } from 'components/QuestionTypes'
import { LanguageIcon } from 'components/icons'

import { Section } from './Section'
import { TooltipContainer } from '../TooltipContainer/TooltipContainer'
import { SurveyPrivacyPolicy } from './SurveyPrivacyPolicy'
import { PermissionArea } from 'providers/PermissionArea'

export const SurveyHeader = ({
  update,
  numberOfQuestions,
  activeLanguage,
  survey: {
    sid,
    languageSettings,
    language,
    welcomeImage,
    showWelcome,
    showXQuestions,
    showSurveyPolicyNotice,
    additionalLanguages,
  },
  allLanguages,
}) => {
  const [collapse, setCollapse] = useState(false)
  const { setFocused, focused = {} } = useFocused()
  const { addToBuffer } = useBuffer()
  const titleRef = useRef(null)
  const [attributeDescriptions] = useAppState(STATES.ATTRIBUTE_DESCRIPTIONS)
  // The welcome screen is survey text: It needs the texts permission
  const [hasSurveyUpdatePermission] = useAppState(
    STATES.HAS_SURVEY_LOCALE_UPDATE_PERMISSION
  )
  // Its settings (e.g. whether it is shown) need the settings permission:
  // Users with either permission may open them
  const [hasSurveySettingsUpdatePermission] = useAppState(
    STATES.HAS_SURVEY_SETTINGS_UPDATE_PERMISSION
  )
  const canOpenWelcomeSettings =
    !!hasSurveyUpdatePermission || !!hasSurveySettingsUpdatePermission
  const welcomeImageObject = useMemo(
    () => getImageObjectFromJsonData(welcomeImage),
    [welcomeImage]
  )

  useEffect(() => {
    setCollapse(!showWelcome)
  }, [showWelcome])

  useEffect(() => {
    const isWelcomeScreenFocused =
      focused.info?.type === getQuestionTypeInfo().WELCOME_SCREEN.type

    if (isWelcomeScreenFocused) {
      ScrollToElement(titleRef.current)
    }
  }, [focused.info?.type])

  const languageSource = allLanguages[activeLanguage]
  const languages = useMemo(() => {
    if (!additionalLanguages || additionalLanguages === '') {
      return [language]
    }

    return [language, ...additionalLanguages.split(' ')]
  }, [language, additionalLanguages])

  const getLanguages = (languages) => {
    if (!languages) return []

    return languages.map((language) => {
      return {
        value: language,
        label:
          decodeHTMLEntities(languageSource?.[language]?.nativedescription) +
          ' - ' +
          languageSource?.[language]?.description,
      }
    })
  }

  const handleUpdate = (updated) => {
    const updateData = {
      ...languageSettings,
    }

    updateData[activeLanguage] = {
      ...updateData[activeLanguage],
      ...updated,
    }

    const operation = createBufferOperation(null)
      .languageSetting()
      .update({
        [activeLanguage]: updated,
      })

    // Refused, e.g. without the texts permission: The edit isn't shown as
    // saved, and the editor shows the saved text again

    if (!addToBuffer(operation)) {
      return false
    }

    update({ languageSettings: updateData })
  }

  const handleOnClick = () => {
    if (canOpenWelcomeSettings) {
      setFocused({ info: getQuestionTypeInfo().WELCOME_SCREEN })
    }
  }

  const handleTitleKeyDown = (event) => {
    if (event.key === 'Enter') {
      event.preventDefault()
    }
  }

  const welcomeTitle = useMemo(
    () =>
      L10ns({
        prop: 'welcomeText',
        language: activeLanguage,
        l10ns: languageSettings,
      }),
    [languageSettings]
  )

  const policyNotice = useMemo(
    () =>
      L10ns({
        prop: 'policyNotice',
        language: activeLanguage,
        l10ns: languageSettings,
      }),
    [languageSettings, activeLanguage]
  )

  const policyNoticeLabel = useMemo(
    () =>
      L10ns({
        prop: 'policyNoticeLabel',
        language: activeLanguage,
        l10ns: languageSettings,
      }),
    [languageSettings, activeLanguage]
  )

  if (!sid) {
    return <></>
  }

  return (
    <PermissionArea permission={STATES.HAS_SURVEY_LOCALE_UPDATE_PERMISSION}>
      <TooltipContainer
        tip={getTooltipMessages().NO_PERMISSION}
        // The texts stay locked on their own: Users who may open the settings
        // get no hint on the whole section
        showTip={!canOpenWelcomeSettings}
        placement="left"
      >
        <Section
          onClick={handleOnClick}
          testId="survey-header-section"
          // Turned off, the welcome screen isn't faded: Like the questions, its
          // texts stay readable, and editable for users who may change them
          className={classNames('survey-header', {
            'cursor-not-allowed': !canOpenWelcomeSettings,
          })}
        >
          <div
            id="survey-header"
            className="collapse-control d-flex justify-content-between mb-2"
          >
            <div className="d-flex align-items-center gap-3 header">
              <div>
                <Button
                  variant="link"
                  className="p-0"
                  aria-expanded={!collapse}
                  aria-labelledby="survey-header-collapse-label"
                  onClick={() => setCollapse(!collapse)}
                >
                  <DownArrow
                    className={classNames('transition-all mb-1', {
                      'rotate-180': collapse,
                    })}
                  />
                </Button>
              </div>
              <div id="survey-header-collapse-label">{t('Welcome screen')}</div>
            </div>
          </div>
          <Collapse in={!collapse}>
            <div>
              <div
                className={classNames(
                  'w-100 hover-element survey-header-container',
                  {
                    'focus-element':
                      focused?.info?.theme ===
                      getQuestionTypeInfo().WELCOME_SCREEN.theme,
                  }
                )}
              >
                <ImageWrapper
                  imageObject={welcomeImageObject}
                  rowClassName="survey-header-row gap-5"
                  imageContainerClassName="welcome-image-container flex-shrink-0"
                  contentContainerClassName="flex-grow-1 min-w-0"
                  overlayClassName="z-1"
                  backgroundImageClassName="w-100 h-auto d-block"
                  imageTestId="welcome-image"
                  backgroundImageTestId="welcome-background-image"
                >
                  <div
                    className={classNames(
                      'survey-header-content w-100 d-flex flex-column justify-content-between',
                      {
                        // Padding is provided by survey-header-row instead when
                        // the image is rendered beside the content, to avoid
                        // insetting the text twice.
                        'p-0':
                          welcomeImageObject.hasImage &&
                          !welcomeImageObject.hasImageAsBackground,
                      }
                    )}
                  >
                    <div
                      data-testid="language-change-select"
                      className="language-change-header d-flex align-items-center gap-2"
                    >
                      <LanguageIcon />
                      {st('Change language')}
                      <TooltipContainer
                        placement="right"
                        showTip={true}
                        tip={t(
                          'This is a preview dropdown for selectable languages'
                        )}
                      >
                        <Select
                          value={activeLanguage}
                          options={getLanguages(languages)}
                          ariaLabel={st('Change language')}
                        />
                      </TooltipContainer>
                    </div>
                    <ContentEditor
                      id="survey-header-survey-title"
                      className="welcome-screen-survey-title"
                      value={RemoveHTMLTagsInString(
                        L10ns({
                          prop: 'title',
                          language: activeLanguage,
                          l10ns: languageSettings,
                          disabled: !hasSurveyUpdatePermission,
                        })
                      )}
                      update={(value) =>
                        handleUpdate({ title: RemoveHTMLTagsInString(value) })
                      }
                      placeholder={t('Survey title')}
                      language={language}
                      noPermissionDisabled={true}
                      showToolTip={false}
                      testId="survey-header-survey-title"
                      disabled={false}
                      onKeyDown={handleTitleKeyDown}
                      attributeDescriptions={attributeDescriptions}
                    />
                    <ContentEditor
                      id="survey-header-welcome-description"
                      className="welcome-description"
                      value={L10ns({
                        prop: 'description',
                        language: activeLanguage,
                        l10ns: languageSettings,
                        disabled: !hasSurveyUpdatePermission,
                      })}
                      update={(value) => handleUpdate({ description: value })}
                      placeholder={t('Welcome description')}
                      language={language}
                      noPermissionDisabled={true}
                      showToolTip={false}
                      testId="survey-header-welcome-description"
                      showToolbar={true}
                      disabled={false}
                      surveyHeader={true}
                      attributeDescriptions={attributeDescriptions}
                    />
                    <div ref={titleRef}>
                      <ContentEditor
                        value={welcomeTitle}
                        id="survey-header-welcome-title"
                        className="welcome-title"
                        update={(value) => handleUpdate({ welcomeText: value })}
                        placeholder={t('Welcome message')}
                        language={activeLanguage}
                        noPermissionDisabled={true}
                        showToolTip={false}
                        testId="survey-header-welcome-title"
                        showToolbar={true}
                        disabled={false}
                        surveyHeader={true}
                        attributeDescriptions={attributeDescriptions}
                      />
                    </div>
                    {!!showSurveyPolicyNotice && (
                      <div className="survey-privacy">
                        <SurveyPrivacyPolicy
                          mode={showSurveyPolicyNotice}
                          policyNotice={policyNotice}
                          policyNoticeLabel={policyNoticeLabel}
                        />
                      </div>
                    )}
                    {showXQuestions && (
                      <p className="text-secondary mt-4 show-x-questions">
                        {numberOfQuestions === 1
                          ? st('There is 1 question in this survey.')
                          : format(
                              st('There are %s questions in this survey.'),
                              numberOfQuestions
                            )}
                      </p>
                    )}

                    {/* Only a preview of what participants see: Shown to
                        everyone, as it does nothing in the editor */}
                    <div className="start-survey-section mt-4 ms-1 d-flex align-items-center gap-3">
                      <Button className="start-button">
                        {st('Start survey')}
                      </Button>
                      <span className="or-press-enter-text">
                        {format(st('or press %s'), '↩')}
                      </span>
                    </div>
                  </div>
                </ImageWrapper>
              </div>
            </div>
          </Collapse>
        </Section>
      </TooltipContainer>
    </PermissionArea>
  )
}
