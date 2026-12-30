import { Input, Select } from 'components/UIComponents'
import { STATES } from 'helpers'
import { getFormatOptions } from 'helpers/options'

import { Theme } from '../GeneralSettings/Theme'

/**
 * Returns whether the user may change the survey's owner: only its owner or a
 * superadmin may, as the server checks.
 * @param {Object|undefined} userDetail The logged-in user, undefined while not loaded.
 * @param {Object|undefined} survey The survey.
 * @returns {boolean} Whether the owner can be changed.
 */
export const canChangeOwner = (userDetail, survey) =>
  !!userDetail &&
  (userDetail.isSuperAdmin === true ||
    (userDetail.uid !== undefined &&
      Number(userDetail.uid) === Number(survey?.ownerId)))

// The lists of all owners, survey groups and themes come only with the survey
// settings read permission. Without them, e.g. for a user who may only read
// the survey, the page shows the survey's own owner, group and theme, as the
// classic survey overview does.

/**
 * Returns the owners to choose from: All users, or only the survey's owner.
 * @param {Object} survey The survey.
 * @returns {Object[]} The options, each with its value and label.
 */
export const getOwnerOptions = (survey) => {
  if (survey?.ownersList) {
    return survey.ownersList.map((owner) => ({
      value: parseInt(owner.value),
      label: owner.label,
    }))
  }
  const owner = survey?.owner
  if (!owner?.uid) {
    return []
  }
  return [
    {
      value: parseInt(owner.uid),
      label: owner.name + (owner.fullName ? ' - ' + owner.fullName : ''),
    },
  ]
}

/**
 * Returns the survey groups to choose from: All, or only the survey's group.
 * @param {Object} survey The survey.
 * @returns {Object[]} The options, each with its value and label.
 */
export const getSurveyGroupOptions = (survey) => {
  if (survey?.groupsList) {
    return Object.keys(survey.groupsList).map((key) => ({
      label: survey.groupsList[parseInt(key)],
      value: parseInt(key),
    }))
  }
  const group = survey?.surveyGroup
  if (!group?.gsid) {
    return []
  }
  return [{ label: group.title || group.name, value: parseInt(group.gsid) }]
}

/**
 * Returns the themes to choose from: The available ones, or only the
 * survey's theme.
 * @param {Object} survey The survey.
 * @returns {Object[]} The options, each with its value, label and preview.
 */
export const getThemeOptions = (survey) => {
  if (survey?.availableThemes) {
    return survey.availableThemes
  }
  if (!survey?.template) {
    return []
  }
  return [
    {
      value: survey.template,
      label: survey.template,
      preview: survey.templatePreview,
    },
  ]
}

export const getGeneralSettingsBlocks = () => ({
  GENERAL: {
    title: t('General'),
    settings: {
      LANGUAGES: {
        keyPath: 'additionalLanguages',
        formatUpdateValue: (languagesArray, globalStates) => {
          const { language } = globalStates[STATES.SURVEY].survey

          const languagesArrayWithoutBaseLanguage = languagesArray.filter(
            (lang) => lang !== language
          )

          const additonalLanguagesString =
            languagesArrayWithoutBaseLanguage.join(' ')

          return {
            updateValue: additonalLanguagesString,
            operationValue: languagesArrayWithoutBaseLanguage,
          }
        },
        condition: {
          update: {
            get settings() {
              return [getGeneralSettingsBlocks().GENERAL.settings.BASE_LANGUAGE]
            },
            check: (updateValue, [baseLanguage]) => {
              const baseLanguageValue = baseLanguage.value
              let baseLanguageExist = false

              updateValue.map((language) => {
                if (language === baseLanguageValue) {
                  baseLanguageExist = true
                }
              })

              return {
                valid: baseLanguageExist,
                errorMessage: baseLanguageExist
                  ? ''
                  : t(
                      'You cannot delete the base language. Please select a different language as base language first.'
                    ),
              }
            },
          },
        },
        selectOptions: (globalStates) => {
          const siteSettings = globalStates[STATES.SITE_SETTINGS] || {}
          const restrictedLanguages = siteSettings.languages || {}
          const allLanguages =
            globalStates[STATES.ALL_AVAILABLE_LANGUAGES] || {}
          const userLang = globalStates[STATES.USER_DETAIL]?.lang
          const languages = allLanguages[userLang] || {}

          return Object.keys(restrictedLanguages).map((key) => {
            return {
              value: key,
              label: languages[key]
                ? languages[key].description
                : t('No data available'),
            }
          })
        },
        formatDisplayValue: (additonalLanguages, globalStates) => {
          const allLanguages = globalStates[STATES.ALL_AVAILABLE_LANGUAGES]
          const languages = allLanguages[globalStates[STATES.USER_DETAIL].lang]
          const { language } = globalStates[STATES.SURVEY].survey

          // Removing the base language from the list of additional languages if it exists to avoid duplication.
          // And sort alphabetically.
          additonalLanguages = (additonalLanguages || '')
            .replace(language, '')
            .trim()
            .split(' ')
            .sort()
            .join(' ')

          const selectedLanguages = language
            .concat(additonalLanguages ? ` ${additonalLanguages}` : '')
            .split(' ')

          const languagesOptions = selectedLanguages.map((language) => {
            return {
              value: language,
              label: languages
                ? languages[language]?.description
                : t('No data available'),
            }
          })

          const sortedOptions = [
            languagesOptions[0],
            ...languagesOptions
              .slice(1)
              .sort((a, b) => a.label?.localeCompare(b.label)),
          ]

          return sortedOptions
        },
        linkedSettingsHandler: {
          get linkedSettings() {
            return [getGeneralSettingsBlocks().GENERAL.settings.BASE_LANGUAGE]
          },
          getUpdateValue: (currentValue, previousLinkedSettingValue) => {
            const languagesArray = currentValue
              .concat(` ${previousLinkedSettingValue}`)
              .split(' ')

            return languagesArray
          },
        },
        props: {
          id: 'multiLanguages',
          mainText: t('Survey languages'),
          childComponent: Select,
          noPermissionDisabled: true,
          childOnNewLine: true,
          isMultiselect: true,
          dataTestId: 'additionalLanguages',
        },
      },
      BASE_LANGUAGE: {
        keyPath: 'language',
        selectOptions: (globalStates) => {
          const allLanguages =
            globalStates[STATES.ALL_AVAILABLE_LANGUAGES] || {}
          const languages = allLanguages[globalStates[STATES.USER_DETAIL].lang]
          const { survey } = globalStates[STATES.SURVEY]

          const surveyLanguages = survey.language
            .concat(` ${survey.additionalLanguages ?? ''}`)
            .trim()
            .split(' ')

          return surveyLanguages.map((option) => {
            let languageOption = {
              value: option,
              label: languages
                ? languages[option]?.description
                : t('No data available'),
            }

            return languageOption
          })
        },
        props: {
          id: 'baseLanguage',
          mainText: t('Base language'),
          childComponent: Select,
          noPermissionDisabled: true,
          childOnNewLine: true,
          dataTestId: 'baseLanguage',
        },
      },
      OWNER_ID: {
        keyPath: 'ownerId',
        props: {
          id: 'ownerId',
          mainText: t('Survey owner'),
          childComponent: Select,
          childOnNewLine: true,
          noPermissionDisabled: true,
        },
        // The server ignores an owner change from anyone else, as the classic editor
        noAccessCondition: (globalStates) =>
          !canChangeOwner(
            globalStates[STATES.USER_DETAIL],
            globalStates[STATES.SURVEY]?.survey
          ),
        selectOptions: (globalStates) => {
          const { survey } = globalStates[STATES.SURVEY]

          return getOwnerOptions(survey)
        },
      },
      ADMIN: {
        keyPath: 'admin',
        props: {
          id: 'admin',
          mainText: t('Administrator'),
          dataTestId: '',
          childComponent: Input,
          childOnNewLine: true,
          noPermissionDisabled: true,
        },
      },
      ADMIN_EMAIL: {
        keyPath: 'adminEmail',
        props: {
          id: 'adminEmail',
          mainText: t('Administrator email address'),
          dataTestId: '',
          childComponent: Input,
          childOnNewLine: true,
          noPermissionDisabled: true,
        },
      },
      BOUNCE_EMAIL: {
        keyPath: 'bounceEmail',
        props: {
          id: 'bounceEmail',
          mainText: t('Bounce email address'),
          dataTestId: '',
          childComponent: Input,
          childOnNewLine: true,
          noPermissionDisabled: true,
        },
      },
      GSID: {
        keyPath: 'gsid',
        // Moving the survey to another group can give other users access to it
        disableCondition: {
          check: (globalStates) =>
            globalStates[STATES.SURVEY]?.survey?.canChangeSurveyGroup === false,
          message: t('No permission'),
        },
        props: {
          id: 'gsid',
          mainText: t('Group'),
          dataTestId: '',
          childComponent: Select,
          childOnNewLine: true,
          noPermissionDisabled: true,
        },
        selectOptions: (globalStates) => {
          const { survey } = globalStates[STATES.SURVEY]

          return getSurveyGroupOptions(survey)
        },
      },
      FORMAT: {
        keyPath: 'format',
        props: {
          id: 'format',
          mainText: t('Format'),
          dataTestId: '',
          childComponent: Select,
          childOnNewLine: true,
          noPermissionDisabled: true,
        },
        selectOptions: (globalStates) => {
          const { survey } = globalStates[STATES.SURVEY]
          const inheritLabel = t('Inherit')
          return process.env.REACT_APP_DEV_MODE
            ? [
                {
                  label:
                    inheritLabel +
                    ` [ ${
                      getFormatOptions().find(
                        (option) => option.value === survey.formatInherited
                      )?.label
                    } ]`,
                  value: 'I',
                },
                ...getFormatOptions(),
              ]
            : getFormatOptions()
        },
      },
    },
  },
  THEME: {
    title: t('Theme'),
    settings: {
      TEMPLATE: {
        component: Theme,
        keyPath: 'template',
        props: {
          id: 'template',
          mainText: t('Theme'),
          dataTestId: '',
          childComponent: Select,
          childOnNewLine: true,
          noPermissionDisabled: true,
        },
        selectOptions: (globalStates) => {
          const { survey } = globalStates[STATES.SURVEY]
          const availableThemes = getThemeOptions(survey)

          return process.env.REACT_APP_DEV_MODE
            ? [
                {
                  label: t('Inherit') + ` [ ${survey.templateInherited} ]`,
                  value: 'inherit',
                },
                ...availableThemes,
              ]
            : availableThemes
        },
      },
    },
  },
})
