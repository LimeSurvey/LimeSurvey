var ModalEditor = function () {
    var modalSelector = "#htmleditor-modal";
    var targetField;
    var modalTitle;
    var oCKeditor;
    var originalContent;
    var fieldType;
    var triggerButton;

    var loaderSpinner = '  <div  id="htmleditor-modal-loader" class="ls-flex ls-flex-column align-items-center align-content-center" style="height: 200px;">';
    loaderSpinner += '    <div class="loader--loaderWidget ls-flex ls-flex-column align-content-center align-items-center" style="min-height: 100%;">';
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

    var closeModal = function () {
        $(modalSelector).modal('hide');
    };

    var openModal = function () {
        // Save original modal content to restore when closing
        originalContent = $(modalSelector).html();

        // Set modal's title
        var title = $(document).find('#htmleditor-modal-title');
        if (modalTitle) title.text(modalTitle);

        $('#htmleditor-modal-save').on('click.modal-editor', modalSave);

        $('#htmleditor-modal-textarea').before(loaderSpinner);
        initEditor();
        $(modalSelector).modal('show');
    };

    var initEditor = function() {
        // Load global settings
        settings = ckSettings || {}; 

        ckeConfig = {
            height: '200',
            width:  '98%',
            toolbarStartupExpanded: true,
            ToolbarCanCollapse: false,
            toolbar: settings.toolbar || 'inline',
            LimeReplacementFieldsSID : settings.sid,
            LimeReplacementFieldsGID : settings.gid,
            LimeReplacementFieldsQID : settings.qid,
            //LimeReplacementFieldsType: "",
            //LimeReplacementFieldsAction: "",
            LimeReplacementFieldsPath : settings.replacementFieldsPath,
            language : settings.language,
            // Accessible name of the editor region, e.g. "Title editor". CKEditor inserts it as HTML.
            applicationTitle: encodeHtml(getEditorName()),
            // Accessible name of the editing area, e.g. "Title editor. Press ALT+F10 for the toolbar, ALT+0 for help."
            title: getEditorTitle(),
        };

        // Override language direction if 'data-contents-dir' attribute is set in the target field
        if ($(targetField).get(0).hasAttribute('data-contents-dir')) {
            var inputLangDirection = $(targetField).attr('data-contents-dir');
            ckeConfig.contentsLangDirection = inputLangDirection ? inputLangDirection : '';
        }

        oCKeditor = CKEDITOR.replace(
            'htmleditor-modal-textarea',
            ckeConfig
        );
        // Bound to this instance only: A global listener would be added again every time the modal opens
        oCKeditor.on('instanceReady', CKeditor_OnComplete);
    };

    /**
     * Replaces the %s placeholder of a translated pattern. A replacement function is used,
     * so "$&" and similar sequences in the value are kept as they are.
     *
     * @param {string} pattern Translated pattern containing %s
     * @param {string} value   Text to insert
     * @returns {string} The pattern with %s replaced by the value
     */
    var formatPattern = function (pattern, value) {
        return String(pattern).replace('%s', function () {
            return value;
        });
    };

    /**
     * HTML-encodes a text for CKEditor settings that are inserted into its markup as HTML.
     *
     * @param {string|undefined} text Plain text
     * @returns {string|undefined} The encoded text, or undefined if there is no text
     */
    var encodeHtml = function (text) {
        return text === undefined ? undefined : CKEDITOR.tools.htmlEncode(String(text));
    };

    /**
     * Turns a field description into a short label: "[Description:](en)" becomes "Description",
     * and trailing colons and asterisks are removed.
     *
     * @param {string} text Field description, the label text or a column header
     * @returns {string} Short label, empty if there is none
     */
    var cleanLabel = function (text) {
        var label = $.trim(String(text || ''));
        var bracketed = label.match(/^\[([^\]]*)\](?:\([^)]*\))?$/);
        if (bracketed) {
            label = $.trim(bracketed[1]);
        }
        return label.replace(/[:*\s]+$/, '');
    };

    /**
     * Returns the header cell of the column that contains the given cell. Colspans are
     * taken into account. The last header row is used, as it holds the most specific headers.
     *
     * @param {jQuery} $cell Table cell that contains the edited field
     * @returns {jQuery} The header cell, empty if there is none
     */
    var getColumnHeader = function ($cell) {
        var column = 0;
        $cell.prevAll('td, th').each(function () {
            column += this.colSpan || 1;
        });
        var $header = $();
        var start = 0;
        $cell.closest('table').children('thead').find('tr').last().children('td, th').each(function () {
            var span = this.colSpan || 1;
            if (column >= start && column < start + span) {
                $header = $(this);
                return false;
            }
            start += span;
        });
        return $header;
    };

    /**
     * Returns the name a field gets from its aria-labelledby attribute, as a browser computes it:
     * the value of referenced form fields (e.g. the label code) and the text of other elements.
     *
     * @param {jQuery} $field The edited field
     * @returns {string} The name, empty if the field has no aria-labelledby
     */
    var getLabelledByText = function ($field) {
        var ids = $.trim(String($field.attr('aria-labelledby') || '')).split(/\s+/);
        return $.map(ids, function (id) {
            var element = id ? document.getElementById(id) : null;
            if (!element) {
                return null;
            }
            return $.trim($(element).is('input, textarea, select') ? $(element).val() : $(element).text()) || null;
        }).join(' ');
    };

    /**
     * Returns the name of the field that is edited: The title given by the button,
     * otherwise the label of the field or the header of its table column.
     *
     * @returns {string} Name of the edited field, empty if none was found
     */
    var getFieldLabel = function () {
        var label = cleanLabel(modalTitle);
        if (label) {
            return label;
        }
        var $field = $(targetField);
        label = $field.attr('aria-label')
            || getLabelledByText($field)
            || $('label[for="' + $field.attr('id') + '"]').first().text();
        if (!label) {
            var $cell = $field.closest('td, th');
            if ($cell.length) {
                label = getColumnHeader($cell).text();
            }
        }
        return cleanLabel(label);
    };

    /**
     * Accessible name of the editor, e.g. "Title editor". It names the edited field
     * instead of the id of the textarea.
     *
     * @returns {string|undefined} The name, or undefined to keep CKEditor's default
     */
    var getEditorName = function () {
        var $modal = $(modalSelector);
        var fieldLabel = getFieldLabel();
        if (fieldLabel && $modal.data('editorTitle')) {
            return formatPattern($modal.data('editorTitle'), fieldLabel);
        }
        return $modal.data('editorTitleDefault') || undefined;
    };

    /**
     * Accessible name of the editing area: The editor name and how to reach
     * the toolbar with the keyboard.
     *
     * @returns {string|undefined} The name, or undefined to keep CKEditor's default
     */
    var getEditorTitle = function () {
        var name = getEditorName();
        var hintPattern = $(modalSelector).data('editorToolbarHint');
        return name && hintPattern ? formatPattern(hintPattern, name) : name;
    };

    var CKeditor_OnComplete = function(evt) {
        var editor = evt.editor;
        if (editor.name !== 'htmleditor-modal-textarea') {
            return;
        }
        $('#htmleditor-modal-loader').remove();
        editor.setData($(targetField).val());

        // Escape in the toolbar returns to the editing area (handled by CKEditor).
        // It must not reach the modal, which would close and discard the changes.
        editor.container.$.addEventListener('keydown', function (e) {
            if ((e.key === 'Escape' || e.keyCode === 27) && e.target.closest && e.target.closest('.cke_top')) {
                e.stopPropagation();
            }
        });
    };

    var modalSave = function() {
        $('#htmleditor-modal-save').off('click.modal-editor');
        updateTargetField();
        closeModal();
    }

    var updateTargetField = function() {
        var editedtext = '';
        if (['editanswer', 'addanswer', 'editlabel', 'addlabel'].indexOf(fieldType)) {
            editedtext = oCKeditor.getData().replace(new RegExp( "\n", "g" ),'');
        } else {
            editedtext = oCKeditor.getData('no strip new line'); // adding a parameter avoids stripping \n
        }
        $(targetField).val(editedtext);
    }

    var bindButtons = function () {
        $(document).on('click', '.htmleditor--openmodal', function () {
            var targetFieldId = $(this).data('targetFieldId');
            if (!targetFieldId) return; // Don't open the modal if no target field is specified
            targetField = "#" + targetFieldId;

            modalTitle = $(this).data('modalTitle');
            fieldType = $(this).data('fieldType');
            triggerButton = this;
            openModal();
        });
    };

    var bindModals = function () {
        $(document).on('hide.bs.modal', modalSelector, function () {
            // Restore original modal content
            $(modalSelector).html(originalContent);
        });

        $(document).on('shown.bs.modal', modalSelector, function () {
            // Modal show event
        });

        // The modal content is replaced when it closes, so the focus would be lost:
        // move it back to the button that opened the editor
        $(document).on('hidden.bs.modal', modalSelector, function () {
            if (triggerButton && document.body.contains(triggerButton)) {
                triggerButton.focus();
            }
            triggerButton = null;
        });
    };

    $(document).on('ready pjax:scriptcomplete', function () {
        bindButtons();
        bindModals();
    });

    return {
        bindButtons: bindButtons,
        bindModals: bindModals,
    };
};

LS.ModalEditor = LS.ModalEditor || new ModalEditor();
