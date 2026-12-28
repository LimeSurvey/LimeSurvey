// $Id: globalsettings.js 8964 2010-07-20 20:46:47Z anishseth $

// Namespace
var LS = LS || {  onDocumentReady: {} };

$(document).on('ready  pjax:scriptcomplete', function(){
    $("input:radio[id^='emailmethod']").on('change',Emailchange);
    Emailchange();
    $("input:radio[id^='bounceaccounttype']").on('change',BounceChange);
    BounceChange();
    $("#defaultlang").change(defaultLanguageChange);
    $('#btnRemove').click(removeLanguages);
    $('#btnAdd').click(addLanguages);
    $("#frmglobalsettings").submit(UpdateRestrictedLanguages);

    // Intercept save button clicks to validate before the central save controller runs
    $(document).on('click.emailPluginValidation', '#save-form-button, #save-and-close-form-button', function(e) {
        var formId = $(this).attr('data-form-id');
        if (formId === 'frmglobalsettings' && !validateEmailMethodPlugin()) {
            e.preventDefault();
            e.stopImmediatePropagation();
        }
    });

    var getStorageUrl = '';
    // Only one calculation at a time: a second one would end the loading state of the first too early
    var storageRequestPending = false;
    $('#global-settings-calculate-storage').on(
        'click',
        function(ev) {
            ev.preventDefault();
            if (storageRequestPending) {
                return false;
            }
            storageRequestPending = true;
            var url = $('input[name="global-settings-storage-url"]').val();
            var $container = $('#global-settings-storage');
            var $status = $('#global-settings-storage-status');
            var $error = $('#global-settings-storage-error');
            $error.text('');
            $status.text($status.data('loading') || '');
            $container.attr('aria-busy', 'true');
            LS.AjaxHelper.ajax({
                url: url,
                method: 'GET'
            }).done(function (response) {
                if (response && response.loggedIn && response.hasPermission && !response.error && response.outputType === 'jsonoutputhtml') {
                    $status.text('');
                    // The result replaced the button. If focus was lost with it, move focus to the result heading.
                    // If the user has moved on to another field meanwhile, leave focus there.
                    if (!document.activeElement || document.activeElement === document.body) {
                        $('#global-settings-storage-heading').trigger('focus');
                    }
                    // Focusing the heading only reads "Overview": also announce the storage totals (the first list of
                    // the result). Set a moment later, so the announcement isn't dropped in favour of the focus change.
                    var totals = $.trim($('#global-settings-storage dl').first().text().replace(/\s+/g, ' '));
                    setTimeout(function () {
                        $status.text(totals);
                    }, 500);
                    return;
                }
                $status.text('');
                if (response && response.error && response.error.message) {
                    $error.text(response.error.message);
                } else if (response && response.loggedIn && !response.hasPermission) {
                    $error.text(response.noPermissionText || $error.data('error'));
                }
            }).fail(function (jqXHR) {
                $status.text('');
                // 401: the "logged out" modal is shown instead (ajaxHelper.js)
                if (jqXHR.status !== 401) {
                    $error.text($error.data('error'));
                }
            }).always(function () {
                storageRequestPending = false;
                $container.attr('aria-busy', 'false');
            });
            return false;
        }
    );

    // Code copied from: https://stackoverflow.com/questions/18999501/bootstrap-3-keep-selected-tab-on-page-refresh
    var activeTab = localStorage.getItem('activeTab');
    if (location.hash) {
        $('a[href=\'' + location.hash + '\']').tab('show');
    } else if (activeTab) {
        $('a[href="' + activeTab + '"]').tab('show');
    }
    $('body').on('click', 'a[data-bs-toggle=\'tab\']', function (e) {
        e.preventDefault();
        var tab_name = this.getAttribute('href');
        if (history.pushState) {
            history.pushState(null, null, tab_name);
        }
        else {
            location.hash = tab_name;
        }
        localStorage.setItem('activeTab', tab_name);

        $(this).tab('show');
        return false;
    });
    $(window).on('popstate', function () {
        var anchor = location.hash ||
            $('a[data-bs-toggle=\'tab\']').first().attr('href');
        $('a[href=\'' + anchor + '\']').tab('show');
    });

    bindSendTestEmail();
});

// Add a language to available languages if it was selected as default language
function defaultLanguageChange(ui,evt){
    if ($("#includedLanguages").containsOption($('#defaultlang').val())==false)
    {
        $("#excludedLanguages option[value='"+$('#defaultlang').val()+"']").remove().appendTo('#includedLanguages');
        $("#includedLanguages").sortOptions();
    }
}

function removeLanguages(ui,evt)
{
    // Do not allow to remove the standard language
    if ($("#includedLanguages option[value="+$('#defaultlang').val()+"]:selected").length>0)
    {
        $("#includedLanguages option[value='"+$('#defaultlang').val()+"']").prop("selected", false);
        alert (msgCantRemoveDefaultLanguage);
    }
    var options = $('#includedLanguages option:selected').sort().clone();
    announceLanguageChange('removed', options);
    $('#excludedLanguages').append(options);    
    $('#includedLanguages option:selected').remove();
    var options = $("#excludedLanguages option");                    // Collect options         
    options.detach().sort(function(a,b) {               // Detach from select, then Sort
        var at = $(a).text();
        var bt = $(b).text();         
        return (at > bt)?1:((at < bt)?-1:0);            // Tell the sort function how to order
    });
    options.appendTo("#excludedLanguages");      
}

function addLanguages(ui,evt)
{
    var options = $('#excludedLanguages option:selected').sort().clone();
    announceLanguageChange('added', options);
    $('#includedLanguages').append(options);    
    $('#excludedLanguages option:selected').remove();
    var options = $("#includedLanguages option");                    // Collect options         
    options.detach().sort(function(a,b) {               // Detach from select, then Sort
        var at = $(a).text();
        var bt = $(b).text();         
        return (at > bt)?1:((at < bt)?-1:0);            // Tell the sort function how to order
    });
    options.appendTo("#includedLanguages");     
}

/**
 * Announces the languages that were moved between the visible and hidden list to screen readers.
 * @param {string} type 'added' or 'removed'
 * @param {jQuery} options The moved options
 */
function announceLanguageChange(type, options)
{
    var $status = $('#languageSelection-status');
    if (!$status.length || !options.length) {
        return;
    }
    var names = options.map(function () {
        return $.trim($(this).text());
    }).get().join(', ');
    $status.text(String($status.data(type) || '%s').replace(/%(1\$)?s/, function () {
        return names;
    }));
}

function UpdateRestrictedLanguages(){
    aString='';
    $("#includedLanguages option").each(function(){
        aString=aString+' '+$(this).val();
    });
    $('#restrictToLanguages').val($.trim(aString));
}

function Emailchange(ui,evt)
{
    const selectedMethod = $('#emailmethod input:radio:checked').val();

    // Hide all method-specific settings, then show only the relevant ones
    $('.email-method-setting').hide();
    if (selectedMethod === 'smtp') {
        $('.email-method-smtp').show();
    } else if (selectedMethod === 'plugin') {
        $('.email-method-plugin').show();
    }
}

function validateEmailMethodPlugin() {
    var selectedMethod = $('#emailmethod input:radio:checked').val();
    if (selectedMethod === 'plugin' && $('#emailplugin').val() === '') {
        LS.LsGlobalNotifier.createAlert(msgEmailPluginRequired, 'danger', {showCloseButton: true});
        return false;
    }
    return true;
}

function BounceChange(ui,evt)
{
    bounce_disabled=($('#bounceaccounttype input:radio:checked').val()=='off');
    if (bounce_disabled==true) {
        bounce_disabled='disabled';
        $('#bounceencryption label').addClass('disabled');
    }
    else {
        bounce_disabled='';
        $('#bounceencryption label').removeClass('disabled');
    }
    $("#bounceaccounthost").prop('disabled',bounce_disabled);
    $("#bounceaccountuser").prop('disabled',bounce_disabled);
    $("#bounceaccountpass").prop('disabled',bounce_disabled);
    $("#bounceaccountmailbox").prop('disabled',bounce_disabled);
}

function bindSendTestEmail() {
    // Bind "Send Test Email" action
    $(document).on('click', '#sendtestemailbutton', function (event) {
        event.preventDefault();
        var button = $(this);
        var modal = $('#sendtestemail-confirmation-modal');
        var status = $('#sendtestemail-status');
        // Ignore further clicks while the dialog is loading
        if (button.attr('aria-busy') === 'true') {
            return;
        }
        button.attr('aria-busy', 'true');
        status.removeAttr('role').text(status.data('loading-text'));
        modal.find('.modal-content').html('');
        $.ajax({
            url: button.data('href'),
            success: function (html) {
                status.text('');
                // The dialog is inside the Email settings tab: if the user switched tabs meanwhile, it would open hidden behind its backdrop
                if (!button.is(':visible')) {
                    return;
                }
                modal.find('.modal-content').html(html);
                // The dialog was opened by script, so Bootstrap doesn't return focus to the button on close
                modal.one('hidden.bs.modal', function () {
                    button.trigger('focus');
                });
                // The title is part of the loaded content: the dialog is shown once it has its name
                modal.modal('show');
            },
            error: function (jqXHR) {
                // An expired session (401) already shows the "You have been logged out" dialog
                if (jqXHR.status === 401) {
                    status.text('');
                    return;
                }
                status.attr('role', 'alert').text(status.data('error-text'));
            },
            complete: function () {
                button.removeAttr('aria-busy');
            }
        });
    });
}
