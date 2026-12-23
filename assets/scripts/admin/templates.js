// based on TTabs from http://interface.eyecon.ro/
var LS = LS || {
    onDocumentReady: {}
};

// Preview size controls of the theme editor. These buttons resize #previewiframe,
// they don't reveal panels, so they are a toolbar of toggle buttons rather than tabs.
// Everything below sits at module scope on purpose: initPreviewSize() runs again on
// every pjax load, and a keydown handler re-created inside that callback could never
// be unbound again - removeEventListener needs the same function reference.
const previewSizeButtonIds = ['iphone', 'x640', 'x800', 'x1024', 'full'];
const previewSizeSettings = {
    iphone: { width: '375px', height: '812px' },
    x640: { width: '640px', height: '480px' },
    x800: { width: '800px', height: '600px' },
    x1024: { width: '1024px', height: '768px' },
    full: { width: '95%', height: '768px' }
};

function selectPreviewSize(selectedId, shouldFocus) {
    const settings = previewSizeSettings[selectedId];
    if (!settings) {
        return;
    }

    $('#previewiframe').css({
        width: settings.width,
        height: settings.height
    });

    previewSizeButtonIds.forEach(function (id) {
        const $button = $('#' + id);
        const isSelected = id === selectedId;

        $button.attr('aria-pressed', isSelected ? 'true' : 'false');
        $button.attr('tabindex', isSelected ? '0' : '-1');
        $button.toggleClass('active', isSelected);
    });

    if (shouldFocus) {
        $('#' + selectedId).trigger('focus');
    }
}

function previewSizeKeydown(event) {
    if (!(event.target instanceof Element)) {
        return;
    }

    const button = event.target.closest('#preview-size-toolbar .preview-size-btn');
    if (!button) {
        return;
    }

    const key = event.key;
    if (['ArrowLeft', 'ArrowRight', 'Home', 'End'].indexOf(key) === -1) {
        return;
    }

    event.preventDefault();
    event.stopImmediatePropagation();

    const currentIndex = previewSizeButtonIds.indexOf(button.id);
    if (currentIndex < 0) {
        return;
    }

    let nextIndex = currentIndex;
    if (key === 'ArrowLeft') {
        nextIndex = (currentIndex - 1 + previewSizeButtonIds.length) % previewSizeButtonIds.length;
    } else if (key === 'ArrowRight') {
        nextIndex = (currentIndex + 1) % previewSizeButtonIds.length;
    } else if (key === 'Home') {
        nextIndex = 0;
    } else if (key === 'End') {
        nextIndex = previewSizeButtonIds.length - 1;
    }

    selectPreviewSize(previewSizeButtonIds[nextIndex], true);
}

function initPreviewSize() {
    if (!$('#preview-size-toolbar').length) {
        return;
    }

    previewSizeButtonIds.forEach(function (id) {
        $('#' + id).off('click.ls-preview-size').on('click.ls-preview-size', function () {
            selectPreviewSize(id, false);
        });
    });

    document.removeEventListener('keydown', previewSizeKeydown, true);
    document.addEventListener('keydown', previewSizeKeydown, true);
}

$(document).on('ready pjax:scriptcomplete', function(){

    $('.ace:not(.none)').ace({
        'mode' : editorfiletype,
        'toolbarCallback' : createToolbar
    });

    $('.jquery-ace-wrapper').addClass('card');

    const changesEditor = $('#changes').ace('check') ? $('#changes').ace('get') : null;
    if (changesEditor) {
        makeEditorKeyboardAccessible(changesEditor);
    }

    const changesAce = document.getElementById('changes__ace');
    if (changesAce) {
        changesAce.style.width = null;
    }
    const editorToolbar = document.getElementById('editor-toolbar');
    if (editorToolbar) {
        editorToolbar.style.width = null;
    }

    initPreviewSize();
});

/**
 * The code editor uses the Tab key for indentation, which kept the keyboard focus inside the editor.
 * With the keyboard accessibility mode of ACE the editor is a tab stop of its own: Enter starts editing,
 * Escape leaves the editor, then Tab moves on.
 *
 * @param {object} editor ACE editor
 */
function makeEditorKeyboardAccessible(editor)
{
    const lang = window.surveyThemeEditorLanguageData || {};
    editor.setOption('enableKeyboardAccessibility', true);

    const toolbar = document.getElementById('editor-toolbar');
    if (toolbar && lang.editorHelp && !document.getElementById('editor-keyboard-help')) {
        const help = document.createElement('p');
        help.id = 'editor-keyboard-help';
        help.className = 'small text-muted mb-0 mt-1';
        help.textContent = lang.editorHelp;
        toolbar.appendChild(help);
        const toolbarHeight = toolbar.offsetHeight;
        const wrapper = toolbar.parentElement;
        if (wrapper && wrapper.offsetHeight > toolbarHeight) {
            editor.container.style.height = (wrapper.offsetHeight - toolbarHeight) + 'px';
            editor.resize();
        }
    }
    const scroller = editor.renderer.scroller;
    if (scroller && lang.editorLabel) {
        // Translated name, ACE only has an English one
        scroller.setAttribute('aria-label', lang.editorLabel);
        scroller.setAttribute('aria-describedby', 'editor-keyboard-help');
    }

    // The find / replace box is created when it is used for the first time
    const searchBoxObserver = new MutationObserver(function () {
        const searchBox = editor.container.querySelector('.ace_search');
        if (searchBox && !searchBox.hasAttribute('data-ls-a11y')) {
            makeEditorSearchBoxAccessible(searchBox, lang);
        }
    });
    // Depending on the ACE version the box is added to the editor container or to its scroller
    searchBoxObserver.observe(editor.container, {childList: true});
    if (scroller) {
        searchBoxObserver.observe(scroller, {childList: true});
    }
}

/**
 * The controls of the ACE find / replace box are spans that could only be used with the mouse,
 * and the Tab key only switched between its two fields.
 * They become buttons that can be reached with Tab and used with Enter or Space, the number of results is announced.
 *
 * @param {HTMLElement} searchBox
 * @param {object} lang
 */
function makeEditorSearchBoxAccessible(searchBox, lang)
{
    searchBox.setAttribute('data-ls-a11y', '1');
    const names = {hide: lang.close, findPrev: lang.previous, findNext: lang.next};
    const toggles = ['toggleRegexpMode', 'toggleCaseSensitive', 'toggleWholeWords', 'searchInSelection', 'toggleReplace'];

    const syncToggles = function () {
        searchBox.querySelectorAll('[action]').forEach(function (control) {
            const action = control.getAttribute('action');
            if (action === 'toggleReplace') {
                const replaceForm = searchBox.querySelector('.ace_replace_form');
                control.setAttribute('aria-expanded', replaceForm && replaceForm.style.display !== 'none' ? 'true' : 'false');
            } else if (toggles.indexOf(action) !== -1) {
                control.setAttribute('aria-pressed', control.classList.contains('checked') ? 'true' : 'false');
            }
        });
    };

    searchBox.querySelectorAll('[action]').forEach(function (control) {
        const action = control.getAttribute('action');
        control.setAttribute('role', 'button');
        control.setAttribute('tabindex', '0');
        // The toggles only show a symbol, their title is their name; the other titles are shortcuts
        const name = names[action] || (toggles.indexOf(action) !== -1 ? control.getAttribute('title') : null);
        if (name) {
            control.setAttribute('aria-label', name);
        }
    });
    searchBox.querySelectorAll('input.ace_search_field').forEach(function (field) {
        field.setAttribute('aria-label', field.getAttribute('placeholder'));
    });
    const counter = searchBox.querySelector('.ace_search_counter');
    if (counter) {
        counter.setAttribute('role', 'status');
        counter.setAttribute('aria-live', 'polite');
    }
    syncToggles();

    // In the capture phase, before the key handling of ACE on the box
    searchBox.addEventListener('keydown', function (event) {
        if (event.key === 'Tab') {
            // Let the browser move the focus through all controls of the box
            event.stopPropagation();
            return;
        }
        const control = event.target instanceof Element ? event.target.closest('[action][role="button"]') : null;
        if (control && (event.key === 'Enter' || event.key === ' ')) {
            event.preventDefault();
            event.stopPropagation();
            control.click();
        }
    }, true);
    new MutationObserver(syncToggles).observe(searchBox, {
        subtree: true,
        attributes: true,
        attributeFilter: ['class', 'style']
    });
}

// Links with the role button: Space activates them like a native button, Enter already does
$(document).off('keydown.themeEditorDelete').on('keydown.themeEditorDelete', 'a.selector--ConfirmModal[role="button"], a.selector--extendTheme[role="button"]', function (event) {
    if (event.key === ' ' || event.key === 'Spacebar') {
        event.preventDefault();
        if (!event.originalEvent.repeat) {
            this.click();
        }
    }
});

// Creates a toolbar.
function createToolbar(element, editor)
{
    element.attr('id', 'editor-toolbar');
    element.css('background-color', '#F0F0F0');
    element.css('padding', '5px');
    element.css('text-align', 'center');

    $('<button/>').text(surveyThemeEditorLanguageData.undo).attr('type', 'button').addClass('btn btn-outline-secondary me-1').appendTo(element).on('click', function()
    {
        editor.commands.exec('undo', editor);
    });
    $('<button/>').text(surveyThemeEditorLanguageData.redo).attr('type', 'button').addClass('btn btn-outline-secondary me-1').appendTo(element).on('click', function()
    {
        editor.commands.exec('redo', editor);
    });
    $('<button/>').text(surveyThemeEditorLanguageData.find).attr('type', 'button').addClass('btn btn-outline-secondary me-1').appendTo(element).on('click', function()
    {
        editor.commands.exec('find', editor);
    });
    $('<button/>').text(surveyThemeEditorLanguageData.replace).attr('type', 'button').addClass('btn btn-outline-secondary').appendTo(element).on('click', function()
    {
        editor.commands.exec('replace', editor);
    });
}
