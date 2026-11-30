// plugins available slots to inject custom content/logic into
export const PLUGIN_SLOTS = {
  TOP_BAR_RIGHT: 'topbar:right',
  EDITOR_TOP: 'editor:top',
  EDITOR_LAYOUT_EXTRA: 'editor:layout:extra',
  SHARING_PANEL_EXTRA_MENU: 'sharingpanel:extra:menu',
  SURVEY_SETTINGS_EXTRA_MENU: 'surveysettings:extra:menu', // extra menu in settings panel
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
  // Function ({ survey }) => TanStack column definitions, added after the question columns of the responses table.
  // Not sortable or filterable. They are rebuilt only when the column ids change, so a cell must not rely on
  // other values from the survey it was created with. The accessor must return no object: The table renders
  // arrays as answer chips (use the response id and render the cell instead). A failing entry adds no columns.
  RESPONSES_TABLE_EXTRA_COLUMNS: 'responsestable:extra:columns',
  // Below the response details in the response detail view. Props: survey, response
  RESPONSE_DETAIL_EXTRA: 'responsedetail:extra',
  // React hook ({ survey, table }) => (response) => menu items ({ label, icon, onClick }), called once per render of
  // the responses table. The items are added to a response's "Response actions" menu, before deleting it.
  // The returned function may fail without breaking the table; the hook itself must not throw.
  RESPONSE_ACTIONS_EXTRA_ITEMS: 'responseactions:extra:items',
}
