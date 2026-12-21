$(document).on('ready  pjax:scriptcomplete',function() {
    var removeRow = function ()
    {
        // Don't remove last row.
        if ($(this).closest('tbody').children().length > 1)
        {
            $(this).closest('tr').fadeOut(400, function() { $(this).remove(); });
        }

    };

    /**
     * Give the elements of a cloned row ids that are not used yet, and point the
     * references inside the row (aria-describedby, aria-labelledby, for) to them.
     * Otherwise e.g. the help text of every row would describe the inputs of the first row.
     *
     * @param {jQuery} row The cloned row, not yet inserted into the page
     * @return {void}
     */
    var makeIdsUnique = function(row)
    {
        var idMap = {};
        var usedIds = {};
        row.find('[id]').each(function() {
            var oldId = this.id;
            var counter = 1;
            while (document.getElementById(oldId + '_' + counter) || usedIds[oldId + '_' + counter]) {
                counter++;
            }
            idMap[oldId] = oldId + '_' + counter;
            usedIds[idMap[oldId]] = true;
            this.id = idMap[oldId];
        });
        row.find('[aria-describedby], [aria-labelledby], label[for]').each(function() {
            var element = this;
            ['aria-describedby', 'aria-labelledby', 'for'].forEach(function(attribute) {
                var value = element.getAttribute(attribute);
                if (value) {
                    element.setAttribute(attribute, value.split(/\s+/).map(function(id) {
                        return idMap[id] || id;
                    }).join(' '));
                }
            });
        });
    };

    var addRow = function()
    {
        var baseRow = $(this).closest('tr');
        // Create row, hidden and with empty inputs.
        var newRow = baseRow.clone(true);
        newRow.find('input').each(function() { $(this).val(''); });

        // Check if the first element contains a number value and, if so, increase it by one.
        var parts = baseRow.find('input:first').val().match(/([\d]+|[^\d]+)/g);
        if (parts == null)
        {
            parts = [0];
        }
        for (var i = parts.length - 1; i >= 0; --i)
        {
            var num = parseInt(parts[i]);
            var length = parts[i].length;
            if (num === num)
            {
                parts[i] = (num + 1).toString();
                while (parts[i].length < length)
                {
                    parts[i] = '0' + parts[i];
                }
            }
        }
        newRow.find('input:first').val(parts.join(''));
        makeIdsUnique(newRow);
        baseRow.after(newRow);
        newRow.fadeIn();

    }
    $('.settingswidget .setting-list a.remove').on('click',removeRow);
    $('.settingswidget .setting-list a.add').on('click', addRow);

})
