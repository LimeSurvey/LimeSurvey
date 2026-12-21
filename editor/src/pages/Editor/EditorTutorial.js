import { getQuestionTypeInfo, Tutorial } from 'components'
import SmallCheckMarkIcon from 'components/icons/SmallCheckMarkIcon'
import {
  errorToast,
  getApiUrl,
  sleep,
  STATES,
  toastComponent,
  TUTORIALS,
} from 'helpers'
import { SURVEY_MENU_TITLES } from 'helpers/constants/constants'
import { getSurveyPanels } from 'helpers/options'
import {
  canSeeSurveyPage,
  getSurveyMenuEntries,
} from 'helpers/surveyPagePermissions'
import {
  useAppState,
  useAuth,
  useFocused,
  useQuestionTypes,
  useSurvey,
} from 'hooks'
import { useEffect, useMemo, useRef, useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { UserSettingsService } from 'services'

import { getQuestionItemsList } from 'components/QuestionTypeSelector/constants'

import { getTutorialQuestionTypeClick } from './getTutorialQuestionTypeClick'

// RestClient returns the response data on success, and an error object with
// httpStatus on failure (httpStatus 0 when no response was received)
const isFailedRequest = (response) =>
  response === undefined || response?.httpStatus !== undefined

export const EditorTutorial = ({ isSurveyActive = false, survey }) => {
  const { surveyId } = useParams()
  const [, setIsAddingQuestionOrGroup] = useAppState(
    STATES.IS_ADDING_QUESTION_OR_GROUP
  )
  const [hasEditorHelpAppeared, setHasEdtiroHelpAppeared] = useAppState(
    STATES.EDITOR_HELP_APPEARED,
    false,
    { staleTime: null, cacheTime: null }
  )
  const [startEditorTutorial, setStartEditorTutorial] = useAppState(
    STATES.START_EDITOR_TUTORIAL,
    false
  )
  const [hasSurveyUpdatePermission] = useAppState(
    STATES.HAS_SURVEY_UPDATE_PERMISSION
  )
  const [hasCreatePermission] = useAppState(
    STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION
  )
  const [hasDeletePermission] = useAppState(
    STATES.HAS_SURVEY_CONTENT_DELETE_PERMISSION
  )
  const [hasActivationPermission] = useAppState(
    STATES.HAS_SURVEY_ACTIVATION_PERMISSION
  )
  const [hasTextsUpdatePermission] = useAppState(
    STATES.HAS_SURVEY_LOCALE_UPDATE_PERMISSION
  )
  const [permissions] = useAppState(STATES.USER_PERMISSIONS)
  const { surveyMenus } = useSurvey(surveyId)
  const auth = useAuth()
  const { categories, questionTypes } = useQuestionTypes()
  // Read when a question type is clicked: The click handler of a step is bound when the step starts
  const isMultipleChoiceOfferedRef = useRef(true)
  // Only when the question types change, not on every render of the tutorial
  isMultipleChoiceOfferedRef.current = useMemo(
    () =>
      getQuestionItemsList(categories, questionTypes).some((category) =>
        category.items.some(
          (item) => item.theme === getQuestionTypeInfo().MULTIPLE_CHOICE.theme
        )
      ),
    [categories, questionTypes]
  )

  const navigate = useNavigate()
  const surveyPanels = getSurveyPanels()
  const { unFocus, setFocused } = useFocused()

  // A step whose button the user doesn't see would stop the tutorial. Built on
  // every render: The tour can start before the permissions are loaded
  const access = {
    canUpdate: !!hasSurveyUpdatePermission,
    // The question steps work on the question the user adds
    canAddQuestions: !!(hasCreatePermission && hasSurveyUpdatePermission),
    canDelete: !!hasDeletePermission,
    canActivate: !!hasActivationPermission,
    canUpdateTexts: !!hasTextsUpdatePermission,
    canPreview: !!hasSurveyUpdatePermission,
    canSeeThemeOptions: canSeeSurveyPage(
      SURVEY_MENU_TITLES.themeOptions,
      getSurveyMenuEntries(surveyMenus),
      permissions?.effective
    ),
  }

  const tutorialSteps = [
    {
      title: t('Welcome to LimeSurvey'),
      content: t(
        "You're now using the LimeSurvey editor. This quick tutorial will guide you through what's most important in just a few steps."
      ),
      placement: 'center',
      target: '#editor',
    },
    {
      title: t('Canvas'),
      content: t(
        'This is where you create your questions and answer options. A sample question group and question are always created to get you started. Just click on any element to edit it.'
      ),
      placement: 'left-start',
      target: '#survey-col',
    },
    {
      title: t('Survey title'),
      isAvailable: (access) => access.canUpdateTexts,
      content: t(
        'Click on the survey title to edit it, your changes will be saved automatically.'
      ),
      placement: 'bottom',
      target: '#top-bar-select',
    },
    {
      title: t('Add content'),
      isAvailable: (access) => access.canAddQuestions,
      content: t(
        "Select the plus symbol to add questions, groups or logic to the survey. For now, let's add a simple multiple-choice question."
      ),
      spotlightPadding: 20,
      target: '#topbar-add-question',
      onHighlightAreaClick: () => {
        setTutorialState((prevState) => {
          return {
            ...prevState,
            stepIndex: prevState.stepIndex + 1,
          }
        })
      },
      onNextStep: () => setIsAddingQuestionOrGroup(true),
    },
    {
      title: t('Select a question type'),
      isAvailable: (access) => access.canAddQuestions,
      content: t(
        'Select the question type for your new question from this menu. Try it and add a simple multiple-choice question for now.'
      ),
      spotlightPadding: 4,
      placement: 'left',
      target: '#topbar-question-inserter',
      highlight: `#question-type-${getQuestionTypeInfo().MULTIPLE_CHOICE.theme}-item`,
      disableNextButton: true,
      onPreviousStep: () => setIsAddingQuestionOrGroup(false),
      onHighlightAreaClick: async (_, __, ___, event) => {
        const click = getTutorialQuestionTypeClick(
          event.target,
          `question-type-${getQuestionTypeInfo().MULTIPLE_CHOICE.theme}-item`,
          isMultipleChoiceOfferedRef.current
        )

        if (click === 'block') {
          event.preventDefault() // stop default browser action
          event.stopPropagation() // stop bubbling to parent listeners
        } else if (click === 'continue') {
          await sleep(500)
          setTutorialState((prevState) => {
            return {
              ...prevState,
              stepIndex: prevState.stepIndex + 1,
            }
          })
        }
      },
    },
    {
      title: t('Edit text'),
      isAvailable: (access) => access.canAddQuestions,
      content: t(
        'Click and type to fill in your question text. You can also use the toolbar for formatting and more options.'
      ),
      spotlightPadding: 20,
      placement: 'left-start',
      target: '.question.focus-element',
      onPreviousStep: () => setIsAddingQuestionOrGroup(true),
    },
    {
      title: t('Delete question'),
      isAvailable: (access) => access.canAddQuestions && access.canDelete,
      content: t(
        'Use the trash icon to delete questions or the X icon to delete answer options.'
      ),
      spotlightPadding: 10,
      placement: 'top',
      target: '#question-footer-delete-icon',
      onHighlightAreaClick: async (_, __, ___, event) => {
        event.preventDefault()
        event.stopPropagation()
      },
    },
    {
      title: t('Question settings'),
      isAvailable: (access) => access.canAddQuestions,
      content: t(
        'Use this panel to change question types, logic, and display settings. You can also switch between simple and advanced question settings.'
      ),
      spotlightPadding: 20,
      placement: 'left',
      target: '#sidebar-question-settings',
      onNextStep: () => {
        navigate(`/survey/${surveyId}/${getSurveyPanels().structure.panel}`)
      },
    },
    {
      title: t('Reorder questions'),
      isAvailable: (access) => access.canUpdate,
      content: t(
        'You can reorder your questions and groups by drag and drop inside the survey structure.'
      ),
      spotlightPadding: 5,
      placement: 'right',
      target: '#survey-menu',
    },
    {
      title: t('Theme options'),
      isAvailable: (access) => access.canSeeThemeOptions,
      content: t(
        "Open the settings to access theme options and change your survey's design. Try it and change the style of your survey."
      ),
      spotlightPadding: 5,
      placement: 'right',
      target: `#btn-${surveyPanels.presentation.panel}-open`,
      onNextStep: async () => {
        unFocus()
        navigate(
          `/survey/${surveyId}/${getSurveyPanels().presentation.panel}/${getSurveyPanels().presentation.defaultMenu}`
        )
      },
      onHighlightAreaClick: async () => {
        await sleep(500)
        setTutorialState((prevState) => {
          return {
            ...prevState,
            stepIndex: prevState.stepIndex + 1,
          }
        })
      },
    },
    {
      title: t('Theme options'),
      isAvailable: (access) => access.canSeeThemeOptions,
      content: t(
        'The theme options allow you to change the appearance of your survey. Try it and change a style of your survey.'
      ),
      spotlightPadding: 5,
      placement: 'left',
      target: `#survey-settings`,
      onPreviousStep: () => {
        // None if the question steps were skipped on a survey without questions
        const firstQuestion = survey?.questionGroups?.[0]?.questions?.[0]
        navigate(`/survey/${surveyId}/${getSurveyPanels().structure.panel}`)
        if (firstQuestion) {
          setFocused(firstQuestion, 0, 0)
        }
      },
    },
    {
      title: t('Theme options'),
      isAvailable: (access) => access.canSeeThemeOptions,
      content: t('You will see a preview of your changes on the right side.'),
      spotlightPadding: 40,
      placement: 'left',
      target: `#theme-options-preview-container`,
      onNextStep: () => {},
    },
    {
      title: t('Return to the editor'),
      content: t(
        'Use the left-side menu bar to navigate back to your survey at any time.'
      ),
      spotlightPadding: 5,
      placement: 'right',
      target: `#btn-${surveyPanels.structure.panel}-open`,
      onNextStep: () => {
        navigate(`/survey/${surveyId}/${getSurveyPanels().structure.panel}`)
      },
      onHighlightAreaClick: async () => {
        await sleep(500)
        setTutorialState((prevState) => {
          return {
            ...prevState,
            stepIndex: prevState.stepIndex + 1,
          }
        })
      },
    },
    {
      title: t('Auto-save'),
      content: t(
        'LimeSurvey automatically saves your changes — no need to save manually.'
      ),
      spotlightPadding: 5,
      placement: 'bottom',
      target: `#auto-saved`,
      onPreviousStep: () => {
        // The step before is on the theme options only when the tour shows them
        if (!access.canSeeThemeOptions) {
          return
        }
        navigate(
          `/survey/${surveyId}/${getSurveyPanels().presentation.panel}/${getSurveyPanels().presentation.defaultMenu}`
        )
      },
    },
    {
      title: t('Preview survey'),
      isAvailable: (access) => access.canPreview,
      content: t(
        'Use the survey preview to see how your survey will look like for your participants.'
      ),
      spotlightPadding: 5,
      placement: 'bottom',
      target: '#preview-button',
    },
    {
      title: t('Activate survey'),
      isAvailable: (access) => access.canActivate,
      content: t(
        'When your survey is ready, use this button to activate it. Once activated, you can access the options for sharing your survey.'
      ),
      spotlightPadding: 5,
      placement: 'bottom',
      target: `#activate-survey-button`,
      onHighlightAreaClick: async () => {
        setTutorialState((prevState) => {
          return {
            ...prevState,
            stepIndex: prevState.stepIndex + 1,
          }
        })
      },
    },
  ]

  const [tutorialState, setTutorialState] = useState({
    run: false,
    steps: tutorialSteps,
    stepIndex: 0,
  })

  const userSettingsService = useMemo(
    () => new UserSettingsService(auth, getApiUrl()),
    [auth]
  )

  useEffect(() => {
    if (process.env.REACT_APP_DEMO_MODE === 'true') {
      return
    }

    Promise.all([
      userSettingsService.getUserSettingByName(TUTORIALS.EDITOR_TUTORIAL),
      userSettingsService.getUserSettingByName(
        TUTORIALS.EDITOR_TUTORIAL_DISMISSED
      ),
    ]).then(([progressResponse, dismissedResponse]) => {
      // starting the tutorial automatically if the user has never started the tutorial before
      // and hasn't chosen to never see it again (only a successful read counts as dismissed)
      const isDismissed = !isFailedRequest(dismissedResponse)
      if (
        progressResponse.httpStatus === 404 &&
        !isDismissed &&
        !isSurveyActive &&
        !hasEditorHelpAppeared
      ) {
        setHasEdtiroHelpAppeared(true)
        handleTutorialStart()
      }
    })
  }, [isSurveyActive, surveyId])

  const handleOnStepChange = (data) => {
    userSettingsService.setUserSettingByName(
      TUTORIALS.EDITOR_TUTORIAL,
      data.index
    )
  }

  const handleTutorialDismiss = async () => {
    const result = await userSettingsService.setUserSettingByName(
      TUTORIALS.EDITOR_TUTORIAL_DISMISSED,
      1
    )

    if (isFailedRequest(result)) {
      errorToast(t('Your changes could not be saved.'))
    }
  }

  const handleTutorialStart = () => {
    window.scrollTo(0, 0)

    unFocus()
    navigate(`/survey/${surveyId}/${getSurveyPanels().structure.panel}`)
    setTutorialState({ ...tutorialState, stepIndex: 0, run: true })
    setStartEditorTutorial(false)
  }

  const handleOnTutorialFinish = () => {
    toastComponent({
      Component: (
        <div className="tutorial-finished-content">
          <div className="green-mark"></div>
          <span className="reg14">
            <SmallCheckMarkIcon />
            {t('🎉 Congratulations! You have completed the tour.')}
          </span>
        </div>
      ),
      position: 'bottom-center',
      className: 'tutorial-finish-modal',
    })
  }

  useEffect(() => {
    if (startEditorTutorial) {
      handleTutorialStart()
    }
  }, [startEditorTutorial])

  return (
    <>
      <Tutorial
        tutorialState={{
          ...tutorialState,
          steps: tutorialSteps.filter(
            (step) => !step.isAvailable || step.isAvailable(access)
          ),
        }}
        setTutorialState={setTutorialState}
        onStepChange={handleOnStepChange}
        onTutorialFinish={handleOnTutorialFinish}
        onTutorialDismiss={handleTutorialDismiss}
      />
    </>
  )
}
