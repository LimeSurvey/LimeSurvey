/**
 * Accessibility enhancement for Select2 widgets.
 *
 * Uses a MutationObserver to detect when Select2 containers are added to the DOM.
 * When a new container appears next to a <select> with aria-labelledby, that label
 * reference is prepended to the combobox aria-labelledby so screen readers
 * announce the correct label in all states (before and after opening).
 *
 * On select2:open, the same label reference is also copied to the search field
 * inside the dropdown.
 *
 * An aria-describedby of the <select> is copied to the combobox as well (and to the
 * inline search field of a multiple select, which gets the keyboard focus there), so
 * its description (e.g. a help text) is announced.
 *
 * Keeps aria-expanded and aria-controls on the combobox in sync when the
 * dropdown opens/closes so screen readers announce the correct state.
 *
 * In a multiple select the keyboard focus is in the inline search field, not on
 * the selection box. There the search field gets the combobox role, the label
 * and the expanded state, and the selection box loses its combobox role, so the
 * list of selected items inside is announced as a list.
 */
(function ($) {
    function getLabelledBy($select) {
        var ariaLabelledBy = $select.attr('aria-labelledby');
        if (ariaLabelledBy) {
            return ariaLabelledBy;
        }

        var selectId = $select.attr('id');
        if (!selectId) {
            return '';
        }

        var $label = $('label[for="' + selectId.replace(/"/g, '\\"') + '"]');
        if (!$label.length) {
            return '';
        }

        var labelId = $label.attr('id');
        if (!labelId) {
            labelId = selectId + '-label';
            $label.attr('id', labelId);
        }

        return labelId;
    }

    function getLabel($select) {
        return $select.attr('aria-label') || $select.attr('name') || '';
    }

    function mergeIdTokens(existing, additional) {
        var tokens = (existing || '').split(/\s+/).filter(Boolean);
        (additional || '').split(/\s+/).filter(Boolean).forEach(function (token) {
            if (tokens.indexOf(token) === -1) {
                tokens.push(token);
            }
        });
        return tokens.join(' ');
    }

    function getResultsId($select) {
        var selectId = $select.attr('id');
        if (!selectId) {
            return null;
        }

        // Apply the same normalization Select2 uses in _generateId (select2.full.js)
        return 'select2-' + selectId.replace(/(:|\.|\[|\]|,)/g, '') + '-results';
    }

    function removeMissingIdRefs($element, attribute) {
        var value = $element.attr(attribute);
        if (!value) {
            return;
        }

        var existing = value.split(/\s+/).filter(function (id) {
            return id && document.getElementById(id);
        });
        if (existing.length) {
            $element.attr(attribute, existing.join(' '));
        } else {
            $element.removeAttr(attribute);
        }
    }

    function patchMultipleSelection($select) {
        var $selection = $select.next('.select2-container').find('.select2-selection--multiple');
        var $searchField = $selection.find('.select2-search--inline .select2-search__field');
        if (!$searchField.length) {
            return;
        }

        var isOpen = $selection.attr('aria-expanded') === 'true';
        $selection.removeAttr('role aria-haspopup aria-expanded aria-labelledby aria-label');
        $searchField.attr({
            'role': 'combobox',
            'aria-haspopup': 'listbox',
            'aria-expanded': isOpen ? 'true' : 'false'
        });
        removeMissingIdRefs($searchField, 'aria-describedby');

        if (getLabelledBy($select)) {
            $searchField.removeAttr('aria-label');
        }
    }

    function patchCombobox($select) {
        patchMultipleSelection($select);

        var $combobox = $select.next('.select2-container').find('[role="combobox"]');
        if (!$combobox.length) {
            return;
        }

        // The hidden <select> may be described (e.g. by a help text): the combobox is what users reach
        var ariaDescribedBy = $select.attr('aria-describedby');
        if (ariaDescribedBy) {
            $combobox.attr('aria-describedby', mergeIdTokens($combobox.attr('aria-describedby'), ariaDescribedBy));
            // In a multiple select, keyboard focus goes to the inline search field instead of the combobox.
            // Keep its reference to the selected items that Select2 sets
            var $inlineSearch = $combobox.find('.select2-search--inline .select2-search__field');
            if ($inlineSearch.length) {
                $inlineSearch.attr('aria-describedby', mergeIdTokens($inlineSearch.attr('aria-describedby'), ariaDescribedBy));
            }
        }

        var ariaLabelledBy = getLabelledBy($select);
        var ariaLabel = getLabel($select);
        if (!ariaLabelledBy && !ariaLabel) {
            return;
        }

        if (ariaLabelledBy) {
            // Label first, then the element with the selected value: "Theme: vanilla" and not "vanilla Theme:"
            var merged = mergeIdTokens(ariaLabelledBy, $combobox.attr('aria-labelledby'));
            if (merged) {
                $combobox.attr('aria-labelledby', merged);
            }
        } else {
            $combobox.attr('aria-label', ariaLabel);
        }
    }

    function patchSearchField($select) {
        var ariaLabelledBy = getLabelledBy($select);
        var ariaLabel = getLabel($select);
        var $searchField = $('.select2-search--dropdown .select2-search__field');
        if (!$searchField.length) {
            return;
        }

        if (ariaLabelledBy) {
            $searchField.attr('aria-labelledby', ariaLabelledBy);
            $searchField.removeAttr('aria-label');
        } else if (ariaLabel) {
            $searchField.attr('aria-label', ariaLabel);
            $searchField.removeAttr('aria-labelledby');
        }
    }

    function syncComboboxExpandedState($select, isOpen) {
        var $combobox = $select.next('.select2-container').find('[role="combobox"]');
        if (!$combobox.length) {
            return;
        }

        $combobox.attr('aria-expanded', isOpen ? 'true' : 'false');

        // Select2 sets the state on the selection box, which is not the combobox in a multiple select
        $select.next('.select2-container').find('.select2-selection--multiple').not($combobox).removeAttr('aria-expanded aria-owns');

        var resultsId = getResultsId($select);
        if (!resultsId) {
            return;
        }

        if (isOpen) {
            $combobox.attr('aria-controls', resultsId);
        } else {
            $combobox.removeAttr('aria-controls');
        }
    }

    function patchSelect2Container($container) {
        var $select = $container.prev('select');
        if ($select.length) {
            patchCombobox($select);
        }
    }

    // Patch combobox aria-labelledby whenever a Select2 container is inserted into the DOM
    var observer = new MutationObserver(function (mutations) {
        mutations.forEach(function (mutation) {
            Array.prototype.forEach.call(mutation.addedNodes, function (node) {
                if (node.nodeType === 1 && $(node).hasClass('select2-container')) {
                    patchSelect2Container($(node));
                }
            });
        });
    });
    observer.observe(document.body, {childList: true, subtree: true});

    // Patch any select2 containers that already exist when the script loads
    $('.select2-container').each(function () {
        patchSelect2Container($(this));
    });

    // On open, patch the search field and sync expanded state
    $(document).on('select2:open', function (e) {
        var $select = $(e.target);
        patchSearchField($select);
        syncComboboxExpandedState($select, true);

        // Re-assert after Select2 moves focus to the inline search field,
        // reading actual open state in case the dropdown closed in the meantime.
        window.setTimeout(function () {
            var isStillOpen = $select.next('.select2-container').hasClass('select2-container--open');
            syncComboboxExpandedState($select, isStillOpen);
        }, 0);
    });

    $(document).on('select2:close', function (e) {
        syncComboboxExpandedState($(e.target), false);
    });
}(jQuery));
