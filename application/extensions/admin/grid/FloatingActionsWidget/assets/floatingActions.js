/**
 * Floating Actions Widget JavaScript
 *
 * Provides LS.floatingActions:
 *   - Shows a context bar with action buttons at the bottom of the viewport
 *     whenever one or more row-checkboxes are checked in a CLSGridView.
 *   - The bar lives in <body> (position:fixed) so it is never removed by
 *     yiiGridView's replaceWith() operation on pagination.
 *   - Uses LS.gridSelection.count() for cross-page selection tracking when
 *     LS.gridSelection is available (registered by CLSGridView via gridSelection.js).
 *   - CLSGridView calls LS.floatingActions.refresh(id) explicitly after every
 *     AJAX update to keep the count in sync.
 */
/* global $, bootstrap, LS */
window.LS = window.LS || {};
window.LS.gridView = window.LS.gridView || {};
LS.floatingActions = (function () {
    'use strict';
    /**
     * Stored jQuery references to each bar element, keyed by gridId.
     * We keep these references even after the grid AJAX update removes the bar
     * from the DOM, so we can re-inject it without querying the (now missing) ID.
     * @type {Object.<string, jQuery>}
     */
    var _barRefs = {};
    var _afterAjaxHooked = false; // set to true the first time init() runs
    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------
    /** Return the stored bar reference for a grid (or query the DOM as fallback). */
    function _bar(gridId) {
        return _barRefs[gridId] || $('#floating-actions-bar-' + gridId);
    }

    /**
     * Returns the status region of a modal that announces the short result of a mass action.
     * It is created once, when the modal is opened for the first time, and only emptied afterwards:
     * Some screen readers ignore a live region that is inserted and filled at nearly the same time.
     *
     * @param {jQuery} $modal
     * @returns {jQuery} The status region
     */
    function _resultsStatusRegion($modal) {
        var $resultsStatus = $modal.find('.modal-results-status');
        if (!$resultsStatus.length) {
            $resultsStatus = $('<div>', {'class': 'modal-results-status visually-hidden', 'role': 'status', 'aria-live': 'polite'})
                .appendTo($modal.find('.modal-content').first());
        }
        return $resultsStatus;
    }

    /**
     * Builds the short result of a mass action for the status region.
     * Alerts in the results (role="alert", e.g. AlertWidget) are announced by themselves, so nothing is added.
     * Else each different status of the results tables is used once (e.g. "Updated", or "Updated. Error!"),
     * not the table caption that only repeats the title.
     *
     * @param {jQuery} $results Element that received the results HTML
     * @returns {string} The text for the status region, empty if nothing has to be announced
     */
    function _resultsSummary($results) {
        var normalize = function (text) {
            return text.replace(/\s+/g, ' ').trim();
        };
        if ($results.find('[role="alert"]').length) {
            return '';
        }
        var statuses = [];
        // Failures first: a partial failure must not be announced as a success when the list is cut
        $.each(['td.text-danger, td.text-warning', 'td.text-success'], function (index, selector) {
            $results.find(selector).each(function () {
                var status = normalize($(this).text());
                if (status && statuses.indexOf(status) === -1) {
                    statuses.push(status);
                }
            });
        });
        if (statuses.length) {
            // A long list of different error messages is not read out: the results table has them all
            return statuses.slice(0, 3).join('. ');
        }
        var $message = $results.find('.alert, h1, h2, h3, h4, h5, h6, p, strong').not('table *').first();
        return normalize($message.length
            ? $message.text()
            : $results.clone().find('table, script, style').remove().end().text());
    }

    /**
     * Shows a footer delivered with the action results (e.g. the download button of an export)
     * in place of the 'close' footer of the modal.
     * Left inside the scrolling modal body it is only reachable at the end of a long results list.
     *
     * @param {jQuery} $modal
     * @param {jQuery} $modalBody   Element that received the results HTML
     * @param {jQuery} $modalClose  Footer with the 'close' button
     * @returns {jQuery} The footer that is visible now
     */
    function _showResultsFooter($modal, $modalBody, $modalClose) {
        var $resultsFooter = $modalBody.find('.modal-footer').filter(function () {
            // Not the footer of a modal nested in the results
            return $(this).closest('.modal').is($modal);
        }).first();
        if (!$resultsFooter.length) {
            return $modalClose;
        }
        $resultsFooter.addClass('modal-footer-results').appendTo($modal.find('.modal-content').first());
        $modalClose.hide();
        return $resultsFooter;
    }

    /**
     * Announces the result of a massive action to screen readers (WCAG 4.1.3 Status Messages).
     *
     * The result table replaces the modal body while focus moves to the "Close" button, so the outcome
     * is not read. It is written to a status region of the modal: Every row for a few items,
     * the number of items per status for many.
     *
     * @param {jQuery} $modal
     * @param {jQuery} $container  Element that received the injected HTML (e.g. .modal-body-text)
     */
    function _announceResults($modal, $container) {
        var $rows = $container.find('table.table:has(caption.massive-action-results-caption) tbody tr');
        if (!$rows.length || !$modal.hasClass('show')) {
            return;
        }
        var cellText = function (cell) {
            return $(cell).text().replace(/\s+/g, ' ').trim();
        };
        var parts = [];
        if ($rows.length <= 5) {
            $rows.each(function () {
                var $cells = $(this).children('td');
                var $item = $cells.length > 2 ? $cells.eq(1) : $cells.first();
                parts.push(cellText($item) + ': ' + cellText($cells.last()));
            });
        } else {
            var counts = {};
            var order = [];
            $rows.each(function () {
                var status = cellText($(this).children('td').last());
                if (!Object.prototype.hasOwnProperty.call(counts, status)) {
                    counts[status] = 0;
                    order.push(status);
                }
                counts[status]++;
            });
            order.forEach(function (status) {
                parts.push(status + ': ' + counts[status]);
            });
        }
        var $status = $modal.find('.massive-action-results-status');
        if (!$status.length) {
            $status = $('<div class="massive-action-results-status visually-hidden" role="status"></div>');
            $modal.find('.modal-content').first().append($status);
        }
        // Set after the focus change, so the text is read after the name of the focused button
        window.clearTimeout($status.data('announceTimer'));
        $status.text('');
        $status.data('announceTimer', window.setTimeout(function () {
            if ($modal.hasClass('show')) {
                $status.text(parts.join('. '));
            }
        }, 300));
    }

    /**
     * Resolve dotted callback paths (e.g. "LS.CPDB.onClickExport") safely.
     * Returns a function bound to its parent object, or null.
     *
     * @param {string} path
     * @returns {Function|null}
     */
    function _resolveActionCallback(path) {
        if (typeof path !== 'string' || path === '') { return null; }
        var parts = path.split('.');
        var context = null;
        var current = window;
        for (var i = 0; i < parts.length; i++) {
            if (current == null || typeof current[parts[i]] === 'undefined') {
                return null;
            }
            context = current;
            current = current[parts[i]];
        }
        return typeof current === 'function' ? current.bind(context) : null;
    }
    /**
     * Whether the whole result set of the grid is selected ("Select all" mode).
     *
     * @param {string} gridId
     * @returns {boolean}
     */
    function _isSelectAll(gridId) {
        return !!(window.LS && LS.gridSelection && typeof LS.gridSelection.isSelectAll === 'function'
            && LS.gridSelection.isSelectAll(gridId));
    }

    /**
     * Append one hidden input per entry of data to a form.
     *
     * @param {jQuery} $form
     * @param {Object} data
     */
    function _appendHiddenInputs($form, data) {
        $.each(data, function (name, value) {
            $form.append($('<input>', { name: name, value: value, type: 'hidden' }));
        });
    }

    /**
     * Count selected rows and update the floating bar visibility.
     * Uses LS.gridSelection.count() (cross-page) when available,
     * falling back to visible DOM checkboxes for grids without gridSelection.
     *
     * @param {string} gridId
     * @param {string} pk  Primary key column name (without [])
     */
    function _updateBar(gridId, pk) {
        var $bar = _bar(gridId);
        if (!$bar.length) { return; }
        // Prefer cross-page count from LS.gridSelection if available
        var count;
        if (window.LS && LS.gridSelection && typeof LS.gridSelection.count === 'function') {
            count = LS.gridSelection.count(gridId);
        } else {
            var pkCol = (pk || $bar.data('pk')) + '[]';
            count = $('#' + gridId)
                .find('.table tbody input[name="' + pkCol + '"]:checked').length;
        }
        $bar.find('.floating-actions-count-number').text(count);
        // The whole result set is already selected
        $bar.find('.floating-actions-select-all').toggleClass('d-none', _isSelectAll(gridId));
        if (count > 0) {
            $bar.addClass('floating-actions-bar--visible');
            // Sync position every time the bar becomes visible so it is always
            // rendered at the correct location regardless of scroll state.
            _syncBarPosition(gridId);
        } else {
            // Dispose of any Bootstrap tooltips in the bar before hiding it
            $bar.find('[data-bs-toggle="tooltip"]').each(function () {
                var tooltipInstance = bootstrap.Tooltip.getInstance(this);
                if (tooltipInstance) {
                    tooltipInstance.dispose();
                }
            });
            $bar.removeClass('floating-actions-bar--visible');
        }
        // Keep the legacy MassiveActionsWidget button in sync as well
        var $massive = $('.massiveAction');
        if (count > 0) {
            $massive.removeClass('disabled').removeAttr('disabled');
        } else {
            $massive.addClass('disabled').attr('disabled', 'disabled');
        }
    }
    /**
     * Keeps the bar's position:fixed 'bottom' offset in sync with the scroll
     * position so the bar visually sticks to the table's lower edge when the
     * table bottom is in the viewport, and floats at the default offset otherwise.
     *
     * Called on init, after every grid AJAX update, and on window scroll.
     *
     * @param {string} gridId
     */
    function _syncBarPosition(gridId) {
        var $bar     = _bar(gridId);
        var $grid    = $('#' + gridId);
        var $wrapper = $grid.find('.scrolling-wrapper');
        if (!$bar.length || !$wrapper.length) { return; }
        var fixedBottom   = 16;   // keep in sync with CSS bottom: 16px
        var viewportH     = window.innerHeight || document.documentElement.clientHeight;
        var wrapperBottom = $wrapper[0].getBoundingClientRect().bottom;
        // The bar always uses position:fixed (viewport-relative), which avoids
        // any dependency on the grid container as a CSS containing block.
        // When the table bottom is visible we adjust 'bottom' dynamically so
        // the bar pins to the table's lower edge; otherwise we use the fixed offset.
        if (wrapperBottom > 0 && wrapperBottom <= (viewportH - fixedBottom)) {
            // Table bottom visible: pin bar flush to the table's lower edge.
            $bar.css({
                position : 'fixed',
                bottom   : (viewportH - wrapperBottom) + 'px'
            });
        } else {
            // Table bottom off-screen (above or below): float at viewport bottom.
            $bar.css({
                position : 'fixed',
                bottom   : fixedBottom + 'px'
            });
        }
    }
    /**
     * Ensure the bar is attached to <body>.
     * Since the bar uses position:fixed it does not need to live inside the grid
     * container it only needs to be somewhere in the document.  Keeping it in
     * <body> means it is never removed by yiiGridView's replaceWith() operation,
     * so there is no detach/re-inject cycle to manage.
     *
     * @param {string} gridId
     */
    function _injectBar(gridId) {
        var $bar = _bar(gridId);
        if (!$bar.length) { return; }
        // Move to body once (or whenever it has been removed from the document).
        if (!$.contains(document.body, $bar[0])) {
            $('body').append($bar);
        }
        _syncBarPosition(gridId);
    }
    // -------------------------------------------------------------------------
    // Action click handler
    // -------------------------------------------------------------------------
    /**
     * Handle a click on a floating action button or dropdown item.
     * Called with `this` = the clicked element via grid-level event delegation.
     *
     * @param {jQuery.Event} e
     * @param {string}       gridId
     * @param {string}       pk
     */
    function _onClick(e, gridId, pk) {
        e.preventDefault();
        var $that      = $(this);
        var actionUrl  = $that.data('url');
        var actionType = $that.data('action-type');
        var onSuccess  = $that.data('on-success');
        var gridReload = $that.data('grid-reload');
        var $grid      = $('#' + gridId);
        // Get selected items Ã¢â‚¬â€œ use cross-page store when available, fall back to DOM
        var checkedItems;
        if (window.LS && LS.gridSelection && typeof LS.gridSelection.getAll === 'function') {
            checkedItems = LS.gridSelection.getAll(gridId);
        } else {
            checkedItems = $grid.yiiGridView('getChecked', pk);
        }
        var checkedItemsJson = JSON.stringify(checkedItems);
        // In select-all mode no ids are sent; a selectAll flag with the grid filters is posted instead
        var selectAllData = _isSelectAll(gridId) ? LS.gridSelection.getSelectAllPostData(gridId) : {};
        // ---- redirect action ------------------------------------------
        if (actionType === 'redirect') {
            var newForm = $('<form>', {
                action : actionUrl,
                target : $that.data('target') || '_blank',
                method : 'POST',
            }).append($('<input>', {
                name  : $that.data('input-name'),
                value : checkedItems.join($that.data('input-separator') || ''),
                type  : 'hidden',
            })).append($('<input>', {
                name  : LS.data.csrfTokenName,
                value : LS.data.csrfToken,
                type  : 'hidden',
            })).appendTo('body');
            _appendHiddenInputs(newForm, selectAllData);
            newForm.submit();
            return;
        }
        // ---- fill-session-and-redirect action -------------------------
        // Posts checked IDs to a session-fill endpoint (postUrl), then redirects.
        if (actionType === 'fill-session-and-redirect') {
            var setSessionUrl = (typeof postUrl !== 'undefined' && postUrl) ? postUrl : actionUrl;
            var postData = {
                itemsid: checkedItems.join($that.data('input-separator') || ','),
            };
            postData[LS.data.csrfTokenName] = LS.data.csrfToken;
            $.post(setSessionUrl, postData, function () {
                window.location.href = actionUrl;
            });
            return;
        }
        // ---- window-location-href action ------------------------------
        // Appends the checked ids (comma-separated) to the action URL and navigates.
        // In select-all mode the select-all data is posted to the action URL instead.
        // Used by "Download files" in the responses list.
        if (actionType === 'window-location-href') {
            if (_isSelectAll(gridId)) {
                var selectAllForm = $('<form>', { action: actionUrl, method: 'POST' }).appendTo('body');
                selectAllData[LS.data.csrfTokenName] = LS.data.csrfToken;
                _appendHiddenInputs(selectAllForm, selectAllData);
                selectAllForm.submit().remove();
                return;
            }
            window.location.href = actionUrl + checkedItems.join($that.data('input-separator') || ',');
            return;
        }

        // ---- custom JS action -----------------------------------------
        if (actionType === 'custom') {
            var cb = _resolveActionCallback($that.data('custom-js'));
            if (cb) { cb(checkedItems); }
            return;
        }
        // ---- modal action ---------------------------------------------
        var modalId = $that.data('modal-id');
        if (!modalId) { return; }
        var $modal = $('#' + modalId);
        if (!$modal.length) { return; }
        var $modalTitle      = $modal.find('.modal-title');
        var $modalBody       = $modal.find('.modal-body-text');
        var $modalButton     = $modal.find('.btn-ok');
        var $modalClose      = $modal.find('.modal-footer-close');
        var $ajaxLoader      = $('#ajaxContainerLoading');
        var $oldModalTitle   = $modalTitle.text();
        var $oldModalBody    = $modalBody.html();
        var $oldModalButtons = $modal.find('.modal-footer-buttons');
        var $selectedList    = $modal.find('.selected-items-list');
        var showSelected = $modal.data('show-selected');
        var selectedUrl  = $modal.data('selected-url');
        // Show a preview of the selected items inside the modal body
        if (showSelected === 'yes' && selectedUrl) {
            var csrfToken    = $('meta[name="csrf-token"]').attr('content');
            var $grididvalue   = gridId;
            var $oCheckedItems = checkedItemsJson;
            $selectedList.empty();
            $.ajax({
                url:  selectedUrl,
                type: 'POST',
                data: { $grididvalue: $grididvalue, $oCheckedItems: $oCheckedItems, csrfToken: csrfToken },
                success: function (html) { $selectedList.html(html); },
                error:   function (req, err) { console.log(err); },
            });
        }
        // The results replace the form and the focus alone only announces the "Close" button:
        // a status region of its own announces the short result (e.g. "Updated") to screen readers.
        // The results themselves are not a live region, so a long list of results is not read out
        var $resultsStatus = _resultsStatusRegion($modal);
        // Reset modal to original state on close
        $modal.off('hidden.bs.modal.floating hidden.bs.modal').on('hidden.bs.modal.floating hidden.bs.modal', function () {
            $modalTitle.text($oldModalTitle);
            $modalBody.empty().append($oldModalBody);
            $resultsStatus.empty();
            $modal.find('.modal-footer-results').remove();
            var $status = $modal.find('.massive-action-results-status');
            window.clearTimeout($status.data('announceTimer'));
            $status.text('');
            $modalClose.hide();
            $oldModalButtons.show();
            var modalGridReload = $modal.data('grid-reload');
            if (modalGridReload === 'yes') {
                // Clear cross-page selection: deleted (or modified) rows no longer exist.
                if (window.LS && LS.gridSelection && typeof LS.gridSelection.clear === 'function') {
                    LS.gridSelection.clear(gridId);
                }
                // Uncheck all visible checkboxes on the current page
                $('#' + gridId + ' tbody .massiveActionsCheckbox').prop('checked', false);
                $('#' + gridId + ' thead input[type="checkbox"]').prop('checked', false);
                // Get pk from the floating bar's data attribute and update immediately
                var barPk = _bar(gridId).data('pk');
                _updateBar(gridId, barPk);
                $('#' + gridId).yiiGridView('update');
                setTimeout(function () { $(document).trigger('actions-updated'); }, 500);
            }
        });
        // Confirm / OK button
        $modalButton.off('click.floating').on('click.floating', function () {
            var $form = $modal.find('form');
            if ($form.data('trigger-validation') && !$form[0].reportValidity()) {
                return;
            }
            
            // Sync all CKEditor instances back to their textareas before collecting form data
            if (typeof CKEDITOR !== 'undefined' && CKEDITOR.instances) {
                for (var instanceName in CKEDITOR.instances) {
                    if (CKEDITOR.instances.hasOwnProperty(instanceName)) {
                        CKEDITOR.instances[instanceName].updateElement();
                    }
                }
            }
            
            var postData = $.extend({ sItems: checkedItemsJson }, selectAllData);
            $modal.find('.custom-data').each(function () {
                if ($(this).hasClass('btn-group')) {
                    $(this).find('input:checked').each(function () {
                        postData[$(this).attr('name')] = $(this).val();
                    });
                } else if ($(this).attr('type') === 'checkbox') {
                    if ($(this).prop('checked')) {
                        postData[$(this).attr('name')] = $(this).val();
                    }
                } else {
                    postData[$(this).attr('name')] = $(this).val();
                }
            });
            var aAttributesToUpdate = [];
            $modal.find('.attributes-to-update').each(function () {
                aAttributesToUpdate.push($(this).attr('name') || $(this).attr('id'));
            });
            postData.aAttributesToUpdate = JSON.stringify(aAttributesToUpdate);
            postData.grididvalue = gridId;
            $modal.find('input.post-value, select.post-value').each(function () {
                postData[$(this).attr('name')] = $(this).val();
            });
            $resultsStatus.empty();
            $modalBody.empty();
            $oldModalButtons.hide();
            $modalClose.show();
            $ajaxLoader.show();
            $selectedList.empty();
            $.ajax({
                url:  actionUrl,
                type: 'POST',
                data: postData,
                success: function (html) {
                    $ajaxLoader.hide();
                    if ($modal.data('keepopen') !== 'yes') {
                        $modal.modal('hide');
                    } else {
                        $modalBody.empty().html(html);
                        if (typeof syncMassiveActionResultsTableCaption === 'function') {
                            syncMassiveActionResultsTableCaption($modal, $modalBody);
                        }
                        $resultsStatus.text(_resultsSummary($modalBody));
                        // The clicked confirm button is hidden now: Keep keyboard focus inside the modal
                        _showResultsFooter($modal, $modalBody, $modalClose).find('button, a').first().trigger('focus');
                        _announceResults($modal, $modalBody);
                    }
                    if (onSuccess) {
                        var func = _resolveActionCallback(onSuccess);
                        if (func) { func(html); }
                    }
                },
                error: function (data) {
                    $ajaxLoader.hide();
                    if (data && data.responseJSON && data.responseJSON.success === false
                        && data.responseJSON.message
                    ) {
                        $modal.modal('hide');
                        if (LS.LsGlobalNotifier) {
                            LS.LsGlobalNotifier.createAlert(
                                data.responseJSON.message, 'danger', { showCloseButton: true }
                            );
                        }
                    } else {
                        $modal.find('.modal-body-text').empty().html(data.responseText);
                    }
                },
            });
        });
        // Open the modal
        var modalEl = document.getElementById(modalId);
        if (!modalEl) { return; }
        modalEl.setAttribute('tabindex', '-1');
        var bsModal = bootstrap.Modal.getOrCreateInstance(modalEl, {});
        modalEl.addEventListener('shown.bs.modal', function () {
            modalEl.focus({ preventScroll: true });
        }, { once: true });
        bsModal.show();
    }
    // -------------------------------------------------------------------------
    // Public API
    // -------------------------------------------------------------------------
    return {
        /**
         * Initialise the floating bar for one grid.
         *
         * @param {string} gridId        ID of the CLSGridView container element
         * @param {string} pk            Primary key column name (without [])
         * @param {string} [selectAllUrl] Optional URL to fetch all matching PKs for "Select all"
         */
        init: function (gridId, pk, selectAllUrl) {
            var $bar  = $('#floating-actions-bar-' + gridId);
            var $grid = $('#' + gridId);
            if (!$bar.length || !$grid.length) { return; }

            // Hook LS.gridView.afterAjaxUpdate once (here, not at load time, so
            // that afterAjaxUpdate.js has already defined its base implementation).
            if (!_afterAjaxHooked) {
                _afterAjaxHooked = true;
                var _orig = LS.gridView.afterAjaxUpdate;
                LS.gridView.afterAjaxUpdate = function (id, data) {
                    if (_orig) { _orig.call(this, id, data); }
                    if (!_barRefs[id]) { return; }
                    // Grid innerHTML was replaced; re-inject bar and refresh count
                    _injectBar(id);
                    _updateBar(id, _barRefs[id].data('pk'));
                };
            }
            // Store reference so it survives the grid's AJAX innerHTML replacement
            _barRefs[gridId] = $bar;
            // Place bar directly above the pagination/summary row
            _injectBar(gridId);
            // yiiGridView uses replaceWith() on AJAX updates, so the original
            // $grid element becomes detached after every page change. We therefore
            // delegate ALL events from document, using the grid-id and bar-id as
            // part of the selector so they remain scoped to the right widgets.
            var pkCol       = pk + '[]';
            var barSelector = '#floating-actions-bar-' + gridId;
            var gridSelector = '#' + gridId;
            // Unique per-grid event namespace so multiple grids don't interfere.
            var ns = '.floatingActions.' + gridId.replace(/-/g, '_');
            // ---- Checkbox changes (delegated from document) -----------------
            // Row checkboxes
            $(document).on('change' + ns, gridSelector + ' input[name="' + pkCol + '"]', function () {
                _updateBar(gridId, pk);
            });
            // Header "select all" checkbox - rows are toggled programmatically,
            // so we sync after a short timeout.
            $(document).on('change' + ns, gridSelector + ' input[type="checkbox"][id$="_all"]', function () {
                setTimeout(function () { _updateBar(gridId, pk); }, 50);
            });
            
            // Also handle action_toggleAllParticipant checkbox used in Central Participant Management
            $(document).on('change' + ns, '#action_toggleAllParticipant', function () {
                setTimeout(function () { _updateBar(gridId, pk); }, 50);
            });
            // Also handle RoleControl--action-toggleAllRoles checkbox used in User Roles
            $(document).on('change' + ns, '#RoleControl--action-toggleAllRoles', function () {
                setTimeout(function () { _updateBar(gridId, pk); }, 50);
            });
            // Also handle action_toggleAllAttributeNames checkbox used in Attribute Management
            $(document).on('change' + ns, '#action_toggleAllAttributeNames', function () {
                setTimeout(function () { _updateBar(gridId, pk); }, 50);
            });
            // ---- Bar controls (delegated from document) ---------------------
            // Close / deselect-all: clear cross-page store AND uncheck visible checkboxes
            $(document).on('click' + ns, barSelector + ' .floating-actions-close', function () {
                // Clear cross-page selection store and update UI (header checkbox, massive action button)
                if (window.LS && LS.gridSelection && typeof LS.gridSelection.clear === 'function') {
                    LS.gridSelection.clear(gridId);
                }
                // Uncheck visible checkboxes on the current page
                $('#' + gridId + ' tbody .massiveActionsCheckbox').prop('checked', false);
                $('#' + gridId + ' thead input[type="checkbox"]').prop('checked', false);
                _updateBar(gridId, pk);
            });
            // Direct action buttons (exclude dropdown toggles and the select-all button)
            $(document).on('click' + ns,
                barSelector + ' .floating-actions-btn:not(.dropdown-toggle):not(.floating-actions-select-all)',
                function (e) { _onClick.call(this, e, gridId, pk); }
            );
            // Dropdown sub-items
            $(document).on('click' + ns,
                barSelector + ' .floating-actions-item',
                function (e) { _onClick.call(this, e, gridId, pk); }
            );
            // ---- "Select all" across pagination ------------------------------
            if (selectAllUrl) {
                $(document).on('click' + ns, barSelector + ' .floating-actions-select-all', function (e) {
                    e.preventDefault();
                    var $btn = $(this);
                    $btn.prop('disabled', true);

                    // Collect current grid filter params from the URL / form
                    var filterParams = {};
                    // yiiGridView stores filter inputs inside the grid
                    $('#' + gridId + ' .filters input, #' + gridId + ' .filters select').each(function () {
                        var name = $(this).attr('name');
                        var val  = $(this).val();
                        if (name && val !== '') {
                            filterParams[name] = val;
                        }
                    });
                    // Also forward URL query-string params that are not inside the grid filter row
                    // (e.g. ?active=R or ?gsid=3 set by the SearchBoxWidget / survey-group filter).
                    (new URLSearchParams(window.location.search)).forEach(function (val, key) {
                        if (val !== '' && !(key in filterParams)) {
                            filterParams[key] = val;
                        }
                    });

                    $.ajax({
                        url:      selectAllUrl,
                        type:     'GET',
                        data:     filterParams,
                        dataType: 'json',
                        success: function (ids) {
                            if (!Array.isArray(ids)) { return; }

                            // Store all IDs in gridSelection in one bulk operation (O(1) UI syncs).
                            // replaceAll() replaces the entire Set and synchronises the UI once,
                            // avoiding the O(n) DOM thrash caused by calling add() in a loop.
                            if (window.LS && LS.gridSelection) {
                                if (typeof LS.gridSelection.replaceAll === 'function') {
                                    LS.gridSelection.replaceAll(gridId, ids);
                                } else {
                                    // Fallback for older gridSelection without replaceAll
                                    LS.gridSelection.clear(gridId);
                                    ids.forEach(function (id) {
                                        LS.gridSelection.add(gridId, String(id));
                                    });
                                }
                            }

                            // Check visible checkboxes whose PK value is in the returned IDs
                            var idSet = {};
                            ids.forEach(function (id) { idSet[String(id)] = true; });
                            $('#' + gridId + ' tbody input[name="' + pkCol + '"]').each(function () {
                                if (idSet[$(this).val()]) {
                                    $(this).prop('checked', true);
                                }
                            });

                            // Sync header "select all" checkbox if all visible rows are now checked
                            var total   = $('#' + gridId + ' tbody input[name="' + pkCol + '"]').length;
                            var checked = $('#' + gridId + ' tbody input[name="' + pkCol + '"]:checked').length;
                            if (total > 0 && total === checked) {
                                $('#' + gridId + ' thead input[type="checkbox"]').prop('checked', true);
                            }

                            _updateBar(gridId, pk);
                        },
                        error: function () {
                            console.warn('FloatingActionsWidget: selectAllUrl request failed');
                        },
                        complete: function () {
                            $btn.prop('disabled', false);
                        }
                    });
                });
            }
            // ---- "Select all" of a grid with select-all mode -----------------
            // Selects the whole result set; actions then post the grid filters.
            if (!selectAllUrl) {
                $(document).on('click' + ns, barSelector + ' .floating-actions-select-all', function (e) {
                    e.preventDefault();
                    if (!(window.LS && LS.gridSelection && typeof LS.gridSelection.selectAll === 'function')) {
                        return;
                    }
                    LS.gridSelection.selectAll(gridId);
                    _updateBar(gridId, pk);
                    // The button is hidden now: Keep keyboard focus in the bar
                    _bar(gridId).find('.floating-actions-btn:visible').first().trigger('focus');
                });
            }
            // ---- Scroll: keep bar position in sync with table position ---------
            $(window).on('scroll' + ns, function () {
                _syncBarPosition(gridId);
            });
            // ---- Initial state ---------------------------------------------
            _updateBar(gridId, pk);
            _syncBarPosition(gridId);
        },
        /** Manually refresh the bar state (e.g. after an external grid update). */
        updateBar: _updateBar,
        /**
         * Re-ensure the bar is in the DOM and refresh the selection count.
         * Called explicitly by CLSGridView after every AJAX pagination update.
         * Since the bar now lives in <body> (not inside the grid), this is mainly
         * a count refresh, but _injectBar also re-attaches if somehow removed.
         *
         * @param {string} gridId
         */
        refresh: function (gridId) {
            if (!_barRefs[gridId]) { return; }
            _injectBar(gridId);
            _updateBar(gridId, _barRefs[gridId].data('pk'));
        },
    };
}());
