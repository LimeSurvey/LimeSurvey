/**
 * SideMenu - Side menu component (vanilla JS)
 * Replaces _sidemenu.vue and _submenu.vue
 */
import StateManager from '../StateManager.js';
import UIHelpers from '../UIHelpers.js';

class SideMenu {
    constructor() {
        this.container = null;
        this.isLoading = true;

        // Bind methods
        this.handleMenuItemClick = this.handleMenuItemClick.bind(this);
    }

    /**
     * Render the side menu
     * @param {HTMLElement} containerEl
     * @param {boolean} loading
     */
    render(containerEl, loading) {
        this.container = containerEl;

        if (!this.container) return;

        // Menus are loaded from SideMenuData.basemenus in Sidebar.init()
        // Don't make extra AJAX calls - just render what's in state
        this.isLoading = false;
        this.renderMenu();
    }

    /**
     * Render the menu content
     */
    renderMenu() {
        if (!this.container) return;

        const sidemenus = StateManager.get('sidemenus') || [];

        // Sort menus by ordering
        const sortedMenus = LS.ld.orderBy(
            sidemenus,
            function(a) { return parseInt(a.ordering || 999999); },
            ['asc']
        );

        let html = '<div class="ls-flex-column menu-pane overflow-enabled ls-space all-0 py-4 bg-white">';

        if (this.isLoading) {
            html += UIHelpers.createLoaderWidget('sidemenuLoaderWidget', '');
        } else if (sortedMenus.length >= 2) {
            // First menu (usually main settings)
            html += '<div title="' + sortedMenus[0].title + '" id="' + sortedMenus[0].id + '" class="ls-flex-row wrap ls-space padding all-0">';
            html += this.renderSubmenu(sortedMenus[0]);
            html += '</div>';

            // Second menu (with label)
            html += '<div title="' + sortedMenus[1].title + '" id="' + sortedMenus[1].id + '" class="ls-flex-row wrap ls-space padding all-0">';
            html += '<label class="menu-label mt-3 p-2 ls-survey-menu-item">' + sortedMenus[1].title + '</label>';
            html += this.renderSubmenu(sortedMenus[1]);
            html += '</div>';
        }

        html += '</div>';

        this.container.innerHTML = html;
        this.bindEvents();
        UIHelpers.redoTooltips();
    }

    /**
     * Render a submenu
     * @param {Object} menu
     * @returns {string}
     */
    renderSubmenu(menu) {
        if (!menu || !menu.entries) return '';

        const sortedEntries = LS.ld.orderBy(
            menu.entries,
            function(a) { return parseInt(a.ordering || 999999); },
            ['asc']
        );

        let html = '<ul class="list-group subpanel col-12 level-' + (menu.level || 0) + '">';

        sortedEntries.forEach((menuItem) => {
            const linkClass = this.getLinkClass(menuItem);
            const href = menuItem.disabled ? '#' : menuItem.link;
            const target = menuItem.link_external === true ? '_blank' : '';
            const tooltip = menuItem.disabled ? menuItem.disabled_tooltip : UIHelpers.reConvertHTML(menuItem.menu_description);

            html += '<a href="' + UIHelpers.escapeHtml(href) + '"' +
                (target ? ' target="' + target + '"' : '') +
                ' id="sidemenu_' + UIHelpers.escapeHtml(menuItem.name) + '"' +
                ' class="list-group-item w-100 ' + linkClass + '"' +
                ' data-menu-item-id="' + UIHelpers.escapeHtml(menuItem.id) + '"' +
                ' data-menu-id="' + UIHelpers.escapeHtml(menuItem.menu_id) + '"' +
                // The entry has a visible label, so its description is a plain browser tooltip:
                // shown after a delay, never covering the neighbouring entries, and read by screen readers
                ' title="' + tooltip + '">';

            html += '<div class="d-flex ' + UIHelpers.escapeHtml(menuItem.menu_class || '') + '">';

            html += '<div class="ls-space padding all-0 me-auto wrapper">';
            html += UIHelpers.renderMenuIcon(menuItem.menu_icon_type, menuItem.menu_icon);
            html += '<span class="title">' + (menuItem.menu_title || '') + '</span>';
            if (menuItem.link_external === true) {
                html += '<i class="ri-external-link-fill">&nbsp;</i>';
            }
            html += '</div>';

            html += '</div>';
            html += '</a>';
        });

        html += '</ul>';

        return html;
    }

    /**
     * Get CSS classes for a menu link
     * @param {Object} menuItem
     * @returns {string}
     */
    getLinkClass(menuItem) {
        let classes = 'nowrap ';
        classes += menuItem.pjax ? 'pjax ' : ' ';
        classes += StateManager.get('lastMenuItemOpen') === menuItem.id ? 'selected ' : ' ';
        classes += menuItem.menu_icon ? '' : 'ls-survey-menu-item';
        if (menuItem.disabled) {
            classes += ' disabled';
        }
        return classes;
    }

    /**
     * Bind event handlers
     */
    bindEvents() {
        if (!this.container) return;

        // Menu item click
        $(this.container).off('click', '.list-group-item').on('click', '.list-group-item', this.handleMenuItemClick);
    }

    /**
     * Handle menu item click
     */
    handleMenuItemClick(e) {
        const $this = $(e.currentTarget);
        const menuItemId = $this.data('menu-item-id');
        const menuId = $this.data('menu-id');

        if ($this.hasClass('disabled')) {
            e.preventDefault();
            return false;
        }

        // Update state
        StateManager.commit('lastMenuItemOpen', {
            id: menuItemId,
            menu_id: menuId
        });

        // Re-render to update selected state
        this.renderMenu();

        // Use PJAX navigation for pjax-enabled links
        if ($this.hasClass('pjax')) {
            e.preventDefault();
            $(document).trigger('pjax:load', { url: $this.attr('href') });
        }
    }
}

export default SideMenu;
