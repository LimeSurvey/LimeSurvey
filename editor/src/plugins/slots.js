// plugins available slots to inject custom content/logic into
export const PLUGIN_SLOTS = {
  TOP_BAR_RIGHT: 'topbar:right',
  EDITOR_TOP: 'editor:top',
  EDITOR_LAYOUT_EXTRA: 'editor:layout:extra',
  SHARING_PANEL_EXTRA_MENU: 'sharingpanel:extra:menu',
  SIDEBAR_PANEL_ITEM_AFTER: 'sidebarpanel:item:after',
  SURVEY_SETTINGS_BLOCK_TOKENS_BOTTOM: 'surveysettingsblock:tokens:bottom',
  SHARING_OVERVIEW_BOTTOM_LEFT: 'sharingoverview:bottom:left',
  SHARING_OVERVIEW_BOTTOM_RIGHT: 'sharingoverview:bottom:right',
  SHARING_OVERVIEW_CARD_BOTTOM: 'sharingoverview:card:bottom',
  SHARING_OVERVIEW_SOCIAL_MEDIA_CARD_BOTTOM:
    'sharingoverview:socialmediacard:bottom',
  // Next to "Customize link" in the sharing overview alias card.
  // Props: hasUpdatePermission, surveyId, selectedLanguage, link, alias
  SHARING_OVERVIEW_ALIAS_CARD_ACTIONS: 'sharingoverview:aliascard:actions',
  TRANSLATIONS_PANEL: 'translations:panel:content',
  FEEDBACK_FORM_OPEN: 'feedback:form:open',
  CONTENT_EDITOR: 'content:editor:extra', // extra logic for editable content ( contentEditable & tinymce)
  // The editor entries of question types added by plugins, keyed by question theme name:
  // { [questionThemeName]: { view, edit, preview, cell } }. The components show the question (see
  // getQuestionComponent()), the optional cell component its answers in the responses table (see
  // getPluginCellComponent()). Only components: The backend sends the category and sort order of the type
  // in the question type selector (see getQuestionItemsList())
  QUESTION_TYPES: 'questiontypes:components',
}
