/**
 * Sidebar - Main sidebar component (vanilla JS)
 * Replaces sidebar.vue
 */
import StateManager from '../StateManager.js';
import Actions from '../Actions.js';
import UIHelpers from '../UIHelpers.js';
import SideMenu from './SideMenu.js';
import QuickMenu from './QuickMenu.js';
import QuestionExplorer from './QuestionExplorer.js';

class Sidebar {
    constructor() {
        this.container = null;
        this.sideBarWidth = '315';
        this.isMouseDown = false;
        this.smallScreenHidden = false;
        this.showLoader = false;
        this.loading = true;

        // Component instances
        this.sideMenu = new SideMenu();
        this.quickMenu = new QuickMenu();
        this.questionExplorer = new QuestionExplorer();

        // Bind methods
        this.handleMouseDown = this.handleMouseDown.bind(this);
        this.handleMouseUp = this.handleMouseUp.bind(this);
        this.handleResizeKeyDown = this.handleResizeKeyDown.bind(this);
        this.handleMouseMove = this.handleMouseMove.bind(this);
        this.handleQuestionGroupOrderChange = this.handleQuestionGroupOrderChange.bind(this);
        this.controlActiveLink = this.controlActiveLink.bind(this);
        this.handleUpdateSideBar = this.handleUpdateSideBar.bind(this);
        this.handleVueReloadRemote = this.handleVueReloadRemote.bind(this);
        this.handleVueRedraw = this.handleVueRedraw.bind(this);
        this.handlePjaxSend = this.handlePjaxSend.bind(this);
        this.handlePjaxRefresh = this.handlePjaxRefresh.bind(this);
        this.handleStateChange = this.handleStateChange.bind(this);
        this.observeTopbar = this.observeTopbar.bind(this);
        this.topbarObserver = null;
    }

    /**
     * Initialize the sidebar
     * @param {HTMLElement} containerEl
     */
    init(containerEl) {
        this.container = containerEl;

        // Set initial collapse state for mobile
        if (window.innerWidth < 768) {
            StateManager.commit('changeIsCollapsed', false);
        }

        // Set survey active state
        StateManager.commit('setSurveyActiveState', parseInt(window.SideMenuData.isActive) === 1);

        // Initialize sidebar width (always as a number)
        if (StateManager.getComputed('isCollapsed')) {
            this.sideBarWidth = 98;
        } else {
            const savedWidth = StateManager.get('sidebarwidth');
            this.sideBarWidth = typeof savedWidth === 'string' ? parseInt(savedWidth) : savedWidth;
        }

        // Subscribe to state changes to keep sideBarWidth in sync
        StateManager.subscribe(this.handleStateChange);

        // Process base menus from SideMenuData
        if (window.SideMenuData && window.SideMenuData.basemenus) {
            LS.ld.each(window.SideMenuData.basemenus, (entries, position) => {
                this.setBaseMenuPosition(entries, position);
            });
        }

        this.render();
        this.bindEvents();
        this.observeTopbar();

        // Initial data load - check if menus are already loaded from basemenus
        const sidemenus = StateManager.get('sidemenus');
        if (sidemenus && sidemenus.length > 0) {
            // Menus already loaded from basemenus, no need to show loading
            this.loading = false;
        } else {
            this.loading = true;
        }

        // Detect and highlight the active link on initial load
        this.controlActiveLink();

        this.renderContent();

        // Trigger sidebar mounted event
        $(document).trigger('sidebar:mounted');
    }

    /**
     * Handle state changes
     */
    handleStateChange(key, newValue, oldValue) {
        if (key === 'sidebarwidth' && !StateManager.getComputed('isCollapsed')) {
            // Ensure we store as a number
            this.sideBarWidth = typeof newValue === 'string' ? parseInt(newValue) : newValue;
            // Update the DOM directly for smooth resize
            const sidebar = document.getElementById('sidebar');
            if (sidebar && !this.isMouseDown) {
                sidebar.style.width = this.sideBarWidth + 'px';
            }
        } else if (key === 'isCollapsed') {
            if (newValue) {
                this.sideBarWidth = 98;
            } else {
                const savedWidth = StateManager.get('sidebarwidth');
                this.sideBarWidth = typeof savedWidth === 'string' ? parseInt(savedWidth) : savedWidth;
            }
            this.render();
        }
    }

    /**
     * Set base menu position
     */
    setBaseMenuPosition(entries, position) {
        const orderedEntries = LS.ld.orderBy(
            entries,
            function(a) { return parseInt(a.order || 999999); },
            ['desc']
        );

        switch (position) {
            case 'side':
                StateManager.commit('updateSidemenus', orderedEntries);
                break;
            case 'collapsed':
                StateManager.commit('updateCollapsedmenus', orderedEntries);
                break;
        }
    }

    /**
     * Keep the sticky sidebar right below the sticky topbar, whose height differs per page
     * and changes e.g. when the question editor is opened
     */
    observeTopbar() {
        if (this.topbarObserver) {
            this.topbarObserver.disconnect();
        }
        const topbar = document.querySelector('.topbar.sticky-top');
        const updateTop = () => {
            const top = topbar && topbar.offsetParent !== null ? topbar.offsetHeight : 0;
            this.container.style.setProperty('--ls-sidebar-top', top + 'px');
        };
        updateTop();
        if (topbar && window.ResizeObserver) {
            this.topbarObserver = new ResizeObserver(updateTop);
            this.topbarObserver.observe(topbar);
        }
    }

    /**
     * Get current sidebar width (returns numeric value without 'px')
     */
    getSideBarWidth() {
        const width = StateManager.getComputed('isCollapsed') ? 98 : this.sideBarWidth;
        // Ensure we always return a number by parsing if needed
        return typeof width === 'string' ? parseInt(width) : width;
    }

    /**
     * Toggle collapse state
     */
    toggleCollapse() {
        const isCollapsed = StateManager.get('isCollapsed');
        StateManager.commit('changeIsCollapsed', !isCollapsed);

        if (StateManager.getComputed('isCollapsed')) {
            this.sideBarWidth = 98;
        } else {
            const savedWidth = StateManager.get('sidebarwidth');
            this.sideBarWidth = typeof savedWidth === 'string' ? parseInt(savedWidth) : savedWidth;
        }

        this.render();
    }

    /**
     * Toggle small screen hidden state
     */
    toggleSmallScreenHide() {
        this.smallScreenHidden = !this.smallScreenHidden;
        this.render();
    }

    /**
     * Change current tab
     * @param {string} tab
     * @param {{focusTab?: boolean}} [options]
     */
    changeCurrentTab(tab, options) {
        options = options || {};
        // Normalize tab name - 'structure' is alias for 'questiontree'
        if (tab === 'structure') {
            tab = 'questiontree';
        }
        // Only allow valid tab values
        if (tab !== 'settings' && tab !== 'questiontree') {
            tab = 'settings';
        }

        StateManager.commit('changeCurrentTab', tab);

        const tabs = this.container.querySelectorAll('.sidebar-tab-link');
        if (tabs.length === 0) {
            this.render();
            return;
        }

        this.updateSidebarTabA11y();
        this.renderContent();

        if (options.focusTab !== false) {
            const tabSelector = tab === 'settings'
                ? '#adminsidepanel__sidebar--selectorSettingsButton'
                : '#adminsidepanel__sidebar--selectorStructureButton';
            const activeTab = this.container.querySelector(tabSelector);
            if (activeTab) {
                activeTab.focus();
            }
        }
    }

    /**
     * Handle mouse down for resize
     */
    handleMouseDown(e) {
        if (UIHelpers.useMobileView()) {
            StateManager.commit('changeIsCollapsed', false);
            this.smallScreenHidden = !this.smallScreenHidden;
            this.render();
            return;
        }

        this.isMouseDown = !StateManager.getComputed('isCollapsed');
        $('#sidebar').removeClass('transition-animate-width');
        $('#pjax-content').removeClass('transition-animate-width');
    }

    /**
     * Largest width the side menu may be resized to with the keyboard
     *
     * @returns {number} half of the screen, never wider than the window, at least the minimum of 250px
     */
    getMaxSidebarWidth() {
        return Math.max(250, Math.min(Math.floor(screen.width / 2), window.innerWidth - 24));
    }

    /**
     * Keep the current width of the side menu on the resize handle (role "separator"), so screen readers announce it
     *
     * @param {number} width current width in pixels
     * @returns {void}
     */
    updateResizeHandleValue(width) {
        $(this.container).find('.resize-btn').attr(this.getResizeHandleValues(width));
    }

    /**
     * Value attributes of the resize handle. Dragging or a saved width can go beyond the keyboard limits
     * (e.g. after the window got smaller): the range is widened then, so the value never lies outside of it.
     *
     * @param {number} width current width in pixels
     * @returns {{'aria-valuenow': number, 'aria-valuemin': number, 'aria-valuemax': number}} the attributes
     */
    getResizeHandleValues(width) {
        const now = Math.round(width);
        return {
            'aria-valuenow': now,
            'aria-valuemin': Math.min(250, now),
            'aria-valuemax': Math.max(this.getMaxSidebarWidth(), now)
        };
    }

    /**
     * Resize with the keyboard: the left and right arrow keys change the width in steps
     *
     * @param {KeyboardEvent} e the keydown event on the resize handle
     * @returns {void}
     */
    handleResizeKeyDown(e) {
        if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') {
            return;
        }
        if (UIHelpers.useMobileView() || StateManager.getComputed('isCollapsed')) {
            return;
        }
        e.preventDefault();
        const isRTL = StateManager.getComputed('isRTL');
        const grow = (e.key === 'ArrowRight') !== !!isRTL;
        const current = typeof this.sideBarWidth === 'string' ? parseInt(this.sideBarWidth) : this.sideBarWidth;
        if (!grow && current <= 250) {
            // Same as dragging the handle below the minimum width: collapse the side menu
            this.toggleCollapse();
            StateManager.commit('changeSidebarwidth', 340);
            // The handle is not available while collapsed: continue on the button that expands the side menu again
            $(this.container).find('.expand-sidebar-btn').trigger('focus');
            return;
        }
        // Same limits as dragging: half of the screen, and never wider than the window
        const maxWidth = this.getMaxSidebarWidth();
        // Dragging or a saved width can be above the keyboard maximum: growing then keeps the width
        // instead of jumping back to the maximum, shrinking still works in steps
        const newWidth = grow
            ? Math.max(current, Math.min(maxWidth, current + 20))
            : Math.max(250, current - 20);
        if (newWidth === current) {
            return;
        }
        // handleStateChange stores the new width and applies it to the side menu
        StateManager.commit('changeSidebarwidth', newWidth);
        this.updateResizeHandleValue(newWidth);
    }

    /**
     * Handle mouse up for resize
     */
    handleMouseUp(e) {
        if (this.isMouseDown) {
            this.isMouseDown = false;
            const widthNum = typeof this.sideBarWidth === 'string' ? parseInt(this.sideBarWidth) : this.sideBarWidth;
            if (widthNum < 250 && !StateManager.getComputed('isCollapsed')) {
                this.toggleCollapse();
                StateManager.commit('changeSidebarwidth', 340);
            } else {
                StateManager.commit('changeSidebarwidth', widthNum);
                this.updateResizeHandleValue(widthNum);
            }
            $('#sidebar').addClass('transition-animate-width');
            $('#pjax-content').addClass('transition-animate-width');
        }
    }

    /**
     * Handle mouse move for resize
     */
    handleMouseMove(e) {
        if (!this.isMouseDown) return;

        const isRTL = StateManager.getComputed('isRTL');

        // Prevent emitting unwanted value on dragend
        if (e.screenX === 0 && e.screenY === 0) {
            return;
        }

        if (isRTL) {
            if ((window.innerWidth - e.clientX) > screen.width / 2) {
                StateManager.commit('maxSideBarWidth', true);
                return;
            }
            this.sideBarWidth = (window.innerWidth - e.pageX) - 8;
        } else {
            if (e.clientX > screen.width / 2) {
                StateManager.commit('maxSideBarWidth', true);
                return;
            }
            this.sideBarWidth = e.pageX - 4;
        }

        StateManager.commit('changeSidebarwidth', this.sideBarWidth);
        StateManager.commit('maxSideBarWidth', false);

        // Update sidebar width in real-time (sideBarWidth is a number, add px)
        $('#sidebar').css('width', this.sideBarWidth + 'px');
    }

    /**
     * Control active link highlighting
     */
    controlActiveLink() {
        const currentUrl = window.location.href;
        const sidemenus = StateManager.get('sidemenus') || [];
        const collapsedmenus = StateManager.get('collapsedmenus') || [];
        const questiongroups = StateManager.get('questiongroups') || [];

        // Check for corresponding menuItem
        let lastMenuItemObject = false;
        LS.ld.each(sidemenus, function(itm) {
            LS.ld.each(itm.entries, function(itmm) {
                if (LS.ld.endsWith(currentUrl, itmm.link)) {
                    lastMenuItemObject = itmm;
                }
            });
        });

        // Check for quickmenu menuLinks
        let lastQuickMenuItemObject = false;
        LS.ld.each(collapsedmenus, function(itm) {
            LS.ld.each(itm.entries, function(itmm) {
                if (LS.ld.endsWith(currentUrl, itmm.link)) {
                    lastQuickMenuItemObject = itmm;
                }
            });
        });

        // Check for corresponding question group object
        let lastQuestionGroupObject = false;
        LS.ld.each(questiongroups, function(itm) {
            const regTest = new RegExp(
                'questionGroupsAdministration/view\\?surveyid=\\d*&gid=' + itm.gid +
                '|questionGroupsAdministration/edit\\?surveyid=\\d*&gid=' + itm.gid +
                '|questionGroupsAdministration/view/surveyid/\\d*/gid/' + itm.gid +
                '|questionGroupsAdministration/edit/surveyid/\\d*/gid/' + itm.gid
            );
            if (regTest.test(currentUrl) || LS.ld.endsWith(currentUrl, itm.link)) {
                lastQuestionGroupObject = itm;
                return false;
            }
        });

        let lastQuestionObject = false;
        LS.ld.each(questiongroups, function(itm) {
            LS.ld.each(itm.questions, function(itmm) {
                const regTest = new RegExp(
                    'questionAdministration/edit\\?questionId=' + itmm.qid + '(?![0-9])' +
                    '|questionAdministration/view\\?surveyid=\\d*&gid=\\d*&qid=' + itmm.qid + '(?![0-9])' +
                    '|questionAdministration/edit/questionId/' + itmm.qid + '(?![0-9])' +
                    '|questionAdministration/view/surveyid/\\d*/gid/\\d*/qid/' + itmm.qid + '(?![0-9])'
                );
                if (regTest.test(currentUrl) || LS.ld.endsWith(currentUrl, itmm.link)) {
                    lastQuestionObject = itmm;
                    lastQuestionGroupObject = itm;
                    return false;
                }
            });
            if (lastQuestionObject !== false) {
                return false;
            }
        });

        // Unload every selection
        StateManager.commit('closeAllMenus');

        if (lastMenuItemObject !== false && !StateManager.getComputed('isCollapsed')) {
            StateManager.commit('lastMenuItemOpen', lastMenuItemObject);
        }
        if (lastQuickMenuItemObject !== false && StateManager.getComputed('isCollapsed')) {
            StateManager.commit('lastMenuItemOpen', lastQuickMenuItemObject);
        }
        if (lastQuestionGroupObject !== false) {
            StateManager.commit('lastQuestionGroupOpen', lastQuestionGroupObject);
            StateManager.commit('addToQuestionGroupOpenArray', lastQuestionGroupObject);
        }
        if (lastQuestionObject !== false) {
            StateManager.commit('lastQuestionOpen', lastQuestionObject);
        }
    }

    /**
     * Handle question group order change
     *
     * @returns {Promise} settles once the order is saved and the questions are reloaded
     */
    handleQuestionGroupOrderChange() {
        this.showLoader = true;
        this.render();

        const questiongroups = StateManager.get('questiongroups');
        const surveyid = StateManager.get('surveyid');

        return Actions.updateQuestionGroupOrder(questiongroups, surveyid)
            .then(() => {
                return Actions.getQuestions();
            })
            .then(() => {
                this.showLoader = false;
                this.render();
            })
            .catch((error) => {
                console.ls.error('questiongroups updating error!', error);
                return Actions.getQuestions()
                    .catch((retryError) => {
                        console.ls.error('questiongroups retry error!', retryError);
                    })
                    .finally(() => {
                        this.showLoader = false;
                        this.render();
                    });
            });
    }

    /**
     * Bind event handlers
     */
    bindEvents() {
        // Body mouse move for resize
        $('body').on('mousemove', this.handleMouseMove);

        // Custom events
        $(document).on('vue-sidemenu-update-link', this.controlActiveLink);
        $(document).on('vue-reload-remote', this.handleVueReloadRemote);
        $(document).on('vue-redraw', this.handleVueRedraw);
        $(document).on('pjax:send', this.handlePjaxSend);
        $(document).on('pjax:refresh', this.handlePjaxRefresh);
        $(document).on('pjax:scriptcomplete', this.observeTopbar);

        // EventBus equivalent for updateSideBar
        $(document).on('updateSideBar', this.handleUpdateSideBar);
    }

    /**
     * Handle vue-reload-remote event
     */
    handleVueReloadRemote() {
        Promise.all([
            Actions.getQuestions(),
            Actions.collectMenus()
        ]).then(() => {
            StateManager.commit('newToggleKey');
            this.controlActiveLink();
            this.renderContent();
        }).catch((error) => {
            console.ls.error(error);
        });
    }

    /**
     * Handle vue-redraw event
     */
    handleVueRedraw() {
        Promise.all([
            Actions.getQuestions(),
            Actions.collectMenus()
        ]).then(() => {
            this.controlActiveLink();
            this.renderContent();
        }).catch((error) => {
            console.ls.error(error);
        });
    }

    /**
     * Handle pjax:send event
     */
    handlePjaxSend() {
        if (UIHelpers.useMobileView() && this.smallScreenHidden) {
            this.smallScreenHidden = false;
            this.render();
        }
    }

    /**
     * Handle pjax:refresh event
     */
    handlePjaxRefresh() {
        this.controlActiveLink();
    }

    /**
     * Handle updateSideBar event
     */
    handleUpdateSideBar(e, payload) {
        this.loading = true;
        this.renderContent();

        const promises = [Promise.resolve()];

        if (payload && payload.updateQuestions) {
            promises.push(Actions.getQuestions());
        }
        if (payload && payload.collectMenus) {
            promises.push(Actions.collectMenus());
        }
        if (payload && payload.activeMenuIndex) {
            this.controlActiveLink();
        }

        Promise.all(promises)
            .catch((errors) => {
                console.ls.error(errors);
            })
            .finally(() => {
                this.loading = false;
                this.renderContent();
            });
    }

    /**
     * Render the sidebar HTML
     */
    render() {
        if (!this.container) return;

        const isCollapsed = StateManager.getComputed('isCollapsed');
        const currentTab = StateManager.get('currentTab');
        const isRTL = StateManager.getComputed('isRTL');
        const currentSidebarWidth = this.getSideBarWidth();

        let classes = 'd-flex col-lg-4 ls-ba position-relative transition-animate-width';
        if (this.smallScreenHidden) {
            classes += ' toggled';
        }

        const showMainContent = (UIHelpers.useMobileView() && this.smallScreenHidden) || !UIHelpers.useMobileView();
        const showPlaceholder = UIHelpers.useMobileView() && this.smallScreenHidden;
        const showResizeOverlay = this.isMouseDown;

        let html = '<div id="sidebar" class="' + classes + '" style="width: ' + currentSidebarWidth + 'px; display: flex;">';

        if (showMainContent) {
            // Loader overlay
            if (this.showLoader) {
                html += '<div class="sidebar_loader" style="width: ' + this.getSideBarWidth() + 'px; height: ' + $('#sidebar').height() + 'px;">' +
                    '<div class="ls-flex ls-flex-column fill align-content-center align-items-center">' +
                        '<i class="ri-loader-2-fill remix-2x remix-spin"></i>' +
                    '</div>' +
                '</div>';
            }

            html += '<div class="col-12 mainContentContainer">';
            html += '<div class="mainMenu col-12 position-relative">';

            // Sidebar state toggle (tabs)
            html += this.renderStateToggle(isCollapsed, currentTab, isRTL);

            // Side menu content
            html += '<div id="sidemenu-container" class="slide-fade" role="tabpanel" aria-labelledby="adminsidepanel__sidebar--selectorSettingsButton" style="display: ' + (!isCollapsed && currentTab === 'settings' ? 'block' : 'none') + ';"></div>';

            // Question explorer content
            html += '<div id="questionexplorer-container" class="slide-fade" role="tabpanel" aria-labelledby="adminsidepanel__sidebar--selectorStructureButton" style="display: ' + (!isCollapsed && currentTab === 'questiontree' ? 'block' : 'none') + ';"></div>';

            // Quick menu (collapsed state)
            html += '<div id="quickmenu-container" style="display: ' + (isCollapsed ? 'block' : 'none') + ';"></div>';

            // Resize handle
            if ((UIHelpers.useMobileView() && !this.smallScreenHidden) || !UIHelpers.useMobileView()) {
                html += '<div class="resize-handle ls-flex-column">';
                if (!isCollapsed) {
                    // Window splitter pattern: a focusable separator, so screen readers pass the arrow keys on and announce the width
                    html += '<div class="btn resize-btn" role="separator" tabindex="0" aria-orientation="vertical" aria-controls="sidebar"' +
                        Object.entries(this.getResizeHandleValues(currentSidebarWidth)).map(([name, value]) => ' ' + name + '="' + value + '"').join('') +
                        ' aria-label="' + UIHelpers.escapeHtml(UIHelpers.translate('resizeSidebar')) + '">' +
                        '<svg aria-hidden="true" focusable="false" width="9" height="14" viewBox="0 0 9 14" fill="none" xmlns="http://www.w3.org/2000/svg">' +
                            '<path fill-rule="evenodd" clip-rule="evenodd" d="M0.4646 0.125H3.24762V2.625H0.4646V0.125ZM6.03064 0.125H8.81366V2.625H6.03064V0.125ZM0.4646 5.75H3.24762V8.25H0.4646V5.75ZM6.03064 5.75H8.81366V8.25H6.03064V5.75ZM0.4646 11.375H3.24762V13.875H0.4646V11.375ZM6.03064 11.375H8.81366V13.875H6.03064V11.375Z" fill="currentColor"/>' +
                        '</svg>' +
                    '</div>';
                }
                html += '</div>';
            }

            html += '</div>'; // .mainMenu
            html += '</div>'; // .mainContentContainer
        }

        // Placeholder for mobile
        if (showPlaceholder) {
            html += '<div class="scoped-placeholder-greyed-area"> </div>';
        }

        // Resize overlay to prevent mouse issues
        if (showResizeOverlay) {
            html += '<div style="position: fixed; inset: 0;"></div>';
        }

        html += '</div>'; // #sidebar

        this.container.innerHTML = html;

        // Bind internal events after render
        this.bindInternalEvents();

        // Render sub-components
        this.renderContent();
        this.updateSidebarTabA11y();
    }

    /**
     * Keep exactly one sidebar tab marked selected for assistive technology.
     */
    updateSidebarTabA11y() {
        const currentTab = StateManager.get('currentTab');
        const isCollapsed = StateManager.getComputed('isCollapsed');
        const tabs = this.container.querySelectorAll('.sidebar-tab-link');

        tabs.forEach((tab) => {
            const tabName = tab.getAttribute('data-tab');
            const isSelected = tabName === currentTab;
            tab.classList.toggle('active', isSelected);
            tab.setAttribute('aria-selected', isSelected ? 'true' : 'false');
            tab.tabIndex = isSelected ? 0 : -1;
        });

        const sidemenu = document.getElementById('sidemenu-container');
        const questionexplorer = document.getElementById('questionexplorer-container');
        if (sidemenu) {
            const show = !isCollapsed && currentTab === 'settings';
            sidemenu.style.display = show ? 'block' : 'none';
            sidemenu.hidden = !show;
            sidemenu.setAttribute('aria-hidden', show ? 'false' : 'true');
        }
        if (questionexplorer) {
            const show = !isCollapsed && currentTab === 'questiontree';
            questionexplorer.style.display = show ? 'block' : 'none';
            questionexplorer.hidden = !show;
            questionexplorer.setAttribute('aria-hidden', show ? 'false' : 'true');
        }
    }

    /**
     * Render state toggle (tabs)
     */
    renderStateToggle(isCollapsed, currentTab, isRTL) {
        let html = '<div class="ls-space col-12">';
        html += '<div class="ls-flex-row align-content-space-between align-items-flex-end ls-space padding left-0 bottom-0 top-0">';

        if (!isCollapsed) {
            const settingsSelected = currentTab === 'settings';
            const structureSelected = currentTab === 'questiontree';
            html += '<div class="ls-flex-item grow-10 col-12">' +
                '<ul class="nav nav-tabs" id="adminsidepanel-sidebar-tablist" role="tablist">' +
                    '<li class="nav-item" role="presentation">' +
                        '<a id="adminsidepanel__sidebar--selectorSettingsButton" class="nav-link sidebar-tab-link' + (settingsSelected ? ' active' : '') + '" href="#settings" data-tab="settings" role="tab" aria-controls="sidemenu-container" aria-selected="' + (settingsSelected ? 'true' : 'false') + '" tabindex="' + (settingsSelected ? '0' : '-1') + '">' +
                            UIHelpers.translate('settings') +
                        '</a>' +
                    '</li>' +
                    '<li class="nav-item" role="presentation">' +
                        '<a id="adminsidepanel__sidebar--selectorStructureButton" class="nav-link sidebar-tab-link' + (structureSelected ? ' active' : '') + '" href="#structure" data-tab="questiontree" role="tab" aria-controls="questionexplorer-container" aria-selected="' + (structureSelected ? 'true' : 'false') + '" tabindex="' + (structureSelected ? '0' : '-1') + '">' +
                            UIHelpers.translate('structure') +
                        '</a>' +
                    '</li>' +
                '</ul>' +
            '</div>';
        } else {
            const arrowClass = isRTL ? 'ri-arrow-left-s-line' : 'ri-arrow-right-s-line';
            html += '<button type="button" class="btn btn-outline-secondary ls-space padding left-15 right-15 expand-sidebar-btn" aria-label="' + UIHelpers.escapeHtml(UIHelpers.translate('expandSidebar')) + '">' +
                '<i class="' + arrowClass + '" aria-hidden="true"></i>' +
            '</button>';
        }

        html += '</div>';
        html += '</div>';

        return html;
    }

    /**
     * Render content for sub-components
     */
    renderContent() {
        const sidemenuContainer = document.getElementById('sidemenu-container');
        const questionExplorerContainer = document.getElementById('questionexplorer-container');
        const quickmenuContainer = document.getElementById('quickmenu-container');

        if (sidemenuContainer) {
            this.sideMenu.render(sidemenuContainer, this.loading);
        }

        if (questionExplorerContainer) {
            this.questionExplorer.render(questionExplorerContainer, this.loading, this.handleQuestionGroupOrderChange);
        }

        if (quickmenuContainer) {
            this.quickMenu.render(quickmenuContainer, this.loading);
        }

        // Re-initialize tooltips
        UIHelpers.redoTooltips();
    }

    /**
     * Bind internal events after render
     */
    bindInternalEvents() {
        // Tab switching
        $(this.container).off('click', '.sidebar-tab-link').on('click', '.sidebar-tab-link', (e) => {
            e.preventDefault();
            const tab = $(e.currentTarget).data('tab');
            this.changeCurrentTab(tab, { focusTab: true });
        });

        $(this.container).off('keydown', '.sidebar-tab-link').on('keydown', '.sidebar-tab-link', (e) => {
            const key = e.key;
            if (['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', 'Home', 'End'].indexOf(key) === -1) {
                return;
            }

            const $tabs = $(this.container).find('.sidebar-tab-link');
            if ($tabs.length < 2) {
                return;
            }

            e.preventDefault();
            e.stopImmediatePropagation();

            const currentIndex = $tabs.index(e.currentTarget);
            let nextIndex = currentIndex;

            if (key === 'ArrowLeft' || key === 'ArrowUp') {
                nextIndex = (currentIndex - 1 + $tabs.length) % $tabs.length;
            } else if (key === 'ArrowRight' || key === 'ArrowDown') {
                nextIndex = (currentIndex + 1) % $tabs.length;
            } else if (key === 'Home') {
                nextIndex = 0;
            } else if (key === 'End') {
                nextIndex = $tabs.length - 1;
            }

            if (nextIndex !== currentIndex) {
                this.changeCurrentTab($tabs.eq(nextIndex).data('tab'), { focusTab: true });
            }
        });

        // Expand button (collapsed state)
        $(this.container).off('click', '.expand-sidebar-btn').on('click', '.expand-sidebar-btn', (e) => {
            e.preventDefault();
            this.toggleCollapse();
            // The re-render removed the focused button: continue on the resize handle (or the active tab)
            let $target = $(this.container).find('.resize-btn');
            if ($target.length === 0) {
                $target = $(this.container).find('.sidebar-tab-link[aria-selected="true"]');
            }
            $target.first().trigger('focus');
        });

        // Resize handle
        $(this.container).off('mousedown', '.resize-btn').on('mousedown', '.resize-btn', this.handleMouseDown);
        $(this.container).off('keydown', '.resize-btn').on('keydown', '.resize-btn', this.handleResizeKeyDown);
        $(document).off('mouseup.sidebar-resize').on('mouseup.sidebar-resize', this.handleMouseUp);

        // Placeholder click (mobile)
        $(this.container).off('click', '.scoped-placeholder-greyed-area').on('click', '.scoped-placeholder-greyed-area', () => this.toggleSmallScreenHide());
    }

    /**
     * Update sidebar (called externally)
     */
    update(options) {
        options = options || {};

        this.loading = true;
        this.renderContent();

        const promises = [];

        if (options.updateQuestions) {
            promises.push(Actions.getQuestions());
        }
        if (options.collectMenus) {
            promises.push(Actions.collectMenus());
        }

        Promise.all(promises)
            .then(() => {
                if (options.activeMenuIndex) {
                    this.controlActiveLink();
                }
            })
            .catch((error) => {
                console.ls.error(error);
            })
            .finally(() => {
                this.loading = false;
                this.renderContent();
            });
    }
}

export default Sidebar;
