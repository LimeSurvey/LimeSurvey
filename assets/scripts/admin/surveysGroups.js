/**
 * Survey group create and edit pages (admin/surveysgroups/sa/create and sa/update).
 */

/**
 * Enables the save button only on the settings tab, the other tabs have nothing to save.
 * Users without update permission get no save button, so there is nothing to change for them.
 *
 * @param {string|undefined} target href of the shown tab, e.g. "#settingsForThisGroup"
 * @return {void}
 */
function updateSurveyGroupSaveButton(target) {
    $('#save-form-button').prop('disabled', target !== '#settingsForThisGroup');
}

/**
 * Focuses the error summary of the form after the page reloaded with input errors, so screen readers read it.
 * Works like focusStatusMessage() in adminbasics: a status message or notification keeps the focus,
 * and the summary is only focused once per page load.
 *
 * @return {void}
 */
function focusSurveyGroupErrorSummary() {
    if (document.querySelector('#admin-status-message, #notif-container .alert')) {
        return;
    }
    var summary = document.querySelector('#surveys-groups-form-errors:not([data-announced])');
    if (summary) {
        summary.dataset.announced = 'true';
        summary.focus();
    }
}

// shown.bs.tab also fires when the tab is switched with the arrow keys, not only on click
$(document).on('shown.bs.tab', '#surveygrouptabsystem a[data-bs-toggle="tab"]', function () {
    updateSurveyGroupSaveButton($(this).attr('href'));
});

$(function () {
    // Only the edit page has tabs, the create page always saves the form
    if ($('#surveygrouptabsystem').length) {
        updateSurveyGroupSaveButton($('#surveygrouptabsystem a[data-bs-toggle="tab"].active').attr('href'));
    }
    focusSurveyGroupErrorSummary();
});
