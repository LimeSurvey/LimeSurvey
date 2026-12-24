import { getScriptPath } from '../getScriptPath'

export const MINIMUM_INPUT_WIDTH_PERCENT = 15
export const FOCUS_ANIMATION_DURATION_IN_MS = 1000

export const SCALE_1 = 0
export const SCALE_2 = 1

export const NEW_OBJECT_ID_PREFIX = 'temp__'
export const APP_KEY_PREFIX = 'ls_ce_editor'

export const SOFT_MANDATORY = 'S'

export const OTHER_CODE = '-oth-'

// Error codes of the changes the server refuses to save
export const SAVE_ERROR_CODES = {
  // A valid change the current state of the survey doesn't allow
  // (PersistErrorException::CODE_CHANGE_REFUSED)
  CHANGE_REFUSED: 409,
  // A change the user may not make (PermissionDeniedException)
  PERMISSION_DENIED: 403,
}

export const ignoreUpdate = '_________________________ignore_update________'

export const STATES = {
  ATTRIBUTE_DESCRIPTIONS: 'attribute_descriptions',
  QUESTION_SETTINGS_OPTIONS: 'question_settings_options',
  IS_SURVEY_ACTIVE: 'is_survey_active',
  CODE_TO_QUESTION: 'code_to_question',
  SEARCHED_TERM: 'searched_term',
  IS_EDITOR_STRUCTURE_PANEL_OPEN: 'is_editor_structure_panel_open',
  IS_PREVIEW_MODE: 'is_preview_mode_active',
  IS_SURVEY_SETTINGS_OPEN: 'is_question_settings_open',
  IS_ADDING_QUESTION_OR_GROUP: 'is_adding_questions_or_group',
  CLICKED_QUESTION_GROUP_INDEX: 'clicked_question_group_index',
  SURVEY_ID: 'survey_id',
  SAVE_STATE: 'save_state',
  FOCUSED_ENTITY: 'focused_entity',
  SURVEY_SERVICE: 'survey_service',
  SURVEY: 'survey',
  USER_DETAIL: 'user_detail',
  AUTH: 'auth',
  BUFFER: 'buffer',
  BUFFER_HASH: 'buffer_hash',
  ERRORS: 'errors',
  ERROR_MESSAGES: 'errors_messages',
  USER_SETTINGS: 'user_settings',
  IS_PATCH_SURVEY_RUNNING: 'is_patch_survey_running',
  NUMBER_OF_QUESTIONS: 'number_of_questions',
  HAS_SURVEY_UPDATE_PERMISSION: 'has_survey_update_permission',
  HAS_SURVEY_ACTIVATION_PERMISSION: 'has_survey_activation_permission',
  HAS_SURVEY_CONTENT_CREATE_PERMISSION: 'has_survey_content_create_permission',
  HAS_SURVEY_CONTENT_DELETE_PERMISSION: 'has_survey_content_delete_permission',
  HAS_SURVEY_SETTINGS_UPDATE_PERMISSION:
    'has_survey_settings_update_permission',
  HAS_SURVEY_LOCALE_UPDATE_PERMISSION: 'has_survey_locale_update_permission',
  HAS_THEME_OPTIONS_UPDATE_PERMISSION: 'has_theme_options_update_permission',
  HAS_TOKENS_CREATE_PERMISSION: 'has_tokens_create_permission',
  HAS_TOKENS_DELETE_PERMISSION: 'has_tokens_delete_permission',
  HAS_PARTICIPANTS_ACCESS_PERMISSION: 'has_participants_access_permission',
  IS_SURVEY_SHARE_MENU_OPEN: 'is_survey_share_menu_open',
  SITE_SETTINGS: 'site_settings',
  SURVEY_GROUPS: 'survey_groups',
  HELPER_SETTINGS: 'helper_settings',
  SURVEY_HASH: 'survey_hash',
  SURVEY_REFRESH_REQUIRED: 'survey_refresh_required',
  ALL_AVAILABLE_LANGUAGES: 'all_available_languages',
  SAVE_STATUS: 'save_status',
  SURVEY_PUBLISH_RUNNING: 'survey_publish_running',
  ACTIVE_LANGUAGE: 'active_language',
  SURVEY_ARCHIVES: 'survey_archived_responses',
  OPERATION_FINISH_SUBSCRIPTIONS: 'operation_finish_subscriptions',
  SURVEY_QUESTIONS_FIELDNAME: 'survey_questions_fieldname',
  START_EDITOR_TUTORIAL: 'start_editor_tutorial',
  SHOW_QUESTION_CODES_IN_EDITOR: 'show_question_codes_in_editor',
  SHOW_SUBQUESTION_RELEVANCE_IN_EDITOR: 'show_subquestion_relevance_in_editor',
  SURVEY_RESPONSES: 'survey_responses',
  SURVEY_RESPONSE_ANSWERS: 'survey_response_answers',
  SURVEY_RESPONSE_FILES: 'survey_response_files',
  SURVEY_RESPONSE_COMMENTS: 'survey_response_comments',
  SURVEY_STATISTICS: 'survey_statistics',
  SURVEY_STATISTICS_DATE_VALUES: 'survey_statistics_date_values',
  EDITOR_HELP_APPEARED: 'editor_help_appeared',
  USER_PERMISSIONS: 'user_permissions',
  // Set to a new value to load the permissions again, e.g. after a change
  // that grants or removes one
  PERMISSIONS_RELOAD_REQUEST: 'permissions_reload_request',
  HAS_RESPONSES_READ_PERMISSION: 'has_responses_read_permission',
  HAS_RESPONSES_UPDATE_PERMISSION: 'has_responses_update_permission',
  HAS_RESPONSES_LIST_PERMISSION: 'has_responses_list_permission',
  HAS_RESPONSES_CREATE_PERMISSION: 'has_responses_create_permission',
  HAS_RESPONSES_EXPORT_PERMISSION: 'has_responses_export_permission',
  HAS_RESPONSES_DELETE_PERMISSION: 'has_responses_delete_permission',
  HAS_STATISTICS_READ_PERMISSION: 'has_statistics_read_permission',
  SURVEY_REQUEST_UTC_TIMESTAMP: 'survey_request_utc_timestamp',
  SURVEY_PERMISSIONS_HASH: 'survey_permissions_hash',
  REQUESTED_SURVEY_ID: 'requested_survey_id',
  LOADED_SURVEY_ID: 'loaded_survey_id',
  SURVEY_LOGIC: 'survey_logic',
  TOPBAR_CONFIG: 'topbar_config',
  QUESTION_THEME_ATTRIBUTES: 'question_theme_attributes',
}

// Query key of whether the survey had a participant table before a queued
// access mode switch, by survey: Restored when the switch is taken back
export const QUEUED_ACCESS_MODE_SWITCH_HAS_TOKENS_KEY =
  'accessModeQueuedSwitchHasTokens'

// The app states set from the effective permissions of the permissions
// endpoint. HAS_SURVEY_UPDATE_PERMISSION is the survey content update right,
// which most of the editor (questions, groups, conditions) needs.
export const EFFECTIVE_PERMISSION_STATES = {
  surveyContentUpdate: STATES.HAS_SURVEY_UPDATE_PERMISSION,
  surveyContentCreate: STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION,
  surveyContentDelete: STATES.HAS_SURVEY_CONTENT_DELETE_PERMISSION,
  surveySettingsUpdate: STATES.HAS_SURVEY_SETTINGS_UPDATE_PERMISSION,
  surveyLocaleUpdate: STATES.HAS_SURVEY_LOCALE_UPDATE_PERMISSION,
  themeOptionsUpdate: STATES.HAS_THEME_OPTIONS_UPDATE_PERMISSION,
  tokensCreate: STATES.HAS_TOKENS_CREATE_PERMISSION,
  tokensDelete: STATES.HAS_TOKENS_DELETE_PERMISSION,
  participantsAccess: STATES.HAS_PARTICIPANTS_ACCESS_PERMISSION,
  surveyActivation: STATES.HAS_SURVEY_ACTIVATION_PERMISSION,
  responsesRead: STATES.HAS_RESPONSES_READ_PERMISSION,
  responsesUpdate: STATES.HAS_RESPONSES_UPDATE_PERMISSION,
  responsesList: STATES.HAS_RESPONSES_LIST_PERMISSION,
  responsesCreate: STATES.HAS_RESPONSES_CREATE_PERMISSION,
  responsesExport: STATES.HAS_RESPONSES_EXPORT_PERMISSION,
  responsesDelete: STATES.HAS_RESPONSES_DELETE_PERMISSION,
  statisticsRead: STATES.HAS_STATISTICS_READ_PERMISSION,
}

export const TUTORIALS = {
  EDITOR_TUTORIAL: 'editorTutorial',
  EDITOR_TUTORIAL_DISMISSED: 'editorTutorialDismissed',
}

export const SURVEY_MENU_TITLES = {
  // overview: 'overview',
  generalSettings: 'generalsettings',
  surveyTexts: 'surveytexts',
  dataSecurity: 'datasecurity',
  themeOptions: 'theme_options',
  presentation: 'presentation',
  tokens: 'tokens',
  notification: 'notification',
  publication: 'publication',
  surveyPermissions: 'surveypermissions',
  listQuestions: 'listQuestions',
  participants: 'participants',
  emailTemplates: 'emailtemplates',
  failedEmail: 'failedemail',
  quotas: 'quotas',
  assessments: 'assessments',
  panelIntegration: 'panelintegration',
  responses: 'responses',
  statistics: 'statistics',
  resources: 'resources',
  plugins: 'plugins',
  activateSurvey: 'activateSurvey',
  deactivateSurvey: 'deactivateSurvey',
  testSurvey: 'testSurvey',
  surveyLogicFile: 'surveyLogicFile',
  cpdb: 'cpdb',
  // sharing
  sharingOverview: 'sharingOverview',
  participantsList: 'participantsList',
  // translations
  quickTranslations: 'quick_translations',
}

export const PAGES = {
  RESPONSES: 'responses',
  EDITOR: 'survey',
  SHARE: 'sharing',
}

export const RESPONSES_TITLES = {
  list: '',
}

export const URLS = {
  ADMIN: `${getScriptPath()}/admin`,
  SURVEY_OVERVIEW: `${getScriptPath()}/surveyAdministration/view/`,
}

export const placeholderStandardFields = {
  EMAIL: 'Email address of the participant',
  FIRSTNAME: 'First name of the participant',
  LASTNAME: 'Last name of the participant',
  QID: 'Question ID',
  GID: 'Question ID group',
  SID: 'Survey ID',
  EXPIRY: 'Survey expiration date',
}

export const IMAGE_PREVIEW_HEIGHT = '160px'
export const FILE_UPLOAD_MAX_SIZE = 1024 * 1024 * 50
export const FILE_UPLOAD_MAX_SIZE_STRING = '40mb'

export const RESET_TYPES = {
  ThemeOptions: 'themeOptions',
}

export const QUESTION_RELEVANCE_DEFAULT_VALUE = '1'

export const ACCESS_MODES = {
  OPEN_TO_ALL: 'O', // it's for filling the survey anonymously
  CLOSED: 'C', // access is expected to happen with tokens only
}

// Prefix used for React Query cache keys when fetching archived survey data.
// Example: 'survey_archived_tokens' for archived data related to the 'tokens' base table.
// This helps differentiate archived data by base table (e.g., 'tokens', 'survey',questions , etc.).
export const SURVEY_ARCHIVES_QUERY_KEY_PREFIX = 'survey_archived_'
export const ARCHIVE_BASE_TABLE_TOKENS = 'tokens'

export const SURVEY_NOT_MODIFIED = 'not changed'

// Query key set once the login was confirmed, so the editor was shown on this page
export const EDITOR_SHOWN_KEY = 'editorShown'

// Query key set when the login ended before all changes were saved
export const UNSAVED_CHANGES_LOST_KEY = 'unsavedChangesLost'

// Mutation key of changes that are lost when the login ends before they are saved
export const SAVE_MUTATION_KEY = 'save'
