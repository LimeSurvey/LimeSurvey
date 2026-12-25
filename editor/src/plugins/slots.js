// plugins available slots to inject custom content/logic into
export const PLUGIN_SLOTS = {
  TOP_BAR_RIGHT: 'topbar:right',
  EDITOR_TOP: 'editor:top',
  EDITOR_LAYOUT_EXTRA: 'editor:layout:extra',
  SHARING_PANEL_EXTRA_MENU: 'sharingpanel:extra:menu',
  SURVEY_SETTINGS_EXTRA_MENU: 'surveysettings:extra:menu', // extra menu in settings panel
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
  SURVEY_SETTING_ITEM: 'surveysettings:item',
  SURVEY_SETTINGS_BLOCK: 'surveysettings:block',
  LOADER_BRANDING: 'loader:branding', // Replaces "Powered by LimeSurvey" below the page loaders, a component that returns null removes it.
  // Below the response details in the response detail view. Props: survey, response
  RESPONSE_DETAIL_EXTRA: 'responsedetail:extra',
}
