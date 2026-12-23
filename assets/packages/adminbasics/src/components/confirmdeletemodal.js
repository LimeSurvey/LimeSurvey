const ConfirmDeleteModal = function (options) {
    const $item = $(this);

    options.fnOnShown = options.fnOnShown || function () {};
    options.fnOnHide = options.fnOnHide || function () {};
    options.removeOnClose = options.removeOnClose || true;
    options.fnOnHidden = options.fnOnHidden || function () {};
    options.fnOnLoaded = options.fnOnLoaded || function () {};

    const postUrl = options.postUrl || $item.attr('href'),
        confirmText = options.confirmText || $item.data('text') || '',
        confirmTitle = options.confirmTitle || $item.attr('title') || '',
        postObject = options.postObject || $item.data('post'),
        showTextArea = options.showTextArea || $item.data('show-text-area') || '',
        useAjax = options.useAjax || $item.data('use-ajax') || '',
        keepopen = options.keepopen || $item.data('keepopen') || '',
        gridReload = options.gridReload || $item.data('grid-reload') || '',
        gridid = options.gridid || $item.data('grid-id') || '',
        buttonNo = options.buttonNo || $item.data('button-no') || '<i class="ri-close-fill"></i>',
        buttonYes = options.buttonYes || $item.data('button-yes') || '<i class="ri-check-fill"></i>',
        buttonType = $item.data('button-type') || 'btn-primary',
        closeButtonType = $item.data('close-button-type') || 'btn-outline-secondary',
        parentElement = options.parentElement || $item.data('parent-element') || 'body';

    const closeIconHTML = '<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>',
        closeButtonHTML = '<button type="button" class="btn ' + closeButtonType + '" data-bs-dismiss="modal">' + buttonNo + '</button>',
        confirmButtonHTML = '<button type="button" class="btn ' + buttonType + ' selector--button-confirm">' + buttonYes + '</button>';


    //Define all the blocks and combine them by jquery methods
    const outerBlock = $('<div id="confirm-delete-modal" class="modal fade" tabindex="-1" role="dialog"></div>'),
        innerBlock = $('<div class="modal-dialog" role="document"></div>'),
        contentBlock = $('<div class="modal-content"></div>'),
        headerBlock = $('<div class="modal-header"></div>'),
        headlineBlock = $('<h2 class="modal-title h5"></h2>'),
        bodyBlock = $('<div class="modal-body"></div>'),
        footerBlock = $('<div class="modal-footer"></div>'),
        closeIcon = $(closeIconHTML),
        closeButton = $(closeButtonHTML),
        confirmButton = $(confirmButtonHTML);

    let modalObject = null;

    // Every link gets its own modal: Unique ids for the title and the text that name the dialog
    window.LS = window.LS || {};
    LS._confirmDeleteModalCount = (LS._confirmDeleteModalCount || 0) + 1;
    const titleId = 'confirm-delete-modal-title-' + LS._confirmDeleteModalCount,
        textId = 'confirm-delete-modal-text-' + LS._confirmDeleteModalCount,
        nameId = 'confirm-delete-modal-name-' + LS._confirmDeleteModalCount;

    const combineModal = () => {
            const thisContent = contentBlock.clone();

            thisContent.append(bodyBlock.clone());

            if (confirmTitle !== '') {
                const thisHeader = headerBlock.clone();
                headlineBlock.text(confirmTitle);
                headlineBlock.attr('id', titleId);
                thisHeader.append(headlineBlock);
                thisHeader.append(closeIcon.clone());
                thisContent.prepend(thisHeader);
            }

            const thisFooter = footerBlock.clone();

            thisFooter.append(closeButton.clone());
            thisFooter.append(confirmButton.clone());
            thisContent.append(thisFooter);

            modalObject = outerBlock.clone();
            // Accessible name of the dialog: The title, or the confirmation question when there is no title.
            // The question gets its own hidden naming element outside the body, since AJAX responses replace the body.
            // It keeps the markup, so text alternatives like image alt texts stay part of the name.
            if (confirmTitle !== '') {
                modalObject.attr('aria-labelledby', titleId).attr('aria-describedby', textId);
            } else {
                thisContent.append($('<div hidden></div>').attr('id', nameId));
                modalObject.attr('aria-labelledby', nameId);
            }
            modalObject.append(innerBlock.clone().append(thisContent));
        },
        addForm = function () {
            const formObject = $('<form name="' + Math.round(Math.random() * 1000) + '_' + confirmTitle.replace(/[^a-bA-B0-9]/g, '') + '" method="post" action="' + postUrl + '"></form>');
            for (let key in postObject) {
                let type = 'hidden',
                    value = postObject[key],
                    htmlClass = '',
                    label = '';

                if (typeof postObject[key] == 'object') {
                    type = postObject[key].type;
                    value = postObject[key].value;
                    htmlClass = postObject[key].class;
                    label = postObject[key].label || '';
                }

                const inputObject = $('<input name="' + key + '" value="' + value + '" type="' + type + '" ' + (htmlClass ? 'class="' + htmlClass + '"' : '') + ' />');
                // Visible fields can bring a label: Without it the field has no accessible name
                if (label !== '') {
                    const inputId = textId + '-field-' + String(key).replace(/[^a-zA-Z0-9_-]/g, '');
                    inputObject.attr('id', inputId);
                    formObject.append($('<label class="form-label"></label>').attr('for', inputId).text(label));
                }
                formObject.append(inputObject);
            }

            formObject.append($("<input type='hidden'>").attr("name", LS.data.csrfTokenName).attr("value", LS.data.csrfToken));
            modalObject.find('.modal-body').append(formObject)
            modalObject.find('.modal-body').append($('<p></p>').attr('id', textId).html(confirmText));
            // Filled on show, like the body: The markup isn't rendered before the dialog opens
            // Without ids: The copy must not duplicate ids of the question in the body
            modalObject.find('#' + nameId).html(confirmText).find('[id]').removeAttr('id');

            if (showTextArea !== '') {
                modalObject.find('form').append('<textarea id="modalTextArea" name="modalTextArea" class="form-control mb-3"></textarea>');
            }

        },
        runAjaxRequest = function () {
            return LS.AjaxHelper.ajax({
                url: postUrl,
                type: 'POST',
                data: modalObject.find('form').serialize(),

                // html contains the buttons
                success: function (html, statut) {

                    if (keepopen != 'true') {
                        modalObject.modal('hide'); // $modal.modal('hide');
                    } else {
                        modalObject.find('.modal-body').empty().html(html); // Inject the returned HTML in the modal body
                    }

                    // Reload grid
                    if (gridReload) {
                        $('#' + gridid).yiiGridView('update'); // Update the surveys list
                        setTimeout(function () {
                            $(document).trigger("actions-updated");
                        }, 500); // Raise an event if some widgets inside the modals need some refresh (eg: position widget in question list)
                    }

                    if (html.ajaxHelper) {
                        LS.AjaxHelper.onSuccess(html);
                        return;
                    }

                    if (onSuccess) {
                        var func = new Function(onSuccess);
                        func(html);
                        return;
                    }

                },
                error: function (html, statut) {
                    modalObject.find('.modal-body').empty().html(html.responseText);
                    console.ls.log(html);
                }
            });
        },
        bindEvents = function () {
            modalObject.on('show.bs.modal', function () {
                addForm();
                try {
                    options.fnOnShow
                } catch (e) {}
            });
            modalObject.on('shown.bs.modal', function () {
                var self = this;
                modalObject.find('.selector--button-confirm').off('click.confirmdeletesubmit').on('click.confirmdeletesubmit', function (e) {
                    e.preventDefault();

                    if (!useAjax) {
                        modalObject.find('form').trigger('submit');
                        modalObject.modal('hide');
                    } else {
                        // Ajax request
                        runAjaxRequest();
                    }
                });
                // Bootstrap focuses the dialog itself before this event: Move focus on to the first field to fill in
                modalObject.find('form').find('input:not([type="hidden"]), textarea').first().trigger('focus');
                options.fnOnShown.call(this);
            });
            modalObject.on('hide.bs.modal', options.fnOnHide);
            modalObject.on('hidden.bs.modal', function () {
                if (options.removeOnClose === true) {
                    modalObject.find('.modal-body').html(" ");
                }
                try {
                    options.fnOnHidden
                } catch (e) {}
            });
            modalObject.on('loaded.ls.remotemodal', options.fnOnLoaded);
        },
        bindToElement = function () {
            $item.on('click.confirmmodal', function () {
                modalObject.modal('toggle');
            });
        },
        runPrepare = function () {

            if ($item.data('confirm-modal-appended') == 'yes') {
                return;
            }
            combineModal();
            modalObject.appendTo($(parentElement));
            bindToElement.call(this);
            bindEvents.call(this);

            $item.data('confirm-modal-appended', 'yes');
        };

    runPrepare();
};


jQuery.fn.extend({
    confirmModal: ConfirmDeleteModal
});

export default function confirmDeletemodal() {
    $(document).off('click.confirmModalSelector', 'a.selector--ConfirmModal');
    $(document).on('click.confirmModalSelector', 'a.selector--ConfirmModal', function (e) {
        e.preventDefault();
        if ($(this).data('confirm-modal-appended') == 'yes') {
            return;
        }
        $(this).confirmModal({});
        $(this).trigger('click.confirmmodal');
    });

    // Links with the role button: Space activates them like a native button, Enter already does
    $(document).off('keydown.confirmModalSelector', 'a.selector--ConfirmModal[role="button"]');
    $(document).on('keydown.confirmModalSelector', 'a.selector--ConfirmModal[role="button"]', function (e) {
        if ((e.key !== ' ' && e.key !== 'Spacebar') || e.isDefaultPrevented()) {
            return;
        }
        e.preventDefault();
        // Pages can bring their own handler for the Space key (theme editor), the link is activated only once
        e.stopImmediatePropagation();
        if (!(e.originalEvent && e.originalEvent.repeat)) {
            this.click();
        }
    });
};
