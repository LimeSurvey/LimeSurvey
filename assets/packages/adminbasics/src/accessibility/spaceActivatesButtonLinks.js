/**
 * Links of the admin pages that are announced as buttons (role="button") must react to Space like
 * buttons do (WCAG 2.1.1 Keyboard). Enter already works on links.
 *
 * Safe to call multiple times — the listener is only attached once per page load.
 */
const BUTTON_LINK_SELECTORS = [
    '#notification-li .admin-notification-link',
    '#notification-clear-all > a',
    '#feature-preview-button',
    '#admin-menu-user-button',
    // Icons of the dashboard box form
    '.option-icon-link',
    // Links that open a confirm dialog (e.g. Delete in the theme list and the theme editor)
    'a.selector--ConfirmModal[role="button"]'
].join(', ');

/**
 * Lets Space activate the admin links that are announced as buttons.
 *
 * @return {void}
 */
const spaceActivatesButtonLinks = () => {
    if (window.LS && LS._spaceActivatesButtonLinksBound) {
        return;
    }
    LS._spaceActivatesButtonLinksBound = true;
    $(document).on('keydown', BUTTON_LINK_SELECTORS, function (e) {
        if (e.key === ' ') {
            e.preventDefault();
            // Holding Space down must not activate the link again and again
            if (!(e.originalEvent && e.originalEvent.repeat)) {
                this.click();
            }
        }
    });
};

export default spaceActivatesButtonLinks;
