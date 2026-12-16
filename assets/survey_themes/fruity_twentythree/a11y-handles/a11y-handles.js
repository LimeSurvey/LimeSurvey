const A11yHandles = {
	handleTooltip: function handleTooltip() {
		document.body.addEventListener('keydown', function (e) {
			if (e.key == 'Escape') {
				console.log('Escape key pressed');
				document
					.querySelectorAll('[data-bs-toggle="tooltip"]')
					.forEach((tooltipTriggerEl) => {
						const tooltip = bootstrap.Tooltip.getInstance(tooltipTriggerEl);
						tooltip.hide();
					});
			}
		});
	},

	handleTitle: function handleTitle() {
		const existingTitle = document.title;
		const heading = document.querySelector('h1.group-title');
		if (heading) {
			document.title = existingTitle + ' - ' + heading.textContent;
		}
	},
};

/**
 * Hides the keyboard focus ring while the participant uses a mouse or touch, and shows it again
 * as soon as they navigate with the keyboard. The mode is kept across pages in the session storage.
 * Without JavaScript the class is never set, so the focus ring always stays visible.
 */
const initNavigationMode = function initNavigationMode() {
	const pointerClass = 'ls-pointer-nav';
	const storageKey = 'lsNavigationMode';
	// Keys that move the focus or change a choice
	const navigationKeys = ['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight', 'Home', 'End', 'PageUp', 'PageDown', ' '];
	const textEntrySelector = 'textarea, [contenteditable]:not([contenteditable="false"]), ' +
		'input:not([type="radio"]):not([type="checkbox"]):not([type="button"]):not([type="submit"])' +
		':not([type="reset"]):not([type="image"]):not([type="range"]):not([type="file"]):not([type="color"])';

	const setMode = function setMode(mode) {
		document.documentElement.classList.toggle(pointerClass, mode === 'pointer');
		try {
			sessionStorage.setItem(storageKey, mode);
		} catch (e) {
			// Storage can be unavailable (private mode, blocked site data): The mode then only lasts for this page
		}
	};

	try {
		if (sessionStorage.getItem(storageKey) === 'pointer') {
			document.documentElement.classList.add(pointerClass);
		}
	} catch (e) {
		// See setMode()
	}

	document.addEventListener('pointerdown', function () {
		setMode('pointer');
	}, true);
	document.addEventListener('keydown', function (event) {
		if (event.key === 'Tab') {
			setMode('keyboard');
			return;
		}
		// Arrow keys, Space etc. inside a text field edit the text instead of navigating
		if (navigationKeys.includes(event.key) && !(event.target.matches && event.target.matches(textEntrySelector))) {
			setMode('keyboard');
		}
	}, true);
};

/**
 * Is the answer not in an irrelevant subquestion (filter of jQuery)
 * @return {boolean}
 */
const isRelevant = function isRelevant() {
	return !$(this).closest('.ls-irrelevant').length;
};

/**
 * Is the mandatory list with comment question answered, as ExpressionScript: An item checked or selected, the comment is not needed
 * @param {jQuery} $question .question-container.list-with-comment
 * @return {boolean}
 */
const isListWithCommentAnswered = function isListWithCommentAnswered($question) {
	return $question.find('.radio-item input:radio').is(':checked') ||
		String($question.find('select.list-question-select').val() || '') !== '';
};

/**
 * Is the mandatory multiple choice with comments question answered, as ExpressionScript: An item checked or the Other text filled (Other has no checkbox), the comments are not needed
 * @param {jQuery} $question .question-container.multiple-opt-comments
 * @return {boolean}
 */
const isMultipleChoiceWithCommentsAnswered = function isMultipleChoiceWithCommentsAnswered($question) {
	return $question.find('.checkbox-item input:checkbox').filter(isRelevant).is(':checked') ||
		$question.find('.other-text-item input:text').filter(isRelevant).filter(function () {
			return String($(this).val() || '').trim() !== '';
		}).length > 0;
};

/**
 * Is the mandatory ranking question answered, as ExpressionScript: Each rank filled, only one if min or max answers is set (data-ranking-limited of answer.twig, each rank if the view does not have it)
 * @param {jQuery} $question .question-container.ranking
 * @return {boolean}
 */
const isRankingAnswered = function isRankingAnswered($question) {
	const $ranks = $question.find('.select-item select');
	const ranked = $ranks.filter(function () {
		return String($(this).val() || '') !== '';
	}).length;
	if ($question.find('[data-ranking-limited="1"]').length) {
		return ranked > 0;
	}
	// Irrelevant choices (array filter) can not be ranked: Not more ranks than relevant choices
	const $choices = $question.find('.ls-choice');
	const relevantChoices = $choices.length ? $choices.not('.ls-irrelevant').length : $ranks.length;
	return ranked >= Math.min($ranks.length, relevantChoices);
};

/**
 * Is the mandatory question answered
 * Ranking, list with comment, multiple choice with comments: see their own function
 * Each text, date and select filled, each group of radio checked, one checkbox checked (in each row of an array). Other text only when its box is checked. Not comment, not the input of the slider widget (…slid: the value is in the other input). Not in irrelevant subquestions.
 * @param {jQuery} $question .question-container
 * @return {boolean}
 */
const isAnswered = function isAnswered($question) {
	if ($question.hasClass('ranking')) {
		return isRankingAnswered($question);
	}
	if ($question.hasClass('list-with-comment')) {
		return isListWithCommentAnswered($question);
	}
	if ($question.hasClass('multiple-opt-comments')) {
		return isMultipleChoiceWithCommentsAnswered($question);
	}
	const requiredSelector = '.text-item:not(.other-text-item):not(.comment-item) input:text:not([name$="slid"]),' +
		'.text-item:not(.other-text-item):not(.comment-item) textarea,.dropdown-item select,.radio-item input:radio,.checkbox-item input:checkbox,' +
		'.date-item input.date-control,select.list-question-select';
	let answered = true;
	$question.find(requiredSelector).filter(isRelevant).each(function () {
		const name = this.name;
		if ($(this).is(':radio')) {
			answered = answered && $question.find(':radio').filter(function () { return this.name === name; }).is(':checked');
		} else if ($(this).is(':checkbox')) {
			// As ExpressionScript: One box checked in each row of an array, else in the question
			const $group = $(this).closest('tr', $question[0]);
			answered = answered && ($group.length ? $group : $question).find('.checkbox-item input:checkbox').filter(isRelevant).is(':checked');
		} else {
			const value = String($(this).val() || '').trim();
			// Date in dropdowns: "INVALID" while a part is missing (date.js)
			answered = answered && value !== '' && !($(this).is('.date-control') && value === 'INVALID');
		}
	});
	// Other box checked (multiple choice): Its text is needed too, as on the server. In a list, the text of Other is only checked by its ExpressionScript validation (other_comment_mandatory)
	$question.find('.other-text-item input:text').filter(isRelevant).each(function () {
		const otherChecked = $(this).closest('li').find('input:checkbox:checked').length > 0;
		answered = answered && (!otherChecked || String($(this).val() || '').trim() !== '');
	});
	return answered;
};

/**
 * Error of a question announced when it happens: The first tip in error of the question is set in its empty role alert (question.twig), empty if none.
 * The tips get classChangeError or classChangeGood at each ExpressionScript run (each key, each click), the first run at page load included:
 * Ignored until the first action of the participant on the page (capture: Before any other handler, whatever the order of the scripts).
 * Question in error after a failed submit (input-error set by the server): When the focus first enters it, its mandatory tips (no event) or its first tip in error are set.
 */
const announceQuestionErrors = function announceQuestionErrors() {
	let initialRun = true;
	const actionEvents = ['keydown', 'mousedown', 'touchstart'];
	const endInitialRun = function () {
		initialRun = false;
		actionEvents.forEach(function (eventName) {
			document.removeEventListener(eventName, endInitialRun, true);
		});
	};
	actionEvents.forEach(function (eventName) {
		document.addEventListener(eventName, endInitialRun, true);
	});
	$(document).on('classChangeError classChangeGood', '.ls-em-tip', function () {
		if (initialRun) {
			return;
		}
		const $question = $(this).closest('.question-container');
		const $alert = $question.find('.ls-question-alert');
		// Question view changed by the theme (no alert, or the alert of another question inside): Not handled
		if ($alert.length !== 1) {
			return;
		}
		// After the classes of the tips are updated (old_template_core_pre.js), once for all the tips changed during the same ExpressionScript run
		clearTimeout($alert.data('alertTimeout'));
		$alert.data('alertTimeout', setTimeout(function () {
			let text = $question.find('.ls-em-tip.ls-em-error').not('.ls-question-mandatory').first().text().trim();
			// Mandatory tips in the alert while the question is not answered: Set again when no other tip is in error
			if (text === '' && $question.data('mandatoryAlert')) {
				text = $question.data('mandatoryAlert');
			}
			// Only if it changes: The same error is not announced again at each key
			if ($alert.text() !== text) {
				$alert.text(text);
			}
		}, 0));
	});
	$(document).on('focusin', '.question-container.input-error', function () {
		const $question = $(this);
		const $alert = $question.find('.ls-question-alert');
		// Question view changed by the theme (no alert, or the alert of another question inside): Not handled
		if ($alert.length !== 1) {
			return;
		}
		// Once: Not at each focus of an answer
		if ($question.data('errorAnnounced')) {
			return;
		}
		$question.data('errorAnnounced', true);
		// All the mandatory tips, as shown (the generic one, then the specific one: Check an item, Other text…)
		// div: Not the "Required" span of the question text (asterisk.twig)
		const mandatoryText = $question.find('div.ls-question-mandatory').map(function () {
			return $(this).text().trim();
		}).get().filter(Boolean).join(' ');
		const text = mandatoryText || $question.find('.ls-em-tip.ls-em-error').first().text().trim();
		$question.data('mandatoryAlert', mandatoryText);
		// Already set by the ExpressionScript run if the error happened in this page
		if ($alert.text() !== text) {
			$alert.text(text);
		}
	});
	// Mandatory tip in the alert: No ExpressionScript event when the question is answered, emptied then (except a tip in error)
	$(document).on('input change', '.question-container', function () {
		const $question = $(this);
		if (!$question.data('mandatoryAlert') || !isAnswered($question)) {
			return;
		}
		$question.data('mandatoryAlert', false);
		$question.find('.ls-question-alert').text($question.find('.ls-em-tip.ls-em-error').first().text().trim());
	});
};

// Document-level listeners: Register only once, they survive the ajax page loads
initNavigationMode();
announceQuestionErrors();

$(document).on('ready pjax:scriptcomplete', function () {
	A11yHandles.handleTooltip();
	A11yHandles.handleTitle();
});

export default A11yHandles;
