/**
 * Define global setters for LimeSurvey
 * Also bootstrapping methods and window bound methods are set here
 */
import LOG from '../components/lslog';

/**
 * Delay in milliseconds before a tooltip is shown on hover or focus, so tooltips
 * don't pop up while the pointer only passes over an element.
 * A data-bs-delay attribute on the element takes precedence.
 */
const TOOLTIP_SHOW_DELAY = 500;

const globalWindowMethods = {
    // TODO: It seems below two functions are not used and can be deleted. Please confirm.
    renderBootstrapSwitch : () => {
        LOG.warn('LS.renderBootstrapSwitch is deprecated.');
    },
    unrenderBootstrapSwitch : () => {
        LOG.warn('LS.unrenderBootstrapSwitch is deprecated.');
    },
    // ==================================================================================
    /**
     * Checks that a file was chosen in the "the_file" input of an import form.
     * If not, the message is shown at the file input by the browser's form validation,
     * which works on every page and inside modals without extra markup.
     *
     * @param {HTMLFormElement} form The import form, it must contain a file input named "the_file"
     * @param {string} message The translated message to show when no file was chosen
     * @return {boolean} True if a file was chosen
     */
    validatefilename: (form, message) => {
        const fileInput = form.the_file;
        if (fileInput.value !== "") {
            fileInput.setCustomValidity('');
            return true;
        }
        if (message) {
            fileInput.setCustomValidity(message);
            // The custom message makes the input invalid: Remove it as soon as a file is chosen
            fileInput.addEventListener('change', () => fileInput.setCustomValidity(''), {once: true});
        }
        fileInput.focus();
        fileInput.reportValidity();
        return false;
    },
    doToolTip: () => {
        // A trigger whose tooltip is currently shown (or fading in/out) points to it via aria-describedby
        const getVisibleTip = (el) => {
            const tipId = el.getAttribute('aria-describedby');
            const tip = tipId ? document.getElementById(tipId) : null;
            return (tip && tip.classList.contains('tooltip')) ? tip : null;
        };
        const liveTips = new Set();

        // Set as default: also used by tooltips created elsewhere
        bootstrap.Tooltip.Default.delay = {show: TOOLTIP_SHOW_DELAY, hide: 0};

        document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function (el) {
            const instance = bootstrap.Tooltip.getInstance(el);
            if (instance) {
                // Bootstrap 5.1 does not cancel a running fade transition on dispose, its callback
                // then crashes on the disposed instance (this._config is null) - so keep visible ones
                const visibleTip = getVisibleTip(el);
                if (visibleTip) {
                    liveTips.add(visibleTip);
                    return;
                }
                try { instance.dispose(); } catch (e) {}
            }
            new bootstrap.Tooltip(el);
        });

        // Remove any orphaned tooltip popups left in the DOM
        document.querySelectorAll('.tooltip.bs-tooltip-auto, .tooltip.bs-tooltip-top, .tooltip.bs-tooltip-bottom, .tooltip.bs-tooltip-start, .tooltip.bs-tooltip-end, .tooltip.show').forEach(function (el) {
            if (!liveTips.has(el)) {
                el.remove();
            }
        });
    },
    doSelect2: () => {
        $("select.activate-search").select2();


	$(document).on('select2:open', function(e) {
	  document.querySelector(`[aria-controls="select2-${e.target.id}-results"]`).focus();
	});
    },
    // finds any duplicate array elements using the fewest possible comparison
    arrHasDupes:  ( arrayToCheck ) => {
        return (new Set(arrayToCheck).size !== arrayToCheck.length);
    },
    arrHasDupesWhich: ( arrayToCheck ) => {
        const unique = [...new Set(arrayToCheck)];
        return unique.filter(item => !arrayToCheck.includes(item)).length > 0;
    },
    getkey :  (e) => {
        return (window.event) ? window.event.keyCode :(e ? e.which : null);
    },
    goodchars : (e, goods) => {
        const key = globalWindowMethods.getkey(e);
        if (key == null) return true;

        // get character
        const keychar = (String.fromCharCode(key)).toLowerCase();

        goods = goods.toLowerCase();

        return (goods.indexOf(keychar) != -1) || ( key==null || key==0 || key==8 || key==9  || key==27 );

    },
    tableCellAdapters: () => {
        $('table.activecell').on("click", [
            'tbody td input:checkbox',
            'tbody td input:radio',
            'tbody td label',
            'tbody th input:checkbox',
            'tbody th input:radio',
            'tbody th label'
        ].join(', '), function(e) {
            e.stopPropagation();
        });
        $('table.activecell').on("click", 'tbody td, tbody th', function() {
            if($(this).find("input:radio,input:checkbox").length==1)
            {
              $(this).find("input:radio").click();
              $(this).find("input:radio").triggerHandler("click");
              $(this).find("input:checkbox").click();
              $(this).find("input:checkbox").triggerHandler("click");
            }
        });
    },
    sendPost: (url,content, contentObject) => {
        contentObject = contentObject || {};
        const $form = $("<form method='POST'>").attr("action", url);
        if(typeof content == 'string' && content != ''){
            try {
                Object.assign(contentObject, JSON.parse(content));
            } catch(e) { console.error('JSON parse on sendPost failed!') }
        }

        Object.entries(contentObject).forEach(([key, value]) => {
            $("<input type='hidden'>").attr("name", key).attr("value", value).appendTo($form);
        });

        $("<input type='hidden'>").attr("name", LS.data.csrfTokenName).attr("value", LS.data.csrfToken).appendTo($form);
        $form.appendTo("body");
        $form.submit();
    },
    addHiddenElement: (form, name, value) => {
        $('<input type="hidden"/>').attr('name', name).attr('value', value).appendTo($(form));
    },
    fixAccordionPosition : () => {
        $('#accordion').on('shown.bs.collapse',".panel-collapse.collapse", function (e) {
            if(e.target != this) return;
            $('#accordion').find('.panel-collapse.collapse').not('#'+$(this).attr('id')).collapse('hide');
        });
    },
    /**
     * Validates that an end date is not lower than a start date
     * @param {Object} startDatePicker Start datepicker object
     * @param {Object} endDatePicker End datepicker object
     * @param {?function} errorCallback Optional function to call in case of error
     */
    validateEndDateHigherThanStart: (startDatePicker, endDatePicker, errorCallback) => {
        if (!startDatePicker || !startDatePicker.date()) {
            return true;
        }
        if (!endDatePicker || !endDatePicker.date()) {
            return true;
        }
        const difference = endDatePicker.date().diff(startDatePicker.date());
        if (difference >= 0) {
            return true;
        }
        if (typeof errorCallback === 'function') {
            errorCallback();
        }
        return false;
    },
};
const globalStartUpMethods = {
    bootstrapping : ()=>{
        // $('button,input[type=submit],input[type=button],input[type=reset],.button').button();
        // $('button,input[type=submit],input[type=button],input[type=reset],.button').addClass("limebutton");

        $(".progressbar").each(function(){
            var pValue = parseInt($(this).attr('name'));
            $(this).progressbar({value: pValue});

            if (pValue > 85){ $("div",$(this)).css({ 'background': 'Red' }); }
            $("div",this).html(pValue + "%");
        });
        /* set default for select2 */
        $.fn.select2.defaults.set("theme", "bootstrap-5");
        globalWindowMethods.tableCellAdapters();
    }
};


export {globalStartUpMethods, globalWindowMethods};