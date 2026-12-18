var UserManagement = function () {
    var loaderSpinner = '  <div class="ls-flex ls-flex-column align-items-center align-content-center" style="height: 200px;">';
    loaderSpinner += '    <div id="loader-usermanagement" class="loader--loaderWidget ls-flex ls-flex-column align-content-center align-items-center" style="min-height: 100%;">';
    loaderSpinner += '      <div class="ls-flex align-content-center align-items-center">';
    loaderSpinner += '        <div class="loader-adminpanel text-center" :class="extraClass">';
    loaderSpinner += '            <div class="contain-pulse animate-pulse">';
    loaderSpinner += '                <div class="square"></div>';
    loaderSpinner += '                <div class="square"></div>';
    loaderSpinner += '                <div class="square"></div>';
    loaderSpinner += '                <div class="square"></div>';
    loaderSpinner += '            </div>';
    loaderSpinner += '          </div>';
    loaderSpinner += '        </div>';
    loaderSpinner += '      </div>';
    loaderSpinner += '    </div>';

    var loaderHtml = '<div class="modal-body">';
    loaderHtml += loaderSpinner;
    loaderHtml += '  </div>';
    loaderHtml += '</div>';

    var triggerRunAction = function (el) {
        return function () {
            runAction(el);
        }
    };

    var runAction = function (el) {
        $('#in_survey_common_action').append('<div class="UserManagement-loading">' + loaderSpinner + '</div>');
        var url = $(el).data('url'),
            action = $(el).data('action'),
            user = $(el).data('user'),
            userid = $(el).data('userid');
        var form = $('<form></form>');
        form.attr('method', 'post');
        form.attr('action', url);
        form.append('<input type="hidden" name="userid" value="' + userid + '" />');
        form.append('<input type="hidden" name="action" value="' + action + '" />');
        form.append('<input type="hidden" name="user" value="' + user + '" />');
        form.append($("<input type='hidden'>").attr("name", LS.data.csrfTokenName).attr("value", LS.data.csrfToken));
        form.appendTo('body');
        form.submit();
    };

    var triggerModalClose = function () {
        $('#UserManagement-action-modal').find('.modal-content').empty();
        nameModal();
        $.fn.yiiGridView.update('usermanagement--identity-gridPanel', {});
        $('#UserManagement-action-modal').modal('hide');
    };

    /**
     *
     * @param {string} modalSize empty string means ---> a default size (modal-dialog) 600px is taken
     *                           otherwise it could be 'modal-lg' or 'modal-sm' defining the size of
     *                           modal view
     */
    /**
     * Name the modal by the title of its content. Without content (closed, loading) the reference
     * would point to elements that do not exist, then the aria-label of the modal names it.
     */
    var nameModal = function () {
        var modal = $('#UserManagement-action-modal');
        var ids = ['UserManagement-action-modal-title', 'UserManagement-action-modal-title-dialogsr'].filter(function (id) {
            return modal.find('#' + id).length > 0;
        });
        if (ids.length) {
            modal.attr('aria-labelledby', ids.join(' '));
        } else {
            modal.removeAttr('aria-labelledby');
        }
    };

    var startModalLoader = function (modalSize) {
        $('#UserManagement-action-modal').find('.modal-content').html(loaderHtml);
        nameModal();
        let modalDialog = $('#usermanagement-modal-doalog');
        if(modalSize===''){
            modalDialog.removeClass('modal-lg');
        }else{
            modalDialog.addClass(modalSize);
        }
        $('#UserManagement-action-modal').modal('show');
        announceLoading();
    };

    var startSubmit = function () {
        $('#submitForm').append(
            '<i class="ri-loader-2-fill remix-pulse UserManagement-spinner"></i>'
        ).prop('disabled', true);
        var status = $('#UserManagement-action-modal-status');
        status.text(status.data('loading-text'));
    };
    var stopSubmit = function () {
        $('.UserManagement-spinner').remove();
        $('#submitForm').prop('disabled', false);
        $('#UserManagement-action-modal-status').text('');
    };

    /**
     * Ask for confirmation before submitting when the submit button has a data-confirm-message,
     * e.g. saving user permissions removes the roles of the user.
     * With data-confirm-if-filled, the confirmation is only asked when the field with this name has a value.
     *
     * @param {HTMLFormElement} form
     * @param {HTMLElement} submitter
     * @return {boolean} true if the submit has to wait for the confirmation
     */
    var confirmSubmit = function (form, submitter) {
        var confirmationModal = document.getElementById('confirmation-modal');
        if (!submitter || !submitter.dataset.confirmMessage || submitter.dataset.confirmed || !confirmationModal) {
            return false;
        }
        if (submitter.dataset.confirmIfFilled) {
            var value = $(form).find('[name="' + submitter.dataset.confirmIfFilled + '"]').val();
            if (!value || value.length === 0) {
                return false;
            }
        }
        var relatedTarget = $('<span>').data({
            title: submitter.dataset.confirmTitle,
            message: submitter.dataset.confirmMessage,
            btntext: submitter.dataset.confirmBtntext,
            btnclass: 'btn-danger',
        })[0];
        // Stack the confirmation and its backdrop above the open user management modal
        $(confirmationModal).css('z-index', 1065).one('hidden.bs.modal', function () {
            $(this).css('z-index', '');
        });
        bootstrap.Modal.getOrCreateInstance(confirmationModal).show(relatedTarget);
        $('.modal-backdrop').last().css('z-index', 1060);
        $(confirmationModal).find('.btn-ok').off('click').on('click', function () {
            bootstrap.Modal.getOrCreateInstance(confirmationModal).hide();
            submitter.dataset.confirmed = '1';
            form.requestSubmit(submitter);
        });
        return true;
    };

    var wireForm = function () {
        // The import form is a normal multipart submit (page reload): Only show and announce the loading state
        $('#UserManagement--modalform--import').on('submit.USERMANAGERMODAL', function () {
            startSubmit();
        });
        $('#UserManagement--modalform').on('submit.USERMANAGERMODAL', function (e) {
            e.preventDefault();
            const buttonClassName = e.originalEvent.submitter.className;
            // Do nothing for outline-secondary (close) button.
            if (buttonClassName.includes('outline-secondary')) {
                return false;
            }
            if (confirmSubmit(this, e.originalEvent.submitter)) {
                return false;
            }
            $('#UserManagement--errors').addClass('d-none').removeClass('alert alert-danger');
            startSubmit();
            var data = $('#UserManagement--modalform').serializeArray();
            $.ajax({
                url: $('#UserManagement--modalform').attr('action'),
                data: data,
                method: 'POST',
                dataType: 'json',
                success: function (result) {
                    stopSubmit();
                    if (result.success === true)
                    {
                        $('#UserManagement--modalform').off('submit.USERMANAGERMODAL');
                        $('#UserManagement-action-modal').find('.modal-content').html(result.html);
                        nameModal();
                        if (!result.hasOwnProperty('html')) {
                            var isDelete = /\/deleteUser/.test($('#UserManagement--modalform').attr('action'));
                            if (isDelete) {
                                var userId = data.find(function(f) { return f.name === 'userid'; });
                                if (userId) {
                                    LS.gridSelection.markRowDeleted('usermanagement--identity-gridPanel', userId.value);
                                }
                            }
                            triggerModalClose();
                            window.LS.ajaxAlerts(result.message, 'success', {showCloseButton: true, useHtml: true, showIcon: true});
                            if (result.hasOwnProperty('href')) {
                                setTimeout(function() {
                                    const modalSize = result.hasOwnProperty('modalsize') ? result.modalsize : '';
                                    openModal(result.href, modalSize);
                                }, 500);
                            }
                            return;
                        }
                        // The focused submit button was replaced: Move focus to the first field of the new step
                        $('#UserManagement-action-modal .modal-body')
                            .find('select, input:not([type=hidden]), textarea')
                            .first()
                            .trigger('focus');
                        $('#exitForm').on('click.USERMANAGERMODAL', function (e) {
                            e.preventDefault();
                            $('#exitForm').off('click.USERMANAGERMODAL');
                            triggerModalClose();
                        });
                        return;
                    }
                    $("#usermanagement-modal-doalog").offset({ top: 10 });
                    $('#UserManagement--errors').html(result.errors).removeClass('d-none').addClass('alert alert-danger').focus();
                },
                error: function (request, status, error) {
                    stopSubmit();
                    if (request && request.responseJSON && request.responseJSON.message) {
                        $('#UserManagement--errors').html(
                            LS.LsGlobalNotifier.createAlert(
                                request.responseJSON.message,
                                'danger',
                                {showCloseButton: true, timeout: 10000}
                            )
                        ).removeClass('d-none').focus();
                    } else {
                        alert('An error occured while trying to save, please reload the page Code:1571926261195');
                    }
                }
            });
        });

        $('#exitForm').on('click.AUMMODAL', function (e) {
            e.preventDefault();
            $('#exitForm').off('click.AUMMODAL');
            triggerModalClose();
        });
    };

    var wireTemplatePermissions = function () {
        $('#UserManagement--action-userthemepermissions-select-all').on('click', function (e) {
            let templatePermissionButtons = document.querySelectorAll('.UserManagement--themepermissions-themeswitch');
            for (let templatePermissionButton of templatePermissionButtons) {
                templatePermissionButton = templatePermissionButton.querySelector('input');
                if (!templatePermissionButton.checked) {
                    templatePermissionButton.checked = true;
                }
            }
        });
        $('#UserManagement--action-userthemepermissions-select-none').on('click', function (e) {
            let templatePermissionButtons = document.querySelectorAll('.UserManagement--themepermissions-themeswitch');
            for (let templatePermissionButton of templatePermissionButtons) {
                if (templatePermissionButton.querySelector('input').checked) {
                    templatePermissionButton.querySelector('input:last-of-type').checked = true;
                }
            }
        });
    };

    /**
     * Show the permissions the user already has in another way (e.g. by a global permission)
     * as indeterminate when they are not set here
     *
     * @param {jQuery} checkboxes
     */
    var updateIndeterminatePermissions = function (checkboxes) {
        checkboxes.filter('[data-indeterminate=1]').each(function () {
            this.indeterminate = !this.checked;
        });
    };

    /**
     * Check or uncheck permission checkboxes, this also ends the mixed state of the mass edit
     *
     * @param {jQuery} checkboxes
     * @param {boolean} bChecked
     * @return {jQuery}
     */
    var setPermissionsChecked = function (checkboxes, bChecked) {
        checkboxes.prop('checked', bChecked).prop('indeterminate', false).data('mixed', false);
        updateIndeterminatePermissions(checkboxes);
        return checkboxes;
    };

    var wirePermissions = function (root) {
        // Multiple modals on the User Management page (single-user edit and the
        // massive-action batch edit) reuse the same ids, so everything must be
        // scoped to the modal actually being wired instead of matching whichever
        // one of the duplicate-id elements happens to be first/visible in the DOM.
        var rootObject = root ? $(root) : $('#UserManagement-action-modal');
        var tableObject = rootObject.find('#UserManagement--userpermissions-table');

        updateIndeterminatePermissions(tableObject.find('input:checkbox'));
        tableObject.on('change', 'input:checkbox[data-indeterminate=1]', function () {
            updateIndeterminatePermissions($(this));
        });

        var updateRowGeneralState = function (row) {
            var specificInputs = row.find('.specific-settings-block input:checkbox');
            var checkedCount = specificInputs.filter(':checked').length;
            var mixedCount = specificInputs.filter(function () { return $(this).data('mixed') === true; }).length;
            var generalSelector = row.find('.general-row-selector');
            if (checkedCount === 0 && mixedCount === 0) {
                generalSelector.prop('checked', false).prop('indeterminate', false).removeClass('incomplete-selection');
            } else if (checkedCount === specificInputs.length) {
                generalSelector.prop('checked', true).prop('indeterminate', false).removeClass('incomplete-selection');
            } else {
                generalSelector.prop('checked', true).prop('indeterminate', true).addClass('incomplete-selection');
            }
        };

        var updateSelectAllState = function () {
            var selectAllCheckbox = rootObject.find('.selector--select-all-permissions');
            if (!selectAllCheckbox.length) {
                return;
            }
            var enabledInputs = tableObject.find('.specific-settings-block input:checkbox:not(:disabled)');
            var checkedCount = enabledInputs.filter(':checked').length;
            if (checkedCount === 0) {
                selectAllCheckbox.prop('checked', false).prop('indeterminate', false);
            } else if (checkedCount === enabledInputs.length) {
                selectAllCheckbox.prop('checked', true).prop('indeterminate', false);
            } else {
                selectAllCheckbox.prop('checked', false).prop('indeterminate', true);
            }
        };

        tableObject.on('click', '.general-row-selector', function () {
            var bChecked = this.checked;
            var row = $(this).closest('tr');
            // Permissions the current user may not grant are disabled and keep their state
            setPermissionsChecked(row.find('.specific-settings-block input:checkbox:not(:disabled)'), bChecked);
            updateRowGeneralState(row);
            updateSelectAllState();
        });

        tableObject.on('change', '.specific-settings-block input:checkbox', function () {
            updateRowGeneralState($(this).closest('tr'));
            updateSelectAllState();
        });

        rootObject.find('#perm_superadmin_read').on(' click', function () {
            setPermissionsChecked(tableObject.find('input'), this.checked).fadeTo(1, 1);
            tableObject.find('tbody tr').each(function () {
                updateRowGeneralState($(this));
            });
            updateSelectAllState();
        })

        rootObject.find('.selector--select-all-permissions').on('click', function () {
            var bChecked = this.checked;
            setPermissionsChecked(tableObject.find('input:checkbox:not(:disabled)'), bChecked);
            tableObject.find('.general-row-selector').removeClass('incomplete-selection');
            updateIndeterminatePermissions(tableObject.find('.specific-settings-block input:checkbox'));
            updateSelectAllState();
        });

        tableObject.find('tbody tr').each(function () {
            var row = $(this);
            // Nothing to change in this row: The row selector would only pretend to
            if (!row.find('.specific-settings-block input:checkbox:not(:disabled)').length) {
                row.find('.general-row-selector').prop('disabled', true);
            }
            updateRowGeneralState(row);
        });
        updateSelectAllState();

        rootObject.find('#permission-modal-exitForm').on('click', function(e){
            e.preventDefault();
            triggerModalClose();
        });
    };

    /**
     * Put the permissions changed in the mass edit as hidden inputs into the modal, the massive action posts them.
     * A permission that is still mixed or back at its loaded state is not posted, so it is not changed for any user.
     *
     * @param {jQuery} container
     */
    var setChangedMassPermissions = function (container) {
        var changedPermissions = container.find('.selector--changed-permissions').empty();
        container.find('.specific-permission-selector').each(function () {
            var initialState = $(this).data('initial-state');
            if (initialState === undefined || this.indeterminate) {
                return;
            }
            if (initialState !== 'mixed' && this.checked === (initialState === 'checked')) {
                return;
            }
            $('<input type="hidden" class="custom-data" />')
                .attr('name', this.name)
                .val(this.checked ? 1 : 0)
                .appendTo(changedPermissions);
        });
    };

    /**
     * Show the permissions of the users selected for the mass edit: Checked if all of them have it, a dash if only
     * some of them have it. Clicking a mixed checkbox cycles through checked, unchecked and mixed again.
     */
    var wireMassPermissions = function () {
        var gridId = 'usermanagement--identity-gridPanel';
        var rootObject = $('#floating-actions-modal-' + gridId + '-batchPermissions-1');
        var container = rootObject.find('.selector--edit-permissions-container');
        var tableObject = container.find('#UserManagement--userpermissions-table');
        // The modal body is replaced by a fresh copy when the modal is closed, so a wired table is still open
        if (!tableObject.length || tableObject.data('wired')) {
            return;
        }
        tableObject.data('wired', true);

        var okButton = rootObject.find('.btn-ok');
        var allCheckboxes = tableObject.find('input:checkbox');
        var checkboxes = tableObject.find('.specific-permission-selector');
        okButton.prop('disabled', true);
        allCheckboxes.prop('disabled', true);
        container.attr('aria-busy', 'true');
        rootObject.one('hidden.bs.modal', function () {
            okButton.prop('disabled', false);
        });
        if (!rootObject.data('changed-permissions-wired')) {
            rootObject.data('changed-permissions-wired', true);
            // Capturing, so the hidden inputs are there before the massive action collects the data on click
            rootObject[0].addEventListener('click', function (e) {
                if ($(e.target).closest('.btn-ok').length) {
                    setChangedMassPermissions(rootObject.find('.selector--edit-permissions-container'));
                }
            }, true);
        }

        var userIds = (window.LS && LS.gridSelection && typeof LS.gridSelection.getAll === 'function')
            ? LS.gridSelection.getAll(gridId)
            : $('#' + gridId).yiiGridView('getChecked', 'uid');
        var postData = { sItems: JSON.stringify(userIds) };
        postData[LS.data.csrfTokenName] = LS.data.csrfToken;
        $.post(container.data('states-url'), postData).done(function (data) {
            if (!data || !data.success) {
                container.find('.selector--permission-states-error').removeClass('d-none');
                container.attr('aria-busy', 'false');
                return;
            }
            var hasMixed = false;
            checkboxes.each(function () {
                var permissionCounts = data.counts[$(this).data('permission')] || {};
                var count = permissionCounts[$(this).data('crud')] || 0;
                var state = count === 0 ? 'unchecked' : (count >= data.total ? 'checked' : 'mixed');
                $(this).data('initial-state', state);
                this.checked = state === 'checked';
                if (state === 'mixed') {
                    hasMixed = true;
                    this.indeterminate = true;
                    $(this).data('mixed', true).attr('aria-describedby', 'batch-permission-mixed-help');
                }
            });
            container.find('#batch-permission-mixed-help').toggleClass('d-none', !hasMixed);

            tableObject.on('click', '.specific-permission-selector', function () {
                if ($(this).data('initial-state') !== 'mixed') {
                    return;
                }
                // The browser already toggled the checkbox: Coming from unchecked goes back to mixed
                if (this.checked && $(this).data('mixed') !== true) {
                    this.checked = false;
                    this.indeterminate = true;
                    $(this).data('mixed', true);
                } else {
                    $(this).data('mixed', false);
                }
            });

            allCheckboxes.prop('disabled', false);
            okButton.prop('disabled', false);
            container.attr('aria-busy', 'false');
            wirePermissions(rootObject);
        }).fail(function () {
            container.find('.selector--permission-states-error').removeClass('d-none');
            container.attr('aria-busy', 'false');
        });
    };

    /**
     * The password fields are only shown when a password is set here. They are marked with an asterisk,
     * so they are required while they are shown (a disabled field is never validated).
     */
    var setPasswordFieldsEnabled = function (enabled) {
        $('#User_Form_password, #password_repeat').prop('disabled', !enabled).prop('required', enabled);
    };

    var wirePasswordOptions = function () {
        $('#utility_change_password').on('change', function () {
            if ($(this).prop('checked')) {
                $('#utility_change_password_container').removeClass('d-none');
                setPasswordFieldsEnabled(true);
            } else {
                $('#utility_change_password_container').addClass('d-none');
                setPasswordFieldsEnabled(false);
            }
        });
        $('#utility_set_password').find('input[type=radio]').on('change', function () {
            console.log('#utility_set_password changed');
            if ($(this).attr('value') == '1') {
                $('#utility_change_password_container').removeClass('d-none');
                setPasswordFieldsEnabled(true);
            } else {
                $('#utility_change_password_container').addClass('d-none');
                setPasswordFieldsEnabled(false);
            }
        });
    };

    var wireLoginMethods = function () {
        var $loginMethods = $('#UserManagement--login-methods');
        if ($loginMethods.length === 0) {
            return;
        }
        var updateLoginMethods = function () {
            var ldapLogin = $('#User_Form_login_method_auth_ldap').prop('checked') === true;
            var dbLogin = $('#User_Form_login_method_auth_db').prop('checked') === true;
            // LDAP users get full name and email address from the LDAP directory
            $('#UserManagement--ldap-hint').toggleClass('d-none', !ldapLogin);
            $('#User_Form_email').prop('required', !ldapLogin);
            $('label[for=User_Form_email] span.required').toggleClass('d-none', ldapLogin);
            if (ldapLogin) {
                $('#User_Form_full_name, #User_Form_email').attr('aria-describedby', 'UserManagement--ldap-hint');
            } else {
                $('#User_Form_full_name, #User_Form_email').removeAttr('aria-describedby');
            }
            // A password is only needed for the internal database login
            if (!dbLogin) {
                $('#utility_set_password_no').prop('checked', true).trigger('change');
            }
            $('#utility_set_password').toggleClass('d-none', !dbLogin);
        };
        $loginMethods.find('input[type=checkbox]').on('change', updateLoginMethods);
        updateLoginMethods();
    };

    var wireRoleSet = function () {
        $('#UserManagement--modalform').find('select').each(
            function(i,item) {
                // Keep the dropdown inside the modal, screen readers ignore content outside an aria-modal dialog
                jQuery(item).select2({
                    'theme': 'bootstrap\x2D5',
                    'dropdownParent': $('#UserManagement-action-modal')
                });
                labelSelect2(item);
                jQuery(item).on('change', function () {
                    labelSelect2(item);
                });
            }
        );
    }

    /**
     * The inline search field of a multiple Select2 gets focus but is only labelled "Search",
     * so link it to the label of the select (select2-aria.js only handles the combobox and dropdown search)
     */
    var labelSelect2 = function (item) {
        var labelledBy = $(item).attr('aria-labelledby');
        if (!labelledBy) {
            return;
        }
        $(item).next('.select2').find('.select2-search--inline .select2-search__field')
            .removeAttr('aria-label')
            .attr('aria-labelledby', labelledBy);
    }

    var wireDatePicker = function () {
        const expires = document.getElementById('expires');

        // This function is used with multiple modals, and not all modals have an expiration date
        if (!expires) {
            return;
        }

        let cleared = false;
        initDatePicker(expires);

        const expiresDatePicker = pickers['picker_expires'];

        // Avoid using the current date.
        expiresDatePicker.optionsStore.options.useCurrent = false;

        // Set the default date to one year in the future.
        const date = new Date();
        date.setFullYear(date.getFullYear() + 1);
        expiresDatePicker.optionsStore.options.defaultDate = tempusDominus.DateTime.convert(date);

        // Change the behavior of the clear button a little.
        $(expires).on('change.td', function (event) {
            if (event.isClear === true) {
                $('.tempus-dominus-widget').removeClass('show');
                cleared = true;
            }
        });

        $(expires).on('show.td', function () {
            if (cleared === true) {
                expiresDatePicker.dates.setValue(tempusDominus.DateTime.convert(date));
                cleared = false;
            }
        });
    }

    /**
     * Announces the loader through the status live region once the modal is visible
     */
    var announceLoading = function () {
        var modal = $('#UserManagement-action-modal');
        var status = $('#UserManagement-action-modal-status');
        var setText = function () {
            if (modal.find('#loader-usermanagement').length) {
                status.text(status.data('loading-text'));
            }
        };
        status.text('');
        if (modal.hasClass('show')) {
            setTimeout(setText, 100);
        } else {
            modal.one('shown.bs.modal', setText);
        }
    };

    /**
     * Put the loaded content into the modal. While the content loads, the modal is named by its aria-label
     * ("Loading..."): When focus is already in the modal, its new name is not read, so the title is announced.
     *
     * @param {string} html
     */
    var applyModalHtml = function (html) {
        var modal = $('#UserManagement-action-modal');
        var hasFocus = modal[0] === document.activeElement || $.contains(modal[0], document.activeElement);
        modal.find('.modal-content').html(html);
        nameModal();
        $('#UserManagement-action-modal-status').text(
            hasFocus ? $('#UserManagement-action-modal-title').text().trim() : ''
        );
        wirePasswordOptions();
        wireLoginMethods();
        wirePermissions();
        wireTemplatePermissions();
        wireRoleSet();
        wireForm();
        wireDatePicker();
        if (window.LS && typeof window.LS.doToolTip === 'function') {
            window.LS.doToolTip();
        }
    }


    var focusReturnHref = null;
    var restoreFocusPending = false;

    /**
     * Move focus back to the control that opened the user management modal, once the modal is closed.
     * Row actions are in a closed dropdown, so their toggle gets focus. Without a matching control
     * (e.g. the user was deleted), the grid gets focus.
     * Called when the modal is hidden and again after the grid reload, which replaces the row controls.
     *
     * @param {boolean} gridUpdated true when called after the grid reload
     */
    var restoreFocus = function (gridUpdated) {
        var grid = $('#usermanagement--identity-gridPanel');
        if (!restoreFocusPending || $('#UserManagement-action-modal').hasClass('show')) {
            return;
        }
        // Without a running reload, this is the final position
        if (gridUpdated || !grid.hasClass('grid-view-loading')) {
            restoreFocusPending = false;
        }
        var target = $();
        $('.UserManagement--action--openmodal').each(function () {
            if ($(this).data('href') !== focusReturnHref) {
                return;
            }
            var control = getDropdownToggle($(this));
            if (control.is(':visible')) {
                target = control;
                return false;
            }
        });
        if (!target.length) {
            target = grid.attr('tabindex', '-1');
        }
        target.trigger('focus');
    };

    /**
     * Get the control to focus for a modal trigger: The trigger itself, or the toggle of the dropdown it is in.
     * Row action menus are moved to the body and linked to their toggle by an id, menus of removed rows
     * have no toggle anymore.
     *
     * @param {jQuery} trigger
     * @return {jQuery}
     */
    var getDropdownToggle = function (trigger) {
        var menu = trigger.closest('.dropdown-menu');
        if (!menu.length) {
            return trigger;
        }
        var toggleId = menu.attr('data-for-ls-dropdown-toggle-id');
        if (toggleId) {
            return $('[data-ls-dropdown-toggle-id="' + toggleId + '"]').first();
        }
        return menu.parent().find('[data-bs-toggle="dropdown"]').first();
    };

    var bindButtons = function () {
        $('.action_usercontrol_button').on('click', function () {
            runAction(this);
        });
        $('#usermanagement--action-toggleAllUsers').on('change', function () {
            var toggled = $(this).prop('checked');
            $('.usermanagement--selector-userCheckbox').each(function() {
                $(this).prop('checked', toggled);
            })
        });
        $('.UserManagement--action--openmodal').on('click', function () {
            var href = $(this).data('href');
            var modalSize = $(this).data('modalsize');
            // The grid is reloaded when the modal closes, so the control is found again by its URL
            focusReturnHref = href;

            if ($(this).attr("data-stackmodal") !== undefined) {
                var stackablemodal = $(this).data('stackmodal');
                var modal = $(stackablemodal);
                var modalBs = new bootstrap.Modal(modal);
                modalBs.show();

                modal.off('hidden.bs.modal').on('hidden.bs.modal', function () {
                    openModal(href, modalSize);
                });
                $('.modal-backdrop').remove();
            } else {
                openModal(href, modalSize);
            }
        });
    };

    var bindModals = function () {
        $('#UserManagement-action-modal').on('hide.bs.modal', function () {
            $.fn.yiiGridView.update('usermanagement--identity-gridPanel', {});
        });
        $('#UserManagement-action-modal').on('hidden.bs.modal', function () {
            restoreFocusPending = true;
            restoreFocus(false);
        });

        $(document).off('shown.bs.modal.batchpermissions').on('shown.bs.modal.batchpermissions', '#floating-actions-modal-usermanagement--identity-gridPanel-batchPermissions-1', function () {
            wireMassPermissions();
        });
    };

    /**
     *
     * @param href
     * @param {string} modalSize empty string means ---> a default size (modal-dialog) 600px is taken
     *                           otherwise it could be 'modal-lg' or 'modal-sm' defining the size of
     *                           modal view
     */
    var openModal = function (href, modalSize='') {
        startModalLoader(modalSize);
        $.ajax({
            url: href,
            success: function (html) {
                applyModalHtml(html);
            }
        });
    };

    $(document).on('ready  pjax:scriptcomplete', function () {
        bindButtons();
        bindModals();
    });

    return {
        bindButtons: bindButtons,
        bindModals: bindModals,
        triggerRunAction: triggerRunAction,
        wirePermissions: wirePermissions,
        wireMassPermissions: wireMassPermissions,
        wireForm: wireForm,
        openModal: openModal,
        restoreFocus: restoreFocus,
    };
};

LS.UserManagement = LS.UserManagement || new UserManagement();
