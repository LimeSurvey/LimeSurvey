/**
 * Tells the server that the user works on this page, also without a request, e.g. in a long text. The login ends when
 * nobody uses the administration or an open editor for the session lifetime.
 *
 * The events are the ones of editor/src/helpers/userActivity.js.
 */
(function () {
    'use strict';

    // Loaded again with parts of the page
    if (window.LSRecordUse) {
        return;
    }
    window.LSRecordUse = true;

    const EVENTS = ['click', 'input', 'keydown', 'pointerdown', 'pointermove', 'touchstart', 'wheel'];
    // The request for this page was recorded
    let recordedAt = Date.now();
    let timeout = null;
    let mousePosition = null;
    let textEditors = null;

    const record = function () {
        timeout = null;
        recordedAt = Date.now();
        window.fetch(window.LSRecordUseOptions.url, { credentials: 'same-origin' }).catch(function () {
            // No connection: The next use is recorded again
        });
    };

    // Browsers also send the event when the page changes under a resting mouse
    const isMouseMoved = function (event) {
        const previous = mousePosition;
        mousePosition = { x: event.screenX, y: event.screenY };
        return previous !== null && (previous.x !== event.screenX || previous.y !== event.screenY);
    };

    const handleEvent = function (event) {
        if (timeout !== null || (event.type === 'pointermove' && !isMouseMoved(event))) {
            return;
        }
        const interval = window.LSRecordUseOptions.interval * 1000;
        timeout = window.setTimeout(record, Math.max(0, recordedAt + interval - Date.now()));
    };

    const listen = function (target) {
        EVENTS.forEach(function (type) {
            target.addEventListener(type, handleEvent, { capture: true, passive: true });
        });
    };

    listen(window);
    // The text of the HTML editor is a page of its own, created again when its mode changes
    const listenToTextEditors = function () {
        if (window.CKEDITOR && window.CKEDITOR !== textEditors) {
            textEditors = window.CKEDITOR;
            const listenToEditor = function (editor) {
                const listenToText = function () {
                    if (editor.document) {
                        listen(editor.document.$);
                    }
                };
                editor.on('contentDom', listenToText);
                listenToText();
            };
            Object.values(window.CKEDITOR.instances).forEach(listenToEditor);
            window.CKEDITOR.on('instanceCreated', function (event) {
                listenToEditor(event.editor);
            });
        }
    };
    document.addEventListener('DOMContentLoaded', listenToTextEditors);
    // A link can also replace only a part of the page, and then loads the editor later
    document.addEventListener('pjax:scriptcomplete', listenToTextEditors);
}());
