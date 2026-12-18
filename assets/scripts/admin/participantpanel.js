// Namespace
var LS = LS || {
    onDocumentReady: {}
};
LS.CPDB = (function() {
    var
    // Basic modal used by all submethods
    baseModal = '#participantPanel_edit_modal',

    /**
     * @param {string} url
     * @param {object} data
     * @param {string} actionButtonClass
     * @param {string} formId
     * @param {string} gridViewId
     * @return
     */
    runBaseModal = function(url, data, actionButtonClass, formId, gridViewId, callback){

        callback = callback || function(){};
        /**
         * @param {object} result
         * @todo
         */
        var secondSuccess = function(result) {
            // Keep the modal open on validation errors, so the user can correct the input
            if (result && result.error) {
                window.LS.ajaxAlerts(result.error.message, 'danger', {showCloseButton: true});
                return;
            }
            $(baseModal).modal('hide');
            if (result && result.hasPermission === false) {
                window.LS.ajaxAlerts(result.noPermissionText, 'danger', {showCloseButton: true});
                return;
            }
            $.fn.yiiGridView.update(gridViewId,{});
            callback(result);
        };

        /**
         * @param {string} page - Modal HTML fetched with Ajax
         * @todo
         */
        /**
         * Name the modal by the title of the loaded content. Before content is loaded
         * the reference would point to elements that do not exist.
         */
        var nameModal = function() {
            var ids = ['participant_edit_modal', 'participant_edit_modal-dialogsr'].filter(function(id) {
                return $(baseModal).find('#' + id).length > 0;
            });
            if (ids.length) {
                $(baseModal).attr('aria-labelledby', ids.join(' '));
            } else {
                $(baseModal).removeAttr('aria-labelledby');
            }
        };

        var firstSuccess = function(json){
            if (json && json.hasPermission === false) {
                window.LS.ajaxAlerts(json.noPermissionText, 'danger', {showCloseButton: true});
                return;
            }
            $(baseModal).find('.modal-content').html(json.result);
            nameModal();
            $(baseModal).modal('show');
            $(baseModal).find('.'+actionButtonClass).on('click', function(e) {
                e.preventDefault();
                var action = $(baseModal).find('#'+formId).attr('action');
                var formData = $(baseModal).find('#'+formId).serializeArray();
                return $.ajax({
                    url: action,
                    data: formData,
                    method: 'POST',
                    success: secondSuccess,
                    error : function() {
                        console.ls.log(arguments);
                    }
                });
            });
        };


        return $.ajax({
            url: url,
            data: data,
            method: 'POST',
            success: firstSuccess,
            error: function(){ console.ls.log(arguments) }
        });
    },

    /**
     * Saves the new value of a Yes/No switch immediately and tells the user whether it worked.
     * On failure the switch is set back to its previous value.
     * @param {HTMLInputElement} changedInput - The radio input that was just checked
     * @param {string} params - Url encoded POST parameters, without CSRF token
     * @return void
     */
    saveSwitchValue = function(changedInput, params) {
        // Yes/No group: The other radio input of the group holds the previous value
        let previousInput = changedInput.closest('.btn-group').querySelector('input:not(:checked)');
        let onFailure = function(message) {
            if (previousInput) {
                previousInput.checked = true;
            }
            window.LS.ajaxAlerts(message || translate_saveFailed, 'danger', {showCloseButton: true});
        };
        let xhttp = new XMLHttpRequest();
        xhttp.open("POST", editValueParticipantPanel, true);
        xhttp.setRequestHeader('Content-type', 'application/x-www-form-urlencoded');
        xhttp.onload = function() {
            let response = null;
            try {
                response = JSON.parse(xhttp.responseText);
            } catch (e) {
                response = null;
            }
            if (xhttp.status !== 200 || !response) {
                onFailure();
            } else if (response.hasPermission === false) {
                onFailure(response.noPermissionText);
            } else if (response.success !== true) {
                onFailure(response.message);
            } else {
                window.LS.ajaxAlerts(response.message, 'success', {showCloseButton: true});
            }
        };
        xhttp.onerror = function() {
            onFailure();
        };
        xhttp.send(params + "&YII_CSRF_TOKEN=" + LS.data.csrfToken);
    },

    /**
     * Run when user clicks 'Export'
     * Used for all participants, checked participants, or a specific list of IDs.
     * @param {boolean|Array} itemIds - If true, export all participants. If an array, export those IDs. If falsy, read from checked DOM checkboxes.
     * @return
     */
    onClickExport = function(itemIds) {
        var postdata = {
            selectedParticipant: [],
        }; /* csrf is already in ajaxSetup */

        if (Array.isArray(itemIds)) {
            postdata.selectedParticipant = itemIds;
        } else if (!itemIds) {
            // Legacy: read IDs from checked DOM checkboxes
            $('.selector_participantCheckbox:checked').each(function(i,item){
                postdata.selectedParticipant.push($(item).val());
            });
        }
        // If itemIds === true, selectedParticipant stays [] (server exports all)
        $.ajax({
            url: exporttocsvcountall,
            data: postdata,
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            method: 'POST',

            /**
             * @param {string} data
             * @return
             */
            success:  function(data) {
                count = data;
                if(count == 0)
                {
                    $('#exportcsvallnorow').modal('show');
                    $('#exportcsvallnorow').on('shown.bs.modal', function(e) {
                        $(this).find('.exportButton').remove();
                    });
                }
                else
                {
                    $('#exportcsv').modal('show');
                    $('#exportcsv').on('shown.bs.modal', function(e) {
                        var self = this;
                        $('#exportcsv').find('h5.modal-title').text(count);
                        $(this).find('.exportButton').on('click', function() {
                            var dldata = postdata;
                            var val = $('#attributes').val();
                            if (val) {
                                dldata.attributes = val.join('+');
                            } else {
                                dldata.attributes = '';
                            }
                            var dlForm = $("<form></form>")
                                .attr('action', exportToCSVURL)
                                .attr('method', "POST");
                            /* add crsf sice where out of ajax here */
                            $('<input />')
                                .attr('name', LS.data.csrfTokenName)
                                .attr('value', LS.data.csrfToken)
                                .appendTo(dlForm);
                            $.each(dldata, function(key,value){
                                $('<input />')
                                    .attr('name', key)
                                    .attr('value', value)
                                    .appendTo(dlForm);
                            });
                            dlForm.css('display', 'none').appendTo('body').submit();
                            $(self).modal("hide");
                        });

                        $('#select-all').click(function () {
                            if ($('#select-all').is(':checked')) {
                                $('#attributes > option').prop('selected', 'selected');
                                $('#attributes').trigger('change');
                            } else {
                                $('#attributes > option').removeAttr('selected');
                                $('#attributes').trigger('change');
                            }
                        });
                    });
                    /* $.download(exporttocsvall,'searchcondition=dummy',$('#exportcsvallprocessing').dialog("close"));*/
                }
            }
        });
    },

    // Basic settings and bindings that should take place in all three views
    basics = function() {
        // Code for AJAX download
        jQuery.download = function(url, data, method){
            //url and data options required
            if( url && data ){
                //data can be string of parameters or array/object
                data = typeof data == 'string' ? data : jQuery.param(data);
                //split params into form inputs
                var inputs = $("<input type='hidden'>").attr("name", LS.data.csrfTokenName).attr("value", LS.data.csrfToken).get(0).outerHTML;
                jQuery.each(data.split('&'), function(){
                    var pair = this.split('=');
                    inputs+='<input type="hidden" name="'+ pair[0] +'" value="'+ pair[1] +'">';
                });
                //send request
                jQuery('<form action="'+ url +'" method="'+ (method||'post') +'">'+inputs+'</form>')
                    .appendTo('body').submit().remove();
            };
        };
    },

    // JS-bindings especially for the participantPanel
    participantPanel = function(){

        $('#removeAllFilters').on('click', function(e){
            e.preventDefault();
            $('#searchcondition').val('');
            $('#ParticipantFilters').remove();
            $.fn.yiiGridView.update('list_central_participants',{});
            return false;
        });

        $('.action_participant_editModal').on('click', function(e){
            e.preventDefault();
            var data = {modalTarget: 'editparticipant', 'participant_id' : $(this).data('participantId')};
            //url, data, idString, actionButtonClass, formId, gridViewId
            runBaseModal(
                openModalParticipantPanel,
                data,
                'action_save_modal_editParticipant',
                'editPartcipantActiveForm',
                'list_central_participants',
                function (result) {
                    if (!result.error) {
                        window.LS.ajaxAlerts(result.success, 'success', {showCloseButton: true});
                    }
                }
            );
        });

        $('.action_participant_deleteModal').on('click', function(e) {
            e.preventDefault();
            var participantId = String($(this).data('participantId'));
            var data = {modalTarget: 'showdeleteparticipant', 'participant_id' : participantId};
            //url, data, idString, actionButtonClass, formId, gridViewId
            runBaseModal(
                openModalParticipantPanel,
                data,
                'action_save_modal_deleteParticipant',
                'deleteParticipantActiveForm',
                'list_central_participants',
                function (result) {
                    if (!result.error) {
                        LS.gridSelection.markRowDeleted('list_central_participants', participantId);
                        window.LS.ajaxAlerts(result.success, 'success', {showCloseButton: true});
                    }
                }
                );
        });
        $('.action_participant_infoModal').on('click', function(e) {
            e.preventDefault();
            var data = {
                modalTarget: 'showparticipantsurveys',
                participant_id: $(this).data('participantId')
            };
            //url, data, idString, actionButtonClass, formId, gridViewId
            runBaseModal(
                    openModalParticipantPanel,
                    data,
                    'action_save_modal_deleteParticipant',
                    'deleteParticipantActiveForm',
                    'list_central_participants'
                    );
        });
        $('.action_participant_shareParticipant').on('click', function(e) {
            e.preventDefault();
            var data = {modalTarget: 'shareparticipant', 'participant_id' : $(this).data('participantId')};
            //url, data, idString, actionButtonClass, formId, gridViewId
            runBaseModal(
                openModalParticipantPanel,
                data,
                'action_save_modal_shareparticipant',
                'shareParticipantActiveForm',
                'list_central_participants',
                function(result) {
                    if (!result.error) {
                        window.LS.ajaxAlerts(result.success, 'success', {showCloseButton: true});
                    }
                }
            );
        });

        $('#addParticipantToCPP').on('click', function(e){
            e.preventDefault();
            var data = {
                modalTarget: 'editparticipant'
            };
            //url, data, idString, actionButtonClass, formId, gridViewId
            runBaseModal(
                openModalParticipantPanel,
                data,
                'action_save_modal_editParticipant',
                'editPartcipantActiveForm',
                'list_central_participants',
                function(result) {
                    console.ls.log(result);
                    if(!result.error) {
                        window.LS.ajaxAlerts(result.success, 'success', {showCloseButton: true});
                    }
                }
            );
        });

        /**
         * Small icon, add participant to a survey
         */
        $('.action_participant_addToSurvey').on('click', function(e) {
            var data = {
                modalTarget: 'addToSurvey',
                participant_id: $(this).data('participantId')
            };
            //url, data, idString, actionButtonClass, formId, gridViewId
            runBaseModal(
                openModalParticipantPanel,
                data,
                'action_save_modal_addToSurvey',
                'addToSurveyActiveForm',
                'list_central_participants'
            );
        });

        // Toggle all, participant list
        $('#action_toggleAllParticipant').on('click', function() {
            $('.selector_participantCheckbox').prop('checked',$('#action_toggleAllParticipant').prop('checked'));
        });

        // Toggle all, share panel
        $('#action_toggleAllParticipantShare').on('click', function() {
            $('.selector_participantShareCheckbox').prop('checked', $('#action_toggleAllParticipantShare').prop('checked'));
        });

        let changeBlacklistButtons = document.querySelectorAll('.action_changeBlacklistStatus input');
        for (let changeBlacklistButton of changeBlacklistButtons) {
            changeBlacklistButton.addEventListener("change", (event) => {
                let params = "actionTarget=changeBlacklistStatus"
                    + "&participant_id=" + encodeURIComponent(event.target.closest("tr").dataset.participant_id)
                    + "&blacklist=" + event.target.value;
                saveSwitchValue(event.target, params);
            });
        }

        $('#pageSizeParticipantView').on("change", function(){
            $.fn.yiiGridView.update('list_central_participants',{ data:{ pageSizeParticipantView: $(this).val() }});
        });
        if (typeof bindListItemclick === 'function') {
            bindListItemclick();
        }

        if($('#export').hasClass('d-none')){
            $('#export').removeClass('d-none');
        }
    },
    //JS-bindings especially for the attributePanel
    attributePanel = function(){
        $('#addParticipantAttributeName').on('click', function(e){
            e.preventDefault();
            var data = {modalTarget: 'editattribute'};
            runBaseModal(
                openModalParticipantPanel,
                data,
                'action_save_modal_editAttributeName',
                'editAttributeNameActiveForm',
                'list_attributes',
                function(result) {
                    console.ls.log(result);
                    if(!result.error) {
                        window.LS.ajaxAlerts(result.success, 'success', {showCloseButton: true});
                    }
                }
            );
        });
        $('.action_attributeNames_editModal').on('click', function(e){
            e.preventDefault();
            var data = {modalTarget: 'editattribute','attribute_id' : $(this).data('attribute_id')};
            runBaseModal(
                openModalParticipantPanel,
                data,
                'action_save_modal_editAttributeName',
                'editAttributeNameActiveForm',
                'list_attributes'
            );
        });

        $('#action_toggleAllAttributeNames').on('click', function(){
            $('.selector_attributeNamesCheckbox').prop('checked',$('#action_toggleAllAttributeNames').prop('checked'));
        });

        let changeAttributeVisibilityButtons = document.querySelectorAll('.action_changeAttributeVisibility input');
        for (let changeAttributeVisibilityButton of changeAttributeVisibilityButtons) {
            changeAttributeVisibilityButton.addEventListener("change", (event) => {
                let params = "actionTarget=changeAttributeVisibility"
                    + "&attribute_id=" + event.target.closest("tr").dataset.attribute_id
                    + "&visible=" + event.target.value;
                saveSwitchValue(event.target, params);
            });
        }

        let changeAttributeEncryptedButtons = document.querySelectorAll('.action_changeAttributeEncrypted input');
        for (let changeAttributeEncryptedButton of changeAttributeEncryptedButtons) {
            changeAttributeEncryptedButton.addEventListener("change", (event) => {
                let params = "actionTarget=changeAttributeEncrypted"
                    + "&attribute_id=" + event.target.closest("tr").dataset.attribute_id
                    + "&encrypted=" + event.target.value;
                saveSwitchValue(event.target, params);
            });
        }

        $('#pageSizeAttributes').on("change", function(){
            $.fn.yiiGridView.update('list_attributes',{ data:{ pageSizeAttributes: $(this).val() }});
        });

        if(!$('#export').hasClass('d-none')){
            $('#export').addClass('d-none');
        }

        bindAttributeEditModal();
    },

    /**
     * Binds the controls of the Add/Edit attribute modal (dropdown fields and languages).
     * The modal content is loaded via Ajax, so the listeners are delegated from the modal element,
     * which stays in the page. Bound only once per modal element, as the panel bindings run on every pjax load.
     * @return void
     */
    bindAttributeEditModal = function() {
        let modal = document.querySelector(baseModal);
        if (!modal || modal.dataset.attributeEditBound) {
            return;
        }
        modal.dataset.attributeEditBound = '1';

        modal.addEventListener('change', function(event) {
            if (event.target.id === 'ParticipantAttributeName_attribute_type') {
                let dropdownEdit = modal.querySelector('#ParticipantAttributeNamesDropdownEdit');
                if (dropdownEdit) {
                    dropdownEdit.style.display = event.target.value === 'DD' ? '' : 'none';
                }
            }
        });

        modal.addEventListener('click', function(event) {
            let button = event.target.closest('button');
            if (!button || !modal.contains(button)) {
                return;
            }
            if (button.id === 'addDropdownField') {
                event.preventDefault();
                addAttributeDropdownField(modal);
            } else if (button.classList.contains('action_delDropdownField')) {
                event.preventDefault();
                button.closest('div.control-group').remove();
            } else if (button.id === 'addLanguageField') {
                event.preventDefault();
                addAttributeLanguageField(modal);
            } else if (button.classList.contains('action_delLanguageField')) {
                event.preventDefault();
                deleteAttributeLanguage(modal, button.closest('div.ex-form-group'));
            } else if (button.classList.contains('action_delNewLanguageField')) {
                event.preventDefault();
                button.closest('div.ex-form-group').remove();
            }
        });
    },

    /**
     * Adds an empty dropdown field to the Add/Edit attribute modal, copied from the hidden template.
     * @param {HTMLElement} modal - The modal containing the attribute form
     * @return void
     */
    addAttributeDropdownField = function(modal) {
        let field = modal.querySelector('#dummyDropdownInputGroup').cloneNode(true);
        field.removeAttribute('id');
        field.querySelectorAll('input').forEach(function(input) {
            input.name = 'ParticipantAttributeNamesDropdown[]';
        });
        modal.querySelector('#ParticipantAttributeNamesDropdownEditList').appendChild(field);
    },

    /**
     * Adds a name input for the language selected in the Add/Edit attribute modal, copied from the hidden template.
     * @param {HTMLElement} modal - The modal containing the attribute form
     * @return void
     */
    addAttributeLanguageField = function(modal) {
        let languageSelect = modal.querySelector('#ParticipantAttributeName_addLanguage_language');
        let langKey = languageSelect.value;
        if (langKey === '') {
            return;
        }
        let languageName = languageSelect.options[languageSelect.selectedIndex].text;
        let languagesList = modal.querySelector('#languagesList');
        let languageField = modal.querySelector('#dummyLanguageInputGroup').cloneNode(true);
        languageField.removeAttribute('id');
        languageField.dataset.lang = langKey;
        let input = languageField.querySelector('input.selector_languageAddInput');
        input.name = 'ParticipantAttributeNameLanguages[' + langKey + ']';
        input.id = 'ParticipantAttributeNameLanguages_' + langKey;
        let label = languageField.querySelector('label.selector_languageAddLabel');
        label.htmlFor = input.id;
        label.textContent = languageName;
        languageField.querySelector('.action_delNewLanguageField')
            .setAttribute('aria-label', languagesList.dataset.removeLanguageLabel.replace('%s', languageName));
        languagesList.appendChild(languageField);
    },

    /**
     * Deletes a saved language of an attribute via Ajax and removes its input from the Add/Edit attribute modal.
     * @param {HTMLElement} modal - The modal containing the attribute form
     * @param {HTMLElement} languageField - The form group of the language, with its code in data-lang
     * @return void
     */
    deleteAttributeLanguage = function(modal, languageField) {
        let attributeIdInput = modal.querySelector('#ParticipantAttributeName_attribute_id');
        // Adding new attribute: No id yet, can't delete
        if (!attributeIdInput || !attributeIdInput.value) {
            window.LS.ajaxAlerts(modal.querySelector('#languagesList').dataset.atLeastOneLanguage, 'danger');
            return;
        }
        let xhttp = new XMLHttpRequest();
        xhttp.open('POST', deleteLanguageFromAttributeUrl, true);
        xhttp.setRequestHeader('Content-type', 'application/x-www-form-urlencoded');
        xhttp.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        xhttp.onload = function() {
            let response = null;
            try {
                response = JSON.parse(xhttp.responseText);
            } catch (e) {
                response = null;
            }
            if (response && response.success) {
                languageField.remove();
            } else if (response && response.error) {
                window.LS.ajaxAlerts(response.error.message, 'danger');
            } else if (response && response.hasPermission === false) {
                window.LS.ajaxAlerts(response.noPermissionText, 'danger');
            } else {
                window.LS.ajaxAlerts(translate_saveFailed, 'danger');
            }
        };
        xhttp.onerror = function() {
            window.LS.ajaxAlerts(translate_saveFailed, 'danger');
        };
        xhttp.send(new URLSearchParams({
            attribute_id: attributeIdInput.value,
            lang: languageField.dataset.lang,
            YII_CSRF_TOKEN: LS.data.csrfToken
        }).toString());
    },
    //JS-bindings especially for the sharePanel
    sharePanel = function() {
        $('#action_toggleAllParticipant').on('click', function(){
            $('.selector_participantCheckbox').prop('checked', $('#action_toggleAllParticipant').prop('checked'));
        });

        let changeSharedEditableStatusButtons = document.querySelectorAll('.action_changeEditableStatus input');
        for (let changeSharedEditableStatusButton of changeSharedEditableStatusButtons) {
            changeSharedEditableStatusButton.addEventListener("change", (event) => {
                let params = "actionTarget=changeSharedEditableStatus"
                    + "&participant_id=" + encodeURIComponent(event.target.closest("tr").dataset.participant_id)
                    + "&can_edit=" + event.target.value
                    + "&share_uid=" + event.target.closest('tr').dataset.share_uid;
                saveSwitchValue(event.target, params);
            });
        }

        $('#pageSizeShareParticipantView').on("change", function(){
            $.fn.yiiGridView.update('share_central_participants',{ data:{ pageSizeShareParticipantView: $(this).val() }});
        });
        if($('#export').hasClass('d-none')){
            $('#export').removeClass('d-none');
        }
    },
    importPanel = function(){
        if(!$('#export').hasClass('d-none')){
            $('#export').addClass('d-none');
        }
    },
    blacklistPanel = function(){
        if(!$('#export').hasClass('d-none')){
            $('#export').addClass('d-none');
        }
    },
    /**
     * Modal for sharing checked items, massive action
     * @param {array} participantIds - Array of participant ids
     * @return
     */
    shareMassiveAction = function(participantIds) {
        var data = {
            modalTarget: 'shareparticipant',
            participantIds: participantIds
        };
        runBaseModal(
            openModalParticipantPanel,
            data,
            'action_save_modal_shareparticipant',
            'shareParticipantActiveForm',
            'list_central_participants'
        );
    },

    /**
     * Modal for adding participants to a survey.
     * Used by massive action.
     * @param {array} participantIds - Array of participant ids
     * @return
     */
    addParticipantToSurvey = function(participantIds) {
        var data = {
            modalTarget: 'addToSurvey',
            participant_id: participantIds.join(',')
        };
        runBaseModal(
            openModalParticipantPanel,
            data,
            'action_save_modal_addToSurvey',
            'addToSurveyActiveForm',
            'list_central_participants'
        );
    },

    /**
     * Call server to delete ONE single participant share
     * @param {string} url
     * @param {string} participantId
     * @param {string} shareUid
     * @return
     */
    deleteSingleParticipantShare = function(url, participantId, shareUid) {
        $.ajax({
            url: url,
            data: {participantId: participantId, shareUid: shareUid},
            method: "POST",
            dataType: 'json',
            success: function(result){
                $.fn.yiiGridView.update('share_central_participants',{});
            }
        });
    },

    /**
     * Bind all JS functions to button clicks
     * @return
     */
    bindButtons = function() {

        $(document).trigger("actions-updated");
        basics();
        switch($('#locator').data('location')){
            case 'participants' : participantPanel(); break;
            case 'attributes'   : attributePanel(); break;
            case 'sharepanel'   : sharePanel(); break;
            case 'import'       : importPanel(); break;
            case 'blacklist'    : blacklistPanel(); break;
        }
        /**
         * @TODO rewrite export
         */
        $('#export').click(function() { onClickExport(true); });

        window.LS.doToolTip();
    };

    return {
        basics: basics,
        runBaseModal: runBaseModal,
        participantPanel: participantPanel,
        attributePanel: attributePanel,
        sharePanel: sharePanel,
        importPanel : importPanel,
        blacklistPanel : blacklistPanel,
        onClickExport: onClickExport,
        bindButtons: bindButtons,
        shareMassiveAction: shareMassiveAction,
        addParticipantToSurvey: addParticipantToSurvey,
        deleteSingleParticipantShare: deleteSingleParticipantShare
    };

})();

/**
 * ?
 */
function rejectParticipantShareAjax(participant_id){
    var runRejectParticipantShareAjax = function(){
        $.ajax({
            url: editValueParticipantPanel,
            data: {participant_id : participant_id, actionTarget: 'rejectShareParticipant'},
            method: "POST",
            dataType: 'json',
            success: function(result){
                window.LS.ajaxAlerts(result.success, 'success', {showCloseButton: true});
                $.fn.yiiGridView.update('share_central_participants',{});
            }
        });
    };
    return runRejectParticipantShareAjax;
}

/**
 * ?
 */
function deleteAttributeAjax(attribute_id){
    var runDeleteAttributeAjax = function(){
        $.ajax({
            url: editValueParticipantPanel,
            data: {attribute_id : attribute_id, actionTarget: 'deleteAttribute'},
            method: "POST",
            dataType: 'json',
            success: function (result){
                if (result && result.hasPermission === false) {
                    window.LS.ajaxAlerts(result.noPermissionText, 'danger', {showCloseButton: true});
                    return;
                }
                window.LS.ajaxAlerts(result.success, 'success', {showCloseButton: true});
                $.fn.yiiGridView.update('list_attributes',{});
            }
        })
    }
    return runDeleteAttributeAjax;
}

/**
 * ?
 */
function insertSearchCondition(id, options){
    options.data.searchcondition=$('#searchcondition').val();
    return options;
}
$(document).on('ready  pjax:scriptcomplete', (LS.CPDB.bindButtons));
