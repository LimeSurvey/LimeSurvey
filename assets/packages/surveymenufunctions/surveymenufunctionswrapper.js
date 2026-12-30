function runActions(targetCreateModal, targetGrid, urls)
{
    /**
     * Show the errors of a failed save at the top of the form, and keep the modal open
     * @param {jQuery} form the form of the modal
     * @param {Object} data the JSON returned by the save action
     */
    var _showSaveErrors = function (form, data) {
        var messages = [];
        $.each((data && data.debugErrors) || {}, function (attribute, attributeMessages) {
            messages = messages.concat(attributeMessages);
        });
        if (!messages.length && data && data.message) {
            messages.push(data.message);
        }
        form.find('.selector__saveErrors').remove();
        if (!messages.length) {
            return;
        }
        var alert = $('<div class="alert alert-danger selector__saveErrors" role="alert" tabindex="-1"></div>');
        var list = $('<ul class="mb-0"></ul>');
        $.each(messages, function (index, message) {
            list.append($('<li></li>').text(message));
        });
        form.prepend(alert.append(list));
        alert.trigger('focus');
    };

    // The request for the form of the dialog that is still loading
    var formRequest = null;

    var _editCreateModal = function (callback, postData) {
        postData = postData || {};
        var modalContent = $(targetCreateModal).find('.modal-content');
        // The dialog only opens once its form has loaded: a click on another entry meanwhile wins,
        // so the dialog never opens with the form of an entry clicked before
        if (formRequest) {
            formRequest.abort();
        }
        $('body').css('cursor', 'progress');
        formRequest = $.post(urls.loadSurveyEntryFormUrl, postData);
        formRequest.always(function (response, status) {
            if (status === 'abort') {
                return;
            }
            formRequest = null;
            $('body').css('cursor', '');
            // Replaced on every load, empty when it failed: a form loaded before (e.g. while the tab
            // was left) must not open in its place, with a second submit handler
            modalContent.html(status === 'success' ? response : '');
            modalContent.find('form').on('submit', function (evt) {
                evt.preventDefault();
                var form = $(this);
                var data = form.serializeArray();
                var url = form.attr('action');
                $.ajax({
                    url: url,
                    data: data,
                    method: 'POST',
                    dataType: 'json',
                    success: function (result) {
                        if (result && result.success) {
                            callback(result);
                        } else {
                            _showSaveErrors(form, result);
                        }
                    },
                    error: function (error) {
                        // E.g. the menu was deleted meanwhile, or the request was redirected (access denied)
                        console.log(error);
                        _showSaveErrors(form, {message: urls.saveErrorMessage || 'Something went wrong!'});
                    }
                });
            });
            // The admin may have left the tab of the dialog while the form loaded (e.g. for the survey menus tab):
            // opened in the hidden tab, its backdrop would block the visible page
            if (!$(targetCreateModal).parent().is(':visible')) {
                return;
            }
            // Opened only now: the dialog is labelled by the title of the loaded form
            $(targetCreateModal).modal('show');
        });
    };
    return {
        runCreateModal: function () {
            return _editCreateModal(
                function (data) {
                    $(targetCreateModal).modal('hide');
                    $.fn.yiiGridView.update(targetGrid);
                }
            );
        },
        runEditModal: function (postData) {
            return _editCreateModal(
                function (data) {
                    $(targetCreateModal).modal('hide');
                    $.fn.yiiGridView.update(targetGrid);
                },
                postData
            );
        },
        /**
         * This function works with two different modals, doing the same for survemenu
         * and surveymenuentries
         *
         * @param idDeleteModal  id of the modal
         * @param postData  data for ajax request
         * @param idDeleteBtn id of the delete btn in the modal
         */
        runDeleteModal :  function (idDeleteModal, postData,idDeleteBtn) {
            idDeleteModal.modal('show');
            idDeleteModal.on('shown.bs.modal', function () {
                idDeleteBtn.on('click', function () {
                    $.ajax({
                        url: urls.deleteEntryUrl,
                        data: postData,
                        method: 'post',
                        success: function (data) {
                            window.location.reload();
                        },
                        error: function (err) {
                            window.location.reload();
                        }
                    });
                });
            });
        },
        runReorderEntries: function () {
            $.ajax({
                url: urls.reorderEntriesUrl,
                data: {},
                method: 'POST',
                dataType: 'json',
                success: function (result) {
                    $.fn.yiiGridView.update(targetGrid);
                },
                error: function (error) {
                    console.log(error);
                }
            });
        },
        runRestoreModal :  function (urlMenu, urlMenuEntry) {
            $('#restoremodalsurveymenu').find('.modal-content').html('<div ' + 'class="ls-flex align-items-center align-content-center" style="height:200px"><i class="fa fa-spinner fa-pulse fa-3x fa-fw ri-loader-fill remix-pulse ri-3x"></i></div>')
            //url is depending on which tab is active
            let active_tab = $('#menueslist a.active').attr('href');
            var urlRestore = '';
            if (active_tab === '#surveymenues') {
                urlRestore = urlMenu;
            } else if (active_tab === '#surveymenuentries') {
                urlRestore = urlMenuEntry;
            }
            $.ajax({
                url: urlRestore,
                data: {},
                method: 'POST',
                dataType: 'json',
                success: function (result) {
                    $('#restoremodalsurveymenu').find('.modal-content').html('<div class="ls-flex align-items-center align-content-center" style="height:200px">' + result.message + '</div>');

                    if (result.success) {
                        setTimeout(function () {
                            window.location.reload();
                        }, 1500);
                    }
                }
            });
        }
    };
}

var getBindActionForSurveymenuEntries = function (targetCreateModal, targetGrid, urls) {
    var actions = runActions(targetCreateModal, targetGrid, urls);

    $('#restoreBtn').on('click', function (e) {
        e.stopPropagation();
        e.preventDefault();
        $('#restoremodalsurveymenu').modal('show');
    });

    $('#reset-menus-confirm').on('click', function (e) {
        e.preventDefault();
        actions.runRestoreModal($(this).attr('data-urlmenu'), $(this).attr('data-urlmenuentry'));
    });

    $('#createnewmenuentry').on('click', function (e) {
        e.stopPropagation();
        e.preventDefault();
        actions.runCreateModal();
    });

    $(targetCreateModal).on('hidden.bs.modal', function () {
        $(this).find('.modal-content').html('');
    });

    $('#surveymenu-entries-grid').off('click.rowSelect').on('click.rowSelect', 'tr', function () {
        var $cb = $(this).find('.action_selectthisentry');
        $cb.prop('checked', !$cb.prop('checked')).trigger('change');
    });
    $('.action_selectthisentry').on('click', function (e) {
        e.stopPropagation();
    });

    $('#reorderentries').on('click', function (e) {
        e.stopPropagation();
        e.preventDefault();
        actions.runReorderEntries();
    });

    $('.action_surveymenuEntries_editModal').on('click', function (e) {
        e.stopPropagation();
        e.preventDefault();
        actions.runEditModal({
            menuentryid: $(this).data('menuentryid'),
        });
    });

    $('.action_surveymenuEntries_deleteModal').on('click', function (e) {
        e.stopPropagation();
        e.preventDefault();
        var idDeleteModal = $('#deletemodal');
        var idDeleteModalBtn = $('#deletemodalentry-confirm');
        actions.runDeleteModal(idDeleteModal,{
            menuEntryid: $(this).data('menuentryid'),
            ajax: true
        }, idDeleteModalBtn);
    });

    $('#surveymenuentriesPageSize').on("change", function (e) {
        console.log('pageSizeChanged', $(this).val());
        $.fn.yiiGridView.update(targetGrid, {data: {pageSize: $(this).val()}});
    });
};

var getBindActionForSurveymenus = function (targetCreateModal, targetGrid, urls) {
    var actions = runActions(targetCreateModal, targetGrid, urls);

    $('#restoreBtn').on('click', function (e) {
        e.stopPropagation();
        e.preventDefault();
        $('#restoremodalsurveymenu').modal('show');
    });

    $('#reset-menus-confirm').on('click', function (e) {
        e.preventDefault();
        actions.runRestoreModal($(this).attr('data-urlmenu'), $(this).attr('data-urlmenuentry'));
    });

    $('#createnewmenu').on('click', function (e) {
        e.stopPropagation();
        e.preventDefault();
        actions.runCreateModal();
    });

    $('#editcreatemenu').on('hidden.bs.modal', function () {
        $(this).find('.modal-content').html('');
    });

    $('#surveymenu-grid').off('click.rowSelect').on('click.rowSelect', 'tr', function () {
        var $cb = $(this).find('.action_selectthismenu');
        $cb.prop('checked', !$cb.prop('checked')).trigger('change');
    });

    $('.action_selectthismenu').on('click', function (e) {
        e.stopPropagation();
    });

    $('.action_surveymenu_editModal').on('click', function (e) {
        e.stopPropagation();
        e.preventDefault();
        actions.runEditModal({
            menuid: $(this).data('menuid'),
        });
    });

    $('.action_surveymenu_deleteModal').on('click', function (e) {
        e.stopPropagation();
        e.preventDefault();
        var idDeleteModal = $('#deletesurveymenumodal');
        var idDeleteModalBtn = $('#deletemodal-confirm');
        actions.runDeleteModal(idDeleteModal,{
            menuid: $(this).data('menuid'),
            ajax: true
        },idDeleteModalBtn);
    });

    $('#pageSize').on("change", function (e) {
        console.log('pageSizeChanged', $(this).val());
        $.fn.yiiGridView.update(targetGrid, {data: {pageSize: $(this).val()}});
    });
};

