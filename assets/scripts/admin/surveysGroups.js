/**
 * Survey group create and edit pages (admin/surveysgroups/sa/create and sa/update).
 */

/**
 * Enables the save button only on the settings tab, and only for users who may update the group.
 * The permission comes from the data-can-update attribute of the tab list.
 *
 * @param {string|undefined} target href of the shown tab, e.g. "#settingsForThisGroup"
 * @return {void}
 */
function updateSurveyGroupSaveButton(target) {
    var canUpdate = $('#surveygrouptabsystem').data('can-update') === 1;
    if (target === '#settingsForThisGroup' && canUpdate) {
        $('#save-form-button').attr('data-form-id', 'surveys-groups-form').prop('disabled', false);
    } else { // Other tabs and read-only settings have nothing to save
        $('#save-form-button').prop('disabled', true);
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

    // After the page reloaded with input errors, move the focus to the error summary so it is read
    var $errors = $('#surveys-groups-form-errors');
    if ($errors.find('.alert').length) {
        $errors.trigger('focus');
    }
});
