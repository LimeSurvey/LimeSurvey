/******/ (() => { // webpackBootstrap
/******/ 	var __webpack_modules__ = ({

/***/ "./src/Actions.js"
/*!************************!*\
  !*** ./src/Actions.js ***!
  \************************/
(__unused_webpack_module, __webpack_exports__, __webpack_require__) {

"use strict";
__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony import */ var _AjaxHelper_js__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! ./AjaxHelper.js */ "./src/AjaxHelper.js");
/* harmony import */ var _StateManager_js__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! ./StateManager.js */ "./src/StateManager.js");
/**
 * Actions - Vanilla JS replacement for Vuex actions
 * Handles async operations and API calls
 */


const Actions = function () {
  'use strict';

  /**
   * Logger utility
   */
  function log() {
    if (console.ls && console.ls.log) {
      console.ls.log.apply(console.ls, arguments);
    }
  }

  /**
   * Trigger pjax refresh and update toggle key
   */
  function updatePjax() {
    $(document).trigger('pjax:refresh');
    _StateManager_js__WEBPACK_IMPORTED_MODULE_1__["default"].commit('newToggleKey');
  }

  /**
   * Fetch side menus from server
   * @returns {Promise}
   */
  function getSidemenus() {
    return new Promise(function (resolve, reject) {
      _AjaxHelper_js__WEBPACK_IMPORTED_MODULE_0__["default"].get(window.SideMenuData.getMenuUrl, {
        position: 'side'
      }).then(function (result) {
        log('sidemenues', result);
        const newSidemenus = LS.ld.orderBy(result.data.menues, function (a) {
          return parseInt(a.order || 999999);
        }, ['desc']);
        _StateManager_js__WEBPACK_IMPORTED_MODULE_1__["default"].commit('updateSidemenus', newSidemenus);
        updatePjax();
        resolve(newSidemenus);
      }).catch(function (error) {
        reject(error);
      });
    });
  }

  /**
   * Fetch collapsed/quick menus from server
   * @returns {Promise}
   */
  function getCollapsedmenus() {
    return new Promise(function (resolve, reject) {
      _AjaxHelper_js__WEBPACK_IMPORTED_MODULE_0__["default"].get(window.SideMenuData.getMenuUrl, {
        position: 'collapsed'
      }).then(function (result) {
        log('quickmenu', result);
        const newCollapsedmenus = LS.ld.orderBy(result.data.menues, function (a) {
          return parseInt(a.order || 999999);
        }, ['desc']);
        _StateManager_js__WEBPACK_IMPORTED_MODULE_1__["default"].commit('updateCollapsedmenus', newCollapsedmenus);
        updatePjax();
        resolve(newCollapsedmenus);
      }).catch(function (error) {
        reject(error);
      });
    });
  }

  /**
   * Fetch questions from server
   * @returns {Promise}
   */
  function getQuestions() {
    return new Promise(function (resolve, reject) {
      _AjaxHelper_js__WEBPACK_IMPORTED_MODULE_0__["default"].get(window.SideMenuData.getQuestionsUrl).then(function (result) {
        log('Questions', result);
        const newQuestiongroups = result.data.groups;
        _StateManager_js__WEBPACK_IMPORTED_MODULE_1__["default"].commit('updateQuestiongroups', newQuestiongroups);
        updatePjax();
        resolve(newQuestiongroups);
      }).catch(function (error) {
        reject(error);
      });
    });
  }

  /**
   * Collect both side menus and collapsed menus
   * @returns {Promise}
   */
  function collectMenus() {
    return Promise.all([getSidemenus(), getCollapsedmenus()]);
  }

  /**
   * Toggle lock/unlock organizer setting
   * @returns {Promise}
   */
  function unlockLockOrganizer() {
    return new Promise(function (resolve, reject) {
      const newAllowOrganizer = _StateManager_js__WEBPACK_IMPORTED_MODULE_1__["default"].get('allowOrganizer') ? 0 : 1;
      const lockValue = newAllowOrganizer ? '0' : '1';
      _AjaxHelper_js__WEBPACK_IMPORTED_MODULE_0__["default"].post(window.SideMenuData.unlockLockOrganizerUrl, {
        setting: 'lock_organizer',
        newValue: lockValue
      }).then(function (result) {
        log('setUsersettingLog', result);
        _StateManager_js__WEBPACK_IMPORTED_MODULE_1__["default"].commit('setAllowOrganizer', newAllowOrganizer);
        resolve(result);
      }).catch(function (error) {
        reject(error);
      });
    });
  }

  /**
   * Change current tab and reload data
   * @param {string} tab
   * @returns {Promise}
   */
  function changeCurrentTab(tab) {
    _StateManager_js__WEBPACK_IMPORTED_MODULE_1__["default"].commit('changeCurrentTab', tab);
    return Promise.all([collectMenus(), getQuestions()]);
  }

  /**
   * Update question group order on server
   * @param {Array} questiongroups
   * @param {string} surveyid
   * @returns {Promise}
   */
  function updateQuestionGroupOrder(questiongroups, surveyid) {
    const onlyGroupsArray = LS.ld.map(questiongroups, function (questiongroup) {
      const questions = LS.ld.map(questiongroup.questions, function (question) {
        return {
          qid: question.qid,
          question: question.question,
          gid: question.gid,
          question_order: question.question_order
        };
      });
      return {
        gid: questiongroup.gid,
        group_name: questiongroup.group_name,
        group_order: questiongroup.group_order,
        questions: questions
      };
    });
    return _AjaxHelper_js__WEBPACK_IMPORTED_MODULE_0__["default"].post(window.SideMenuData.updateOrderLink, {
      grouparray: onlyGroupsArray,
      surveyid: surveyid
    });
  }
  return {
    updatePjax: updatePjax,
    getSidemenus: getSidemenus,
    getCollapsedmenus: getCollapsedmenus,
    getQuestions: getQuestions,
    collectMenus: collectMenus,
    unlockLockOrganizer: unlockLockOrganizer,
    changeCurrentTab: changeCurrentTab,
    updateQuestionGroupOrder: updateQuestionGroupOrder
  };
}();
/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = (Actions);

/***/ },

/***/ "./src/AjaxHelper.js"
/*!***************************!*\
  !*** ./src/AjaxHelper.js ***!
  \***************************/
(__unused_webpack_module, __webpack_exports__, __webpack_require__) {

"use strict";
__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/**
 * AjaxHelper - Vanilla JS replacement for runAjax mixin
 * Provides Promise-based AJAX methods using jQuery
 */
const AjaxHelper = function () {
  'use strict';

  /**
   * Core AJAX request method
   * @param {string} uri - Request URL
   * @param {Object} data - Request data
   * @param {string} method - HTTP method
   * @returns {Promise}
   */
  function _runAjax(uri, data, method) {
    data = data || {};
    method = method || 'get';

    // Ensure CSRF token is included for non-GET requests
    // (the global ajaxPrefilter can hold a stale token after PJAX navigation)
    if (method !== 'get' && window.LS && window.LS.data && window.LS.data.csrfTokenName) {
      data[window.LS.data.csrfTokenName] = window.LS.data.csrfToken;
    }
    return new Promise(function (resolve, reject) {
      if (typeof $ === 'undefined') {
        reject('JQUERY NOT AVAILABLE!');
        return;
      }
      $.ajax({
        url: uri,
        method: method,
        data: data,
        dataType: 'json',
        success: function (response, status, xhr) {
          resolve({
            success: true,
            data: response,
            transferStatus: status,
            xhr: xhr
          });
        },
        error: function (xhr, status, error) {
          const responseData = xhr.responseJSON || xhr.responseText;
          reject({
            success: false,
            error: error,
            data: responseData,
            transferStatus: status,
            xhr: xhr
          });
        }
      });
    });
  }

  /**
   * POST request
   * @param {string} uri
   * @param {Object} data
   * @returns {Promise}
   */
  function post(uri, data) {
    return _runAjax(uri, data, 'post');
  }

  /**
   * GET request
   * @param {string} uri
   * @param {Object} data
   * @returns {Promise}
   */
  function get(uri, data) {
    return _runAjax(uri, data, 'get');
  }

  /**
   * DELETE request
   * @param {string} uri
   * @param {Object} data
   * @returns {Promise}
   */
  function deleteRequest(uri, data) {
    return _runAjax(uri, data, 'delete');
  }

  /**
   * PUT request
   * @param {string} uri
   * @param {Object} data
   * @returns {Promise}
   */
  function put(uri, data) {
    return _runAjax(uri, data, 'put');
  }
  return {
    post: post,
    get: get,
    delete: deleteRequest,
    put: put
  };
}();
/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = (AjaxHelper);

/***/ },

/***/ "./src/StateManager.js"
/*!*****************************!*\
  !*** ./src/StateManager.js ***!
  \*****************************/
(__unused_webpack_module, __webpack_exports__, __webpack_require__) {

"use strict";
__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/**
 * StateManager - Vanilla JS replacement for Vuex store
 * Manages sidebar state with sessionStorage persistence
 *
 * Unified implementation used across admin and global sidepanels
 */
const StateManager = function () {
  'use strict';

  let state = {};
  let storageKey = '';
  let listeners = [];
  let mutations = {};
  let getters = {};
  let persistKeys = null; // null = persist all, array = persist only these keys

  /**
   * Initialize state with default values
   * @param {Object} config - Configuration object
   * @param {string} config.storagePrefix - Storage key prefix (e.g., 'limesurveyadminsidepanel')
   * @param {string|number} [config.userid] - User ID
   * @param {string|number} [config.surveyid] - Survey ID (optional)
   * @param {Object} config.defaultState - Default state object
   * @param {Object} [config.mutations] - Mutations object (optional)
   * @param {Object} [config.getters] - Getters object (optional)
   */
  function init(config) {
    if (!config || !config.storagePrefix || !config.defaultState) {
      console.error('StateManager.init requires storagePrefix and defaultState');
      return state;
    }

    // Build storage key
    storageKey = config.storagePrefix;
    if (config.userid) {
      storageKey += '_' + config.userid;
    }
    if (config.surveyid) {
      storageKey += '_' + config.surveyid;
    }

    // Reset subscribers so old callbacks don't leak across re-inits
    listeners = [];

    // Set mutations, getters, and persist keys
    mutations = config.mutations || {};
    getters = config.getters || {};
    persistKeys = config.persistKeys || null;

    // Try to load from sessionStorage
    const savedState = loadFromStorage();
    state = Object.assign({}, config.defaultState, savedState);
    return state;
  }

  /**
   * Load state from sessionStorage
   */
  function loadFromStorage() {
    try {
      const saved = sessionStorage.getItem(storageKey);
      if (saved) {
        return JSON.parse(saved);
      }
    } catch (e) {
      console.warn('Failed to load state from sessionStorage:', e);
    }
    return {};
  }

  /**
   * Save state to sessionStorage
   */
  function saveToStorage() {
    try {
      if (persistKeys) {
        var toSave = {};
        for (var i = 0; i < persistKeys.length; i++) {
          var k = persistKeys[i];
          if (state.hasOwnProperty(k)) {
            toSave[k] = state[k];
          }
        }
        sessionStorage.setItem(storageKey, JSON.stringify(toSave));
      } else {
        sessionStorage.setItem(storageKey, JSON.stringify(state));
      }
    } catch (e) {
      console.warn('Failed to save state to sessionStorage:', e);
    }
  }

  /**
   * Get current state value
   * @param {string} [key] - State key to retrieve (omit to get entire state)
   * @returns {*} State value or entire state object
   */
  function get(key) {
    if (key) {
      return state[key];
    }
    return state;
  }

  /**
   * Set state value and persist
   * @param {string} key - State key
   * @param {*} value - New value
   */
  function set(key, value) {
    const oldValue = state[key];
    state[key] = value;
    saveToStorage();
    notifyListeners(key, value, oldValue);
  }

  /**
   * Subscribe to state changes
   * @param {Function} callback - Callback function (key, newValue, oldValue)
   * @returns {Function} Unsubscribe function
   */
  function subscribe(callback) {
    listeners.push(callback);
    return function unsubscribe() {
      listeners = listeners.filter(l => l !== callback);
    };
  }

  /**
   * Notify listeners of state change
   * @param {string} key - Changed state key
   * @param {*} newValue - New value
   * @param {*} oldValue - Old value
   */
  function notifyListeners(key, newValue, oldValue) {
    listeners.forEach(function (listener) {
      listener(key, newValue, oldValue);
    });
  }

  /**
   * Commit a mutation
   * @param {string} mutation - Mutation name
   * @param {*} payload - Mutation payload
   */
  function commit(mutation, payload) {
    if (mutations[mutation]) {
      mutations[mutation](payload);
    } else {
      console.warn('Unknown mutation:', mutation);
    }
  }

  /**
   * Get a computed value from getters
   * @param {string} getter - Getter name
   * @returns {*} Computed value
   */
  function getComputed(getter) {
    if (getters[getter]) {
      return getters[getter]();
    }
    console.warn('Unknown getter:', getter);
    return undefined;
  }

  /**
   * Register mutations (can be called after init to add more mutations)
   * @param {Object} newMutations - Mutations to register
   */
  function registerMutations(newMutations) {
    Object.assign(mutations, newMutations);
  }

  /**
   * Register getters (can be called after init to add more getters)
   * @param {Object} newGetters - Getters to register
   */
  function registerGetters(newGetters) {
    Object.assign(getters, newGetters);
  }
  return {
    init: init,
    get: get,
    set: set,
    commit: commit,
    getComputed: getComputed,
    subscribe: subscribe,
    registerMutations: registerMutations,
    registerGetters: registerGetters,
    getState: function () {
      return state;
    }
  };
}();
/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = (StateManager);

/***/ },

/***/ "./src/UIHelpers.js"
/*!**************************!*\
  !*** ./src/UIHelpers.js ***!
  \**************************/
(__unused_webpack_module, __webpack_exports__, __webpack_require__) {

"use strict";
__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/**
 * UIHelpers - Utility functions for UI operations
 */
const UIHelpers = function () {
  'use strict';

  /**
   * Translate a string using SideMenuData translations
   * @param {string} str - String to translate
   * @returns {string}
   */
  function translate(str) {
    if (window.SideMenuData && window.SideMenuData.translate) {
      return window.SideMenuData.translate[str] || str;
    }
    return str;
  }

  /**
   * Re-initialize tooltips
   */
  function redoTooltips() {
    if (window.LS && window.LS.doToolTip) {
      window.LS.doToolTip();
    }
  }

  /**
   * Convert HTML entities back to characters
   * Uses the same character mapping as the original Vue component
   * @param {string} string
   * @returns {string}
   */
  function reConvertHTML(string) {
    if (!string) return '';

    // HTML entity decode map (subset of commonly used)
    var entityMap = {
      '&#039;': "'",
      '&copy;': '\u00A9',
      '&reg;': '\u00AE',
      '&#36;': '$',
      '&#37;': '%',
      '&#64;': '@',
      '&Agrave;': '\u00C0',
      '&Aacute;': '\u00C1',
      '&Acirc;': '\u00C2',
      '&Atilde;': '\u00C3',
      '&Auml;': '\u00C4',
      '&Aring;': '\u00C5',
      '&AElig;': '\u00C6',
      '&Ccedil;': '\u00C7',
      '&Egrave;': '\u00C8',
      '&Eacute;': '\u00C9',
      '&Ecirc;': '\u00CA',
      '&Euml;': '\u00CB',
      '&Igrave;': '\u00CC',
      '&Iacute;': '\u00CD',
      '&Icirc;': '\u00CE',
      '&Iuml;': '\u00CF',
      '&ETH;': '\u00D0',
      '&Ntilde;': '\u00D1',
      '&Otilde;': '\u00D5',
      '&Ouml;': '\u00D6',
      '&Oslash;': '\u00D8',
      '&Ugrave;': '\u00D9',
      '&Uacute;': '\u00DA',
      '&Ucirc;': '\u00DB',
      '&Uuml;': '\u00DC',
      '&Yacute;': '\u00DD',
      '&THORN;': '\u00DE',
      '&szlig;': '\u00DF',
      '&agrave;': '\u00E0',
      '&aacute;': '\u00E1',
      '&acirc;': '\u00E2',
      '&atilde;': '\u00E3',
      '&auml;': '\u00E4',
      '&aring;': '\u00E5',
      '&aelig;': '\u00E6',
      '&ccedil;': '\u00E7',
      '&egrave;': '\u00E8',
      '&eacute;': '\u00E9',
      '&ecirc;': '\u00EA',
      '&euml;': '\u00EB',
      '&igrave;': '\u00EC',
      '&iacute;': '\u00ED',
      '&icirc;': '\u00EE',
      '&iuml;': '\u00EF',
      '&eth;': '\u00F0',
      '&ntilde;': '\u00F1',
      '&ograve;': '\u00F2',
      '&oacute;': '\u00F3',
      '&ocirc;': '\u00F4',
      '&otilde;': '\u00F5',
      '&ouml;': '\u00F6',
      '&oslash;': '\u00F8',
      '&ugrave;': '\u00F9',
      '&uacute;': '\u00FA',
      '&ucirc;': '\u00FB',
      '&yacute;': '\u00FD',
      '&thorn;': '\u00FE',
      '&yuml;': '\u00FF'
    };
    for (var entity in entityMap) {
      if (entityMap.hasOwnProperty(entity)) {
        string = string.split(entity).join(entityMap[entity]);
      }
    }

    // Also handle numeric entities
    string = string.replace(/&#(\d+);/g, function (match, dec) {
      return String.fromCharCode(dec);
    });
    return string;
  }

  /**
   * Render a menu icon based on type
   * @param {string} iconType
   * @param {string} icon
   * @returns {string} HTML string
   */
  function renderMenuIcon(iconType, icon) {
    if (!icon) return '';
    switch (iconType) {
      case 'fontawesome':
        return '<i class="icon fa fa-' + escapeHtml(icon) + '">&nbsp;</i>';
      case 'image':
        return '<img class="icon" width="32px" src="' + escapeHtml(icon) + '" />';
      case 'iconclass':
      case 'remix':
        return '<i class="icon ' + escapeHtml(icon) + '">&nbsp;</i>';
      default:
        return '';
    }
  }

  /**
   * Create a loader widget HTML
   * @param {string} id
   * @param {string} extraClass
   * @returns {string}
   */
  function createLoaderWidget(id, extraClass) {
    id = id || 'loader-' + Math.floor(1000 * Math.random());
    extraClass = extraClass || '';
    return '<div id="' + escapeHtml(id) + '" class="loader--loaderWidget ls-flex ls-flex-column align-content-center align-items-center" style="min-height: 100%;">' + '<div class="ls-flex align-content-center align-items-center">' + '<div class="loader-adminpanel text-center ' + escapeHtml(extraClass) + '">' + '<div class="contain-pulse animate-pulse">' + '<div class="square"></div>' + '<div class="square"></div>' + '<div class="square"></div>' + '<div class="square"></div>' + '</div>' + '</div>' + '</div>' + '</div>';
  }

  /**
   * Parse integer or return default value
   * @param {*} val
   * @param {number} defaultVal
   * @returns {number}
   */
  function parseIntOr(val, defaultVal) {
    defaultVal = defaultVal !== undefined ? defaultVal : 999999;
    var intVal = parseInt(val, 10);
    if (isNaN(intVal)) {
      return defaultVal;
    }
    return intVal;
  }

  /**
   * Check if we're in mobile view
   * @returns {boolean}
   */
  function useMobileView() {
    return window.innerWidth < 768;
  }

  /**
   * @param {string} str
   * @returns {string}
   */
  function escapeHtml(str) {
    if (!str) return '';
    return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }
  return {
    translate: translate,
    redoTooltips: redoTooltips,
    reConvertHTML: reConvertHTML,
    renderMenuIcon: renderMenuIcon,
    createLoaderWidget: createLoaderWidget,
    parseIntOr: parseIntOr,
    useMobileView: useMobileView,
    escapeHtml: escapeHtml
  };
}();
/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = (UIHelpers);

/***/ },

/***/ "./src/components/QuestionExplorer.js"
/*!********************************************!*\
  !*** ./src/components/QuestionExplorer.js ***!
  \********************************************/
(__unused_webpack_module, __webpack_exports__, __webpack_require__) {

"use strict";
__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony import */ var _StateManager_js__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! ../StateManager.js */ "./src/StateManager.js");
/* harmony import */ var _Actions_js__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! ../Actions.js */ "./src/Actions.js");
/* harmony import */ var _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__ = __webpack_require__(/*! ../UIHelpers.js */ "./src/UIHelpers.js");
/**
 * QuestionExplorer - Question groups explorer component
 * Matches original _questionsgroups.vue implementation
 */



class QuestionExplorer {
  constructor() {
    this.container = null;
    this.onOrderChange = null;

    // Drag and drop state - matching Vue component data()
    this.active = [];
    this.questiongroupDragging = false;
    this.draggedQuestionGroup = null;
    this.questionDragging = false;
    this.draggedQuestion = null;
    this.draggedQuestionsGroup = null;
    this.orderChanged = false; // Track if order actually changed during drag
    this.lastDragenterGid = null; // Prevent duplicate dragenter processing
    this.dragStartGroupOrder = null; // Group gids in display order at dragstart
    this.dragStartQuestionOrder = null; // Question qids per group in display order at dragstart
    this.dragQuestionOrder = null; // Question qids per group with the dragged question at its current place
    this.$draggedQuestionItem = null; // List item of the dragged question, moved along during the drag
    this.pendingFocusSelector = null; // Element to refocus after a keyboard move re-renders the list
    this.scrolledToActive = null; // Opened question/group the list was last scrolled to
  }

  /**
   * Render the question explorer
   */
  render(containerEl, loading, orderChangeCallback) {
    this.container = containerEl;
    this.onOrderChange = orderChangeCallback;
    if (!this.container) return;
    this.active = _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].get('questionGroupOpenArray') || [];
    this.ensureLiveRegion();
    this.renderExplorer();
  }

  /**
   * Check if group is open
   */
  isOpen(gid) {
    if (this.questiongroupDragging === true) return false;
    return LS.ld.indexOf(this.active, gid) !== -1;
  }

  /**
   * Check if group is active
   */
  isActive(gid) {
    return gid == _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].get('lastQuestionGroupOpen');
  }

  /**
   * Get question group item classes - matching Vue questionGroupItemClasses()
   */
  questionGroupItemClasses(questiongroup) {
    var classes = '';
    classes += this.isOpen(questiongroup.gid) ? ' selected ' : ' ';
    classes += this.isActive(questiongroup.gid) ? ' activated ' : ' ';
    if (this.draggedQuestionGroup !== null) {
      classes += this.draggedQuestionGroup.gid === questiongroup.gid ? ' dragged' : ' ';
    }
    return classes;
  }

  /**
   * Get question item classes - matching Vue questionItemClasses()
   */
  questionItemClasses(question) {
    var classes = '';
    classes += _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].get('lastQuestionOpen') === question.qid ? 'selected activated' : 'selected ';
    if (this.draggedQuestion !== null) {
      classes += this.draggedQuestion.qid === question.qid ? ' dragged' : ' ';
    }
    return classes;
  }

  /**
   * Render the explorer content - matching Vue template exactly
   */
  renderExplorer() {
    if (!this.container) return;
    var questiongroups = _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].get('questiongroups') || [];
    var allowOrganizer = _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].get('allowOrganizer') === null ? 1 : _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].get('allowOrganizer') === 1;
    var surveyIsActive = window.SideMenuData.isActive;
    var createQuestionGroupLink = window.SideMenuData.createQuestionGroupLink;
    var createQuestionLink = window.SideMenuData.createQuestionLink;
    var createPermission = window.SideMenuData.createPermission;
    var createQuestionAllowed = questiongroups.length > 0 && createQuestionLink && createQuestionLink.length > 1;
    var createQuestionAllowedClass = createQuestionAllowed ? '' : 'disabled';
    var createQuestionGroupAllowedClass = createQuestionGroupLink && createQuestionGroupLink.length > 1 ? '' : 'disabled';
    // Explain why a button is disabled: Questions need a group, nothing can be added to an active survey
    var createQuestionTooltip = '';
    if (surveyIsActive) {
      createQuestionTooltip = _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].translate('deactivateSurvey');
    } else if (questiongroups.length === 0) {
      createQuestionTooltip = _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].translate('addGroupFirst');
    }
    var createQuestionGroupTooltip = surveyIsActive ? _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].translate('deactivateSurvey') : '';
    // The buttons have a visible label, so the explanation is a plain browser tooltip. The wrapper shows it
    // on hover (a disabled button gets no pointer events), the button itself exposes it to screen readers.
    var createQuestionTitle = createQuestionTooltip ? ' title="' + createQuestionTooltip + '"' : '';
    var createQuestionGroupTitle = createQuestionGroupTooltip ? ' title="' + createQuestionGroupTooltip + '"' : '';
    var orderedQuestionGroups = LS.ld.orderBy(questiongroups, function (a) {
      return _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].parseIntOr(a.group_order, 999999);
    }, ['asc']);
    var html = '<div id="questionexplorer" class="ls-flex-column fill ls-ba menu-pane pt-2">';

    // Toolbar buttons
    html += '<div class="ls-flex-row button-sub-bar mb-2">';
    // The three buttons are a list for assistive technology; the list items do not change the layout
    html += '<div class="scoped-toolbuttons-right me-2" role="list">';
    html += '<span role="listitem">';
    html += '<button type="button" class="btn btn-sm btn-outline-secondary toggle-organizer-btn" title="' + _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].translate(allowOrganizer ? 'lockOrganizerTitle' : 'unlockOrganizerTitle') + '">';
    html += '<i class="' + (allowOrganizer ? 'ri-lock-unlock-fill' : 'ri-lock-fill') + '" aria-hidden="true"></i>';
    html += '</button>';
    html += '</span>';
    html += '<span role="listitem">';
    html += '<button type="button" class="btn btn-sm btn-outline-secondary me-2 expand-all-btn" title="' + _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].translate('expandAll') + '">';
    html += '<i class="ri-expand-up-down-line" aria-hidden="true"></i>';
    html += '</button>';
    html += '</span>';
    html += '<span role="listitem">';
    html += '<button type="button" class="btn btn-sm btn-outline-secondary me-2 collapse-all-btn" title="' + _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].translate('collapseAll') + '">';
    html += '<i class="ri-contract-up-down-line" aria-hidden="true"></i>';
    html += '</button>';
    html += '</span>';
    html += '</div>';
    html += '</div>';

    // Create buttons, hidden without permission
    if (createPermission) {
      html += '<div class="ls-flex-row wrap align-content-center align-items-center button-sub-bar">';
      html += '<div class="scoped-toolbuttons-left mb-2 d-flex align-items-center">';
      html += '<div class="create-question px-3"' + createQuestionTitle + '>';
      html += '<a id="adminsidepanel__sidebar--selectorCreateQuestion" href="' + this.createFullQuestionLink(createQuestionLink) + '" class="btn btn-primary pjax ' + createQuestionAllowedClass + '"' + createQuestionTitle + '>';
      html += '<i class="ri-add-circle-fill"></i>&nbsp;' + _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].translate('createQuestion');
      html += '</a>';
      html += '</div>';
      html += '<div' + createQuestionGroupTitle + '>';
      html += '<a id="adminsidepanel__sidebar--selectorCreateQuestionGroup" href="' + createQuestionGroupLink + '" class="btn btn-secondary pjax ' + createQuestionGroupAllowedClass + '"' + createQuestionGroupTitle + '>';
      html += _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].translate('createPage');
      html += '</a>';
      html += '</div>';
      html += '</div>';
      html += '</div>';
    }

    // Question groups list
    html += '<div class="ls-flex-row ls-space padding all-0">';
    html += '<ul class="list-group col-12 questiongroup-list-group">';
    orderedQuestionGroups.forEach((questiongroup, groupIndex) => {
      html += this.renderQuestionGroup(questiongroup, allowOrganizer, surveyIsActive, groupIndex, orderedQuestionGroups.length);
    });
    html += '</ul>';
    html += '</div>';
    html += '</div>';
    var keptFocusSelector = this.focusedControlSelector();
    this.container.innerHTML = html;
    if (keptFocusSelector && !this.pendingFocusSelector) {
      // Re-rendering replaced the focused control (e.g. "Expand group"): keep the keyboard focus on it
      var keptFocusTarget = this.container.querySelector(keptFocusSelector);
      if (keptFocusTarget) {
        keptFocusTarget.focus();
      }
    }
    this.bindEvents();
    _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].redoTooltips();
    this.initQuestionTooltips();
    this.restoreFocus();
    this.scrollActiveIntoView();
  }

  /**
   * Scroll the opened question (or group) into view once each time it changes,
   * so it is visible next to the editor even far down a long survey
   */
  scrollActiveIntoView() {
    var qid = _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].get('lastQuestionOpen');
    var key = qid ? 'q' + qid : 'g' + _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].get('lastQuestionGroupOpen');
    // A hidden tab can't be measured; try again when it's shown
    if (key === this.scrolledToActive || this.container.offsetParent === null) return;
    var item = qid ? this.container.querySelector('.question-question-list-item.activated') : this.container.querySelector('.questiongroup-list-group > li.activated > .q-group');
    // The questions may not be loaded yet
    if (!item) return;
    this.scrolledToActive = key;
    var box = this.container.getBoundingClientRect();
    var boxBottom = Math.min(box.bottom, window.innerHeight);
    var rect = item.getBoundingClientRect();
    if (rect.top < box.top || rect.bottom > boxBottom) {
      this.container.scrollTop += rect.top - box.top - (boxBottom - box.top - rect.height) / 2;
    }
  }

  /**
   * Re-initialize the question-item tooltips with a fixed positioning strategy.
   *
   * The links deliberately omit data-bs-toggle="tooltip" so the global
   * LS.doToolTip() (re-run on every pjax navigation) doesn't re-create them with
   * its default 'absolute' strategy, which mispositions them inside the sidebar.
   * We own these tooltips here and always use the 'fixed' strategy.
   */
  initQuestionTooltips() {
    if (typeof bootstrap === 'undefined' || !bootstrap.Tooltip || !this.container) {
      return;
    }
    this.container.querySelectorAll('.question-link[title]').forEach(function (el) {
      var existing = bootstrap.Tooltip.getInstance(el);
      if (existing) {
        try {
          existing.dispose();
        } catch (e) {}
      }
      new bootstrap.Tooltip(el, {
        // Beside the entry (Bootstrap mirrors it for RTL), so it does not cover the neighbouring entries
        placement: 'right',
        container: 'body',
        popperConfig: {
          strategy: 'fixed'
        }
      });
    });
  }
  createFullQuestionLink(baseLink) {
    if (!baseLink) return '#';
    if (LS.reparsedParameters && LS.reparsedParameters().combined && LS.reparsedParameters().combined.gid) {
      return baseLink + '&gid=' + LS.reparsedParameters().combined.gid;
    }
    return baseLink;
  }

  /**
   * Render question group - matching Vue template
   *
   * @param {Object} questiongroup the question group to render
   * @param {boolean} allowOrganizer whether reordering is unlocked
   * @param {boolean} surveyIsActive whether the survey is active
   * @param {number} groupIndex position of the group in display order (0-based)
   * @param {number} groupCount total number of groups
   * @returns {string} the group list item HTML
   */
  renderQuestionGroup(questiongroup, allowOrganizer, surveyIsActive, groupIndex, groupCount) {
    var classes = 'list-group-item ls-flex-column' + this.questionGroupItemClasses(questiongroup);
    var isGroupOpen = this.isOpen(questiongroup.gid);
    var groupActivated = this.isActive(questiongroup.gid);
    var groupNameText = this.groupName(questiongroup);
    var html = '<li class="' + classes + '" data-gid="' + questiongroup.gid + '">';

    // Question group header
    html += '<div class="q-group d-flex nowrap ls-space padding right-5 bottom-5 bg-white ms-2 p-2" data-gid="' + questiongroup.gid + '">';

    // Drag handle
    html += '<div class="bigIcons dragPointer me-1 questiongroup-drag-handle ' + (allowOrganizer ? '' : 'disabled') + '" ';
    html += (allowOrganizer ? 'draggable="true"' : '') + ' data-gid="' + questiongroup.gid + '">';
    html += '<svg width="9" height="14" viewBox="0 0 9 14" fill="none" xmlns="http://www.w3.org/2000/svg">';
    html += '<path fill-rule="evenodd" clip-rule="evenodd" d="M0.4646 0.125H3.24762V2.625H0.4646V0.125ZM6.03064 0.125H8.81366V2.625H6.03064V0.125ZM0.4646 5.75H3.24762V8.25H0.4646V5.75ZM6.03064 5.75H8.81366V8.25H6.03064V5.75ZM0.4646 11.375H3.24762V13.875H0.4646V11.375ZM6.03064 11.375H8.81366V13.875H6.03064V11.375Z" fill="currentColor"/>';
    html += '</svg>';
    html += '</div>';

    // Expand/collapse toggle
    var rotateStyle = isGroupOpen ? 'transform: rotate(90deg)' : 'transform: rotate(0deg)';
    html += '<button type="button" class="btn btn-link p-0 border-0 align-self-start text-body cursor-pointer me-1 toggle-questiongroup" data-gid="' + questiongroup.gid + '"';
    html += ' aria-expanded="' + (isGroupOpen ? 'true' : 'false') + '" aria-label="' + _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].escapeHtml(_UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].translate(isGroupOpen ? 'collapseGroup' : 'expandGroup') + ': ' + groupNameText) + '">';
    html += '<i class="ri-arrow-right-s-fill d-inline-block" aria-hidden="true" style="' + rotateStyle + '"></i>';
    html += '</button>';

    // Question group name
    html += '<div class="w-100 position-relative">';
    html += '<div class="cursor-pointer">';
    html += '<a class="d-flex pjax questiongroup-link" href="' + questiongroup.link + '" data-gid="' + questiongroup.gid + '">';
    html += '<span class="question_text_ellipsize">' + _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].escapeHtml(groupNameText) + '</span>';
    html += '</a>';
    html += '</div>';

    // Dropdown and badge
    html += '<div class="position-absolute top-0 d-flex align-items-center" style="right:5px">';
    html += '<div class="toggle-questiongroup" data-gid="' + questiongroup.gid + '">';
    html += '<span class="badge reverse-color ls-space margin right-5">' + (questiongroup.questions ? questiongroup.questions.length : 0) + '</span>';
    html += '</div>';

    // Dropdown menu - always render, 3-dot icon always visible
    if (questiongroup.groupDropdown || allowOrganizer) {
      var groupDropdown = questiongroup.groupDropdown || {};
      html += '<div class="dropdown questiongroup-dropdown' + (groupActivated ? ' active' : '') + '">';
      html += '<button type="button" id="qg-dropdown-' + questiongroup.gid + '" class="ls-questiongroup-tools questiongroup-dropdown-toggle cursor-pointer btn btn-link p-0 align-middle text-body" data-gid="' + questiongroup.gid + '" data-bs-toggle="dropdown" aria-expanded="false"';
      html += ' aria-label="' + _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].escapeHtml(_UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].translate('pageActionsMenu') + ': ' + groupNameText) + '">';
      html += '<i class="ri-more-fill" aria-hidden="true"></i>';
      html += '</button>';
      html += '<ul class="dropdown-menu" aria-labelledby="qg-dropdown-' + questiongroup.gid + '">';
      if (allowOrganizer) {
        html += this.renderMoveItems('data-gid="' + questiongroup.gid + '"', groupIndex > 0, groupIndex < groupCount - 1);
      }
      for (var key in groupDropdown) {
        if (!groupDropdown.hasOwnProperty(key)) continue;
        var value = groupDropdown[key];
        if (key !== 'delete') {
          html += '<li>';
          html += '<a class="dropdown-item" id="' + (value.id || '') + '" href="' + value.url + '">';
          html += '<span class="' + (value.icon || '') + '"></span> ' + value.label;
          html += '</a>';
          html += '</li>';
        } else {
          html += '<li class="' + (value.disabled ? 'disabled' : '') + '">';
          if (!value.disabled) {
            html += '<a href="#" onclick="return false;" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#confirmation-modal" data-btnclass="btn-danger" data-title="' + _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].escapeHtml(value.dataTitle || '') + '" data-btntext="' + _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].escapeHtml(value.dataBtnText || '') + '" data-onclick="' + _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].escapeHtml(value.dataOnclick || '') + '" data-message="' + _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].escapeHtml(value.dataMessage || '') + '">';
          } else {
            html += '<a href="#" onclick="return false;" class="dropdown-item" data-bs-toggle="tooltip" data-bs-placement="bottom" title="' + _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].escapeHtml(value.title || '') + '">';
          }
          html += '<span class="' + (value.icon || '') + '"></span> ' + value.label;
          html += '</a>';
          html += '</li>';
        }
      }
      html += '</ul>';
      html += '</div>';
    }
    html += '</div>';
    html += '</div>';
    html += '</div>';

    // Questions list (if open) - matching Vue transition
    if (isGroupOpen && questiongroup.questions) {
      html += this.renderQuestionsList(questiongroup, allowOrganizer, surveyIsActive, groupIndex, groupCount);
    }
    html += '</li>';
    return html;
  }

  /**
   * Render questions list
   *
   * @param {Object} questiongroup the question group whose questions are rendered
   * @param {boolean} allowOrganizer whether reordering is unlocked
   * @param {boolean} surveyIsActive whether the survey is active
   * @param {number} groupIndex position of the group in display order (0-based)
   * @param {number} groupCount total number of groups
   * @returns {string} the question list HTML
   */
  renderQuestionsList(questiongroup, allowOrganizer, surveyIsActive, groupIndex, groupCount) {
    var orderedQuestions = LS.ld.orderBy(questiongroup.questions, function (a) {
      return _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].parseIntOr(a.question_order, 999999);
    }, ['asc']);
    var html = '<ul class="list-group background-muted padding-left question-question-list" style="padding-right:15px">';
    orderedQuestions.forEach((question, questionIndex) => {
      // A question at either end of its group can still move into the neighbouring group
      var canMoveUp = questionIndex > 0 || groupIndex > 0;
      var canMoveDown = questionIndex < orderedQuestions.length - 1 || groupIndex < groupCount - 1;
      html += this.renderQuestion(question, questiongroup, allowOrganizer, surveyIsActive, canMoveUp, canMoveDown);
    });
    html += '</ul>';
    return html;
  }

  /**
   * Render single question - matching Vue template exactly
   *
   * @param {Object} question the question to render
   * @param {Object} questiongroup the group the question belongs to
   * @param {boolean} allowOrganizer whether reordering is unlocked
   * @param {boolean} surveyIsActive whether the survey is active
   * @param {boolean} canMoveUp whether the question can be moved up
   * @param {boolean} canMoveDown whether the question can be moved down
   * @returns {string} the question list item HTML
   */
  renderQuestion(question, questiongroup, allowOrganizer, surveyIsActive, canMoveUp, canMoveDown) {
    var classes = 'list-group-item question-question-list-item ls-flex-row align-items-flex-start ' + this.questionItemClasses(question);
    var itemActivated = Number(_StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].get('lastQuestionOpen')) === Number(question.qid);
    // Always show dropdown HTML, use CSS/JS hover to control visibility
    var showDropdown = true;
    var questionHasCondition = question.relevance !== '1';
    var html = '<li class="' + classes + '" data-qid="' + question.qid + '" data-gid="' + questiongroup.gid + '" data-is-hidden="' + question.hidden + '" data-questiontype="' + question.type + '" data-has-condition="' + questionHasCondition + '">';

    // Drag handle (only if survey not active)
    if (!surveyIsActive) {
      html += '<div class="margin-right bigIcons dragPointer question-question-list-item-drag question-drag-handle ' + (allowOrganizer ? '' : 'disabled') + '" ';
      html += (allowOrganizer ? 'draggable="true"' : '') + ' data-qid="' + question.qid + '" data-gid="' + questiongroup.gid + '">';
      html += '<svg width="9" height="14" viewBox="0 0 9 14" fill="none" xmlns="http://www.w3.org/2000/svg">';
      html += '<path fill-rule="evenodd" clip-rule="evenodd" d="M0.4646 0.125H3.24762V2.625H0.4646V0.125ZM6.03064 0.125H8.81366V2.625H6.03064V0.125ZM0.4646 5.75H3.24762V8.25H0.4646V5.75ZM6.03064 5.75H8.81366V8.25H6.03064V5.75ZM0.4646 11.375H3.24762V13.875H0.4646V11.375ZM6.03064 11.375H8.81366V13.875H6.03064V11.375Z" fill="currentColor"/>';
      html += '</svg>';
      html += '</div>';
    }

    // Question link
    html += '<a href="' + question.link + '" class="pjax question-question-list-item-link display-as-container question-link" data-qid="' + question.qid + '" data-gid="' + question.gid + '" title="' + _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].escapeHtml(question.question_flat) + '">';
    html += '<span class="question_text_ellipsize ' + (question.hidden ? 'question-hidden' : '') + '">';
    html += '[' + _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].escapeHtml(question.title) + '] &rsaquo; ' + _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].escapeHtml(question.question_flat);
    html += '</span>';
    html += '</a>';

    // Question dropdown - always render, 3-dot icon always visible
    // Questions can only be reordered while the survey is inactive, same as dragging
    var canReorder = allowOrganizer && !surveyIsActive;
    if (question.questionDropdown || canReorder) {
      var questionDropdown = question.questionDropdown || {};
      var dropdownStyle = 'right:10px';
      html += '<div class="dropdown question-dropdown position-absolute' + (itemActivated ? ' active' : '') + '" style="' + dropdownStyle + '">';
      html += '<button type="button" id="q-dropdown-' + question.qid + '" class="ls-question-tools question-dropdown-toggle ms-auto position-relative cursor-pointer btn btn-link p-0 align-middle text-body" data-qid="' + question.qid + '" data-bs-toggle="dropdown" aria-expanded="false"';
      html += ' aria-label="' + _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].escapeHtml(_UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].translate('questionActionsMenu') + ': [' + question.title + '] ' + question.question_flat) + '">';
      html += '<i class="ri-more-fill" aria-hidden="true"></i>';
      html += '</button>';
      html += '<ul class="dropdown-menu" aria-labelledby="q-dropdown-' + question.qid + '">';
      if (canReorder) {
        html += this.renderMoveItems('data-qid="' + question.qid + '" data-gid="' + questiongroup.gid + '"', canMoveUp, canMoveDown);
      }
      for (var key in questionDropdown) {
        if (!questionDropdown.hasOwnProperty(key)) continue;
        var value = questionDropdown[key];
        if (key !== 'delete' && !(key === 'language' && Array.isArray(value))) {
          var isDisabled = key === 'editDefault' && value.active === 0;
          html += '<li>';
          html += '<a class="dropdown-item ' + (isDisabled ? 'disabled' : '') + '" id="' + (value.id || '') + '" href="' + (isDisabled ? '#' : value.url) + '">';
          html += '<span class="' + (value.icon || '') + '"></span> ' + value.label;
          html += '</a>';
          html += '</li>';
        } else if (key === 'delete') {
          html += '<li class="' + (value.disabled ? 'disabled' : '') + '">';
          if (!value.disabled) {
            html += '<a href="#" onclick="return false;" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#confirmation-modal" data-btnclass="btn-danger" data-title="' + _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].escapeHtml(value.dataTitle || '') + '" data-btntext="' + _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].escapeHtml(value.dataBtnText || '') + '" data-onclick="' + _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].escapeHtml(value.dataOnclick || '') + '" data-message="' + _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].escapeHtml(value.dataMessage || '') + '">';
          } else {
            html += '<a href="#" onclick="return false;" class="dropdown-item" data-bs-toggle="tooltip" data-bs-placement="bottom" title="' + _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].escapeHtml(value.title || '') + '">';
          }
          html += '<span class="' + (value.icon || '') + '"></span> ' + value.label;
          html += '</a>';
          html += '</li>';
        } else if (key === 'language' && Array.isArray(value)) {
          html += '<li class="dropdown-divider" aria-hidden="true"></li>';
          html += '<li class="dropdown-header">Survey logic file</li>';
          value.forEach(function (language) {
            html += '<li>';
            html += '<a class="dropdown-item" id="' + (language.id || '') + '" href="' + language.url + '">';
            html += '<span class="' + (language.icon || '') + '"></span> ' + language.label;
            html += '</a>';
            html += '</li>';
          });
        }
      }
      html += '</ul>';
      html += '</div>';
    }
    html += '</li>';
    return html;
  }

  /**
   * Get the display name of a question group, falling back to its number
   *
   * @param {Object} questiongroup the question group
   * @returns {string} the group name (unescaped)
   */
  groupName(questiongroup) {
    return typeof questiongroup.group_name === 'string' && questiongroup.group_name.trim().length > 0 ? questiongroup.group_name : _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].translate('groupNumber').replace('%d', questiongroup.group_order);
  }

  /**
   * Render the "Move up" / "Move down" dropdown items, the keyboard and
   * single-pointer alternative to dragging (WCAG 2.1.1, 2.5.7)
   *
   * @param {string} dataAttributes data attributes identifying the item to move
   * @param {boolean} canMoveUp whether the item can be moved up
   * @param {boolean} canMoveDown whether the item can be moved down
   * @returns {string} the dropdown items HTML
   */
  renderMoveItems(dataAttributes, canMoveUp, canMoveDown) {
    var html = '';
    html += '<li><button type="button" class="dropdown-item questionexplorer-move" data-direction="up" ' + dataAttributes + (canMoveUp ? '' : ' disabled') + '>';
    html += '<span class="ri-arrow-up-line" aria-hidden="true"></span> ' + _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].escapeHtml(_UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].translate('moveUp'));
    html += '</button></li>';
    html += '<li><button type="button" class="dropdown-item questionexplorer-move" data-direction="down" ' + dataAttributes + (canMoveDown ? '' : ' disabled') + '>';
    html += '<span class="ri-arrow-down-line" aria-hidden="true"></span> ' + _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].escapeHtml(_UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].translate('moveDown'));
    html += '</button></li>';
    html += '<li class="dropdown-divider" aria-hidden="true"></li>';
    return html;
  }

  /**
   * Create the live region used to announce keyboard moves. It lives outside
   * the explorer container so re-rendering doesn't recreate it.
   *
   * @returns {void}
   */
  ensureLiveRegion() {
    if (document.getElementById('questionexplorer-live-region')) return;
    var region = document.createElement('div');
    region.id = 'questionexplorer-live-region';
    region.className = 'visually-hidden';
    region.setAttribute('role', 'status');
    region.setAttribute('aria-live', 'polite');
    document.body.appendChild(region);
  }

  /**
   * Announce a message to screen reader users
   *
   * @param {string} message the message to announce
   * @returns {void}
   */
  announce(message) {
    this.ensureLiveRegion();
    var region = document.getElementById('questionexplorer-live-region');
    region.textContent = '';
    // Change the content in a later tick so repeated identical messages are announced again
    setTimeout(function () {
      region.textContent = message;
    }, 100);
  }

  /**
   * Translate a message and fill its numbered %1$s, %2$s, ... placeholders
   *
   * @param {string} key translation key
   * @param {Array} values placeholder values, in placeholder order
   * @returns {string} the formatted message
   */
  formatMessage(key, values) {
    return _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].translate(key).replace(/%(\d+)\$s/g, function (match, position) {
      var value = values[position - 1];
      return value === undefined ? match : String(value);
    });
  }

  /**
   * Selector of the explorer control that has the keyboard focus, to find
   * the same control again after a re-render replaced all elements
   *
   * @returns {string|null} the selector, null if the focus is not on such a control
   */
  focusedControlSelector() {
    var focused = document.activeElement;
    if (!this.container || !focused || !this.container.contains(focused)) {
      return null;
    }
    var toolbarButtons = ['toggle-organizer-btn', 'expand-all-btn', 'collapse-all-btn'];
    for (var i = 0; i < toolbarButtons.length; i++) {
      if (focused.classList.contains(toolbarButtons[i])) {
        return '.' + toolbarButtons[i];
      }
    }
    var gid = _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].parseIntOr(focused.getAttribute('data-gid'), 0);
    var qid = _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].parseIntOr(focused.getAttribute('data-qid'), 0);
    if (focused.tagName === 'BUTTON' && focused.classList.contains('toggle-questiongroup')) {
      return 'button.toggle-questiongroup[data-gid="' + gid + '"]';
    }
    if (focused.classList.contains('questiongroup-link')) {
      return 'a.questiongroup-link[data-gid="' + gid + '"]';
    }
    if (focused.classList.contains('question-link')) {
      return 'a.question-link[data-qid="' + qid + '"]';
    }
    if (focused.classList.contains('questiongroup-dropdown-toggle')) {
      return 'button.questiongroup-dropdown-toggle[data-gid="' + gid + '"]';
    }
    if (focused.classList.contains('question-dropdown-toggle')) {
      return 'button.question-dropdown-toggle[data-qid="' + qid + '"]';
    }
    var createButtons = ['adminsidepanel__sidebar--selectorCreateQuestion', 'adminsidepanel__sidebar--selectorCreateQuestionGroup'];
    if (createButtons.indexOf(focused.id) !== -1) {
      return '#' + focused.id;
    }
    return null;
  }

  /**
   * Move focus back to the moved item after a re-render replaced its elements
   *
   * @returns {void}
   */
  restoreFocus() {
    if (!this.pendingFocusSelector || !this.container) return;
    var target = this.container.querySelector(this.pendingFocusSelector);
    if (target) {
      target.focus();
    }
  }

  /**
   * Get question groups sorted by their group order
   *
   * @param {Array} questiongroups the question groups
   * @returns {Array} a new array with the same group objects in display order
   */
  orderedGroups(questiongroups) {
    return LS.ld.orderBy(questiongroups, function (g) {
      return _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].parseIntOr(g.group_order, 999999);
    }, ['asc']);
  }

  /**
   * Get the questions of a group sorted by their question order
   *
   * @param {Object} questiongroup the question group
   * @returns {Array} a new array with the same question objects in display order
   */
  orderedQuestions(questiongroup) {
    return LS.ld.orderBy(questiongroup.questions || [], function (q) {
      return _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].parseIntOr(q.question_order, 999999);
    }, ['asc']);
  }

  /**
   * Move a question group one position up or down and save the new order
   *
   * @param {number} gid id of the group to move
   * @param {string} direction 'up' or 'down'
   * @returns {void}
   */
  moveQuestionGroup(gid, direction) {
    var questiongroups = _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].get('questiongroups') || [];
    var ordered = this.orderedGroups(questiongroups);
    var index = ordered.findIndex(function (g) {
      return g.gid === gid;
    });
    var targetIndex = index + (direction === 'up' ? -1 : 1);
    if (index === -1 || targetIndex < 0 || targetIndex >= ordered.length) return;
    var moved = ordered.splice(index, 1)[0];
    ordered.splice(targetIndex, 0, moved);
    ordered.forEach(function (g, idx) {
      g.group_order = idx + 1;
    });
    _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].commit('updateQuestiongroups', questiongroups);
    this.announce(this.formatMessage('movedToPosition', [targetIndex + 1, ordered.length]));
    this.saveKeyboardMove('.questiongroup-dropdown-toggle[data-gid="' + gid + '"]');
  }

  /**
   * Move a question one position up or down, into the neighbouring group when
   * it is already at the edge of its own group, and save the new order
   *
   * @param {number} qid id of the question to move
   * @param {number} gid id of the group the question currently belongs to
   * @param {string} direction 'up' or 'down'
   * @returns {void}
   */
  moveQuestion(qid, gid, direction) {
    var up = direction === 'up';
    var questiongroups = _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].get('questiongroups') || [];
    var groups = this.orderedGroups(questiongroups);
    var groupIndex = groups.findIndex(function (g) {
      return g.gid === gid;
    });
    if (groupIndex === -1) return;
    var sourceGroup = groups[groupIndex];
    var sourceQuestions = this.orderedQuestions(sourceGroup);
    var questionIndex = sourceQuestions.findIndex(function (q) {
      return q.qid === qid;
    });
    if (questionIndex === -1) return;
    var question = sourceQuestions[questionIndex];
    var targetGroup = sourceGroup;
    var targetQuestions = sourceQuestions;
    var targetIndex = questionIndex + (up ? -1 : 1);
    var changesGroup = up ? targetIndex < 0 : targetIndex >= sourceQuestions.length;
    if (changesGroup) {
      targetGroup = groups[groupIndex + (up ? -1 : 1)];
      if (!targetGroup) return;
      targetQuestions = this.orderedQuestions(targetGroup);
      targetIndex = up ? targetQuestions.length : 0;
      LS.ld.remove(sourceGroup.questions, function (q) {
        return q.qid === qid;
      });
      targetGroup.questions = targetGroup.questions || [];
      targetGroup.questions.push(question);
      question.gid = targetGroup.gid;
      this.addActive(targetGroup.gid);
    }
    sourceQuestions.splice(questionIndex, 1);
    targetQuestions.splice(targetIndex, 0, question);
    sourceQuestions.forEach(function (q, idx) {
      q.question_order = idx + 1;
    });
    targetQuestions.forEach(function (q, idx) {
      q.question_order = idx + 1;
    });
    _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].commit('updateQuestiongroups', questiongroups);
    this.announce(changesGroup ? this.formatMessage('movedToGroup', [this.groupName(targetGroup), targetIndex + 1, targetQuestions.length]) : this.formatMessage('movedToPosition', [targetIndex + 1, targetQuestions.length]));
    this.saveKeyboardMove('.question-dropdown-toggle[data-qid="' + qid + '"]');
  }

  /**
   * Re-render and save after a keyboard move, keeping focus on the moved item
   * through all re-renders the save triggers
   *
   * @param {string} focusSelector selector of the element to keep focused
   * @returns {void}
   */
  saveKeyboardMove(focusSelector) {
    this.pendingFocusSelector = focusSelector;
    this.renderExplorer();
    var saving = this.onOrderChange ? this.onOrderChange() : null;
    Promise.resolve(saving).finally(() => {
      this.restoreFocus();
      this.pendingFocusSelector = null;
    });
  }

  /**
   * Add to active array
   */
  addActive(questionGroupId) {
    if (!this.isOpen(questionGroupId)) {
      this.active.push(questionGroupId);
    }
    _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].commit('questionGroupOpenArray', this.active);
  }

  /**
   * Toggle question group - matching Vue toggleQuestionGroup()
   */
  toggleQuestionGroup(questiongroup) {
    if (!this.isOpen(questiongroup.gid)) {
      this.addActive(questiongroup.gid);
      _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].commit('lastQuestionGroupOpen', questiongroup);
    } else {
      var newActive = this.active.filter(function (gid) {
        return gid !== questiongroup.gid;
      });
      this.active = newActive.slice();
      _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].commit('questionGroupOpenArray', this.active);
    }
    this.renderExplorer();
  }

  /**
   * Open question - matching Vue openQuestion()
   */
  openQuestion(question) {
    this.addActive(question.gid);
    _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].commit('lastQuestionOpen', question);
    $(document).trigger('pjax:load', {
      url: question.link
    });
  }

  /**
   * Collapse all
   */
  collapseAll() {
    this.active = [];
    _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].commit('questionGroupOpenArray', this.active);
    this.renderExplorer();
  }

  /**
   * Expand all
   */
  expandAll() {
    var questiongroups = _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].get('questiongroups') || [];
    this.active = questiongroups.map(function (questiongroup) {
      return questiongroup.gid;
    });
    _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].commit('questionGroupOpenArray', this.active);
    this.renderExplorer();
  }

  /**
   * Bind events
   */
  bindEvents() {
    if (!this.container) return;
    var $container = $(this.container);
    $container.off('.qe');

    // Toggle organizer
    $container.on('click.qe', '.toggle-organizer-btn', e => {
      e.preventDefault();

      // Update server and re-render
      _Actions_js__WEBPACK_IMPORTED_MODULE_1__["default"].unlockLockOrganizer().then(() => {
        // Toggle the state locally
        this.renderExplorer();
      });
    });

    // Collapse all
    $container.on('click.qe', '.collapse-all-btn', e => {
      e.preventDefault();
      this.collapseAll();
    });

    // Expand all
    $container.on('click.qe', '.expand-all-btn', e => {
      e.preventDefault();
      this.expandAll();
    });

    // Toggle question group
    $container.on('click.qe', '.toggle-questiongroup', e => {
      e.preventDefault();
      e.stopPropagation();
      var gid = $(e.currentTarget).data('gid');
      var questiongroups = _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].get('questiongroups') || [];
      var group = questiongroups.find(function (g) {
        return g.gid === gid;
      });
      if (group) {
        this.toggleQuestionGroup(group);
      }
    });

    // Question group link click - use PJAX navigation
    $container.on('click.qe', '.questiongroup-link', e => {
      e.preventDefault();
      e.stopPropagation();
      var gid = $(e.currentTarget).data('gid');
      var questiongroups = _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].get('questiongroups') || [];
      var group = questiongroups.find(function (g) {
        return g.gid === gid;
      });
      if (group) {
        this.addActive(group.gid);
        _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].commit('lastQuestionGroupOpen', group);
        $(document).trigger('pjax:load', {
          url: $(e.currentTarget).attr('href')
        });
      }
    });

    // Question link click - matching Vue @click.stop.prevent="openQuestion(question)"
    $container.on('click.qe', '.question-link', e => {
      e.preventDefault();
      e.stopPropagation();
      var qid = $(e.currentTarget).data('qid');
      var gid = $(e.currentTarget).data('gid');
      var questiongroups = _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].get('questiongroups') || [];
      var group = questiongroups.find(function (g) {
        return g.gid === gid;
      });
      if (group && group.questions) {
        var question = group.questions.find(function (q) {
          return q.qid === qid;
        });
        if (question) {
          this.openQuestion(question);
        }
      }
    });

    // Keyboard / single-pointer reordering from the 3-dot menus
    $container.on('click.qe', '.questionexplorer-move', e => {
      e.preventDefault();
      var $button = $(e.currentTarget);
      var direction = $button.data('direction');
      if ($button.is('[data-qid]')) {
        this.moveQuestion($button.data('qid'), $button.data('gid'), direction);
      } else {
        this.moveQuestionGroup($button.data('gid'), direction);
      }
    });

    // The question / group 3-dot menu is always visible; on hover only shift it
    // clear of the resize button for the row the resize button actually overlaps
    // vertically. Measured against the row (not the dropdown) so shifting it can't
    // feed back.
    $container.on('mouseover.qe', '.question-question-list-item, .q-group', function (e) {
      var resizeBtn = document.querySelector('#sidebar .resize-btn');
      if (resizeBtn) {
        var b = resizeBtn.getBoundingClientRect();
        var r = this.getBoundingClientRect();
        this.classList.toggle('resize-covered', b.top < r.bottom && b.bottom > r.top);
      }
    });

    // Drag events
    this.bindDragEvents($container);
  }

  /**
   * Move the dragged question right before or after the hovered question or
   * group header
   *
   * The structure is treated as one list of group headers, each followed by
   * its questions, so before a group header is the end of the previous group
   * and after it the start of that group. Only the dragged question changes
   * place, the other questions keep their order.
   *
   * @param {string} targetType 'q' for a question, 'g' for a group header
   * @param {number} targetId qid or gid of the hovered item
   * @param {string} position 'before' or 'after' the hovered item
   * @returns {boolean} whether the dragged question changed place
   */
  placeDraggedQuestion(targetType, targetId, position) {
    var currentOrder = this.dragQuestionOrder;
    if (!currentOrder || !this.draggedQuestion) return false;
    var draggedQid = this.draggedQuestion.qid;
    var items = [];
    currentOrder.forEach(function (group) {
      items.push({
        type: 'g',
        id: group.gid
      });
      group.qids.forEach(function (qid) {
        items.push({
          type: 'q',
          id: qid
        });
      });
    });
    var draggedIndex = items.findIndex(function (item) {
      return item.type === 'q' && item.id === draggedQid;
    });
    if (draggedIndex === -1) return false;
    var dragged = items.splice(draggedIndex, 1)[0];
    var targetIndex = items.findIndex(function (item) {
      return item.type === targetType && item.id === targetId;
    });
    if (targetIndex === -1) return false;
    // Nothing can go before the first group header
    items.splice(Math.max(position === 'after' ? targetIndex + 1 : targetIndex, 1), 0, dragged);
    var newOrder = [];
    items.forEach(function (item) {
      if (item.type === 'g') {
        newOrder.push({
          gid: item.id,
          qids: []
        });
      } else {
        newOrder[newOrder.length - 1].qids.push(item.id);
      }
    });
    if (LS.ld.isEqual(newOrder, currentOrder)) return false;
    var questiongroups = _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].get('questiongroups') || [];
    var targetGid = newOrder.find(function (group) {
      return group.qids.indexOf(draggedQid) !== -1;
    }).gid;
    var targetGroup = questiongroups.find(function (g) {
      return g.gid === targetGid;
    });
    if (!targetGroup) return false;
    if (this.draggedQuestionsGroup !== targetGroup) {
      LS.ld.remove(this.draggedQuestionsGroup.questions, function (q) {
        return q.qid === draggedQid;
      });
      targetGroup.questions = targetGroup.questions || [];
      targetGroup.questions.push(this.draggedQuestion);
      this.draggedQuestion.gid = targetGid;
      this.draggedQuestionsGroup = targetGroup;
      // Keep the group open after the drop, so the question stays visible
      this.addActive(targetGid);
    }
    newOrder.forEach(function (orderedGroup) {
      var group = questiongroups.find(function (g) {
        return g.gid === orderedGroup.gid;
      });
      LS.ld.each(group ? group.questions : [], function (q) {
        q.question_order = orderedGroup.qids.indexOf(q.qid) + 1;
      });
    });
    _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].commit('updateQuestiongroups', questiongroups);
    this.dragQuestionOrder = newOrder;
    this.orderChanged = !LS.ld.isEqual(newOrder, this.dragStartQuestionOrder);
    return true;
  }

  /**
   * Move the dragged question's list item to its current place in the drag
   * order, so the question itself shows where it will be dropped
   *
   * The element is moved instead of re-rendering the list, which would
   * remove the drag source and end the drag. A collapsed group gets a
   * question list for it.
   *
   * @param {jQuery} $container the question explorer container
   * @returns {void}
   */
  moveDraggedQuestionElement($container) {
    var draggedQid = this.draggedQuestion.qid;
    var group = this.dragQuestionOrder.find(function (g) {
      return g.qids.indexOf(draggedQid) !== -1;
    });
    var $group = $container.find('.questiongroup-list-group > .list-group-item[data-gid="' + group.gid + '"]');
    var $list = $group.children('.question-question-list');
    if (!$list.length) {
      $list = $('<ul class="list-group background-muted padding-left question-question-list" style="padding-right:15px"></ul>').appendTo($group);
    }
    var nextQid = group.qids[group.qids.indexOf(draggedQid) + 1];
    var $next = nextQid === undefined ? $() : $list.children('.question-question-list-item[data-qid="' + nextQid + '"]');
    if ($next.length) {
      this.$draggedQuestionItem.insertBefore($next);
    } else {
      this.$draggedQuestionItem.appendTo($list);
    }
  }

  /**
   * Move the dragged question next to the question or group header under
   * the pointer: Before it in the upper half, after it in the lower half
   *
   * Using the half keeps the list from flipping back and forth when the
   * hovered item shifts under the pointer by the move.
   *
   * @param {jQuery} $container the question explorer container
   * @param {Event} e the dragover event of the hovered item
   * @param {string} targetType 'q' for a question, 'g' for a group header
   * @param {number} targetId qid or gid of the hovered item
   * @returns {void}
   */
  dragQuestionOver($container, e, targetType, targetId) {
    var rect = e.currentTarget.getBoundingClientRect();
    var position = e.originalEvent.clientY < rect.top + rect.height / 2 ? 'before' : 'after';
    if (this.placeDraggedQuestion(targetType, targetId, position)) {
      this.moveDraggedQuestionElement($container);
    }
  }

  /**
   * Bind drag events - matching Vue drag methods exactly
   * IMPORTANT: Avoid calling renderExplorer() during active drag to maintain smooth operation
   */
  bindDragEvents($container) {
    // Question group drag start - matching startDraggingGroup
    $container.on('dragstart.qe', '.questiongroup-drag-handle[draggable="true"]', e => {
      var gid = $(e.currentTarget).data('gid');
      var questiongroups = _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].get('questiongroups') || [];
      this.draggedQuestionGroup = questiongroups.find(function (g) {
        return g.gid === gid;
      });
      this.questiongroupDragging = true;
      this.orderChanged = false; // Reset flag at start of drag
      this.lastDragenterGid = null; // Reset dragenter tracking
      this.dragStartGroupOrder = LS.ld.orderBy(questiongroups, function (g) {
        return _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].parseIntOr(g.group_order, 999999);
      }, ['asc']).map(function (g) {
        return g.gid;
      });
      e.originalEvent.dataTransfer.setData('text/plain', 'node');
      // Add dragged class directly without re-rendering
      $(e.currentTarget).closest('.list-group-item').addClass('dragged');
    });

    // Question group drag end - matching endDraggingGroup
    $container.on('dragend.qe', '.questiongroup-drag-handle', () => {
      if (this.draggedQuestionGroup !== null) {
        this.draggedQuestionGroup = null;
        this.questiongroupDragging = false;
        this.dragStartGroupOrder = null;
        // Only trigger order update if order actually changed
        if (this.orderChanged && this.onOrderChange) {
          this.onOrderChange();
        }
        this.orderChanged = false; // Reset flag
        this.renderExplorer();
      }
    });

    // Question group dragenter - matching dragoverQuestiongroup
    $container.on('dragenter.qe', '.list-group-item[data-gid]', e => {
      e.preventDefault();
      var gid = $(e.currentTarget).data('gid');

      // Skip duplicate dragenter events for same target (fires multiple times for child elements)
      if (this.questiongroupDragging && gid === this.lastDragenterGid) return;
      this.lastDragenterGid = gid;
      var questiongroups = _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].get('questiongroups') || [];
      var questiongroupObject = questiongroups.find(function (g) {
        return g.gid === gid;
      });
      if (this.questiongroupDragging && this.draggedQuestionGroup && questiongroupObject) {
        $container.find('.list-group-item').removeClass('dragged');
        $(e.currentTarget).closest('.questiongroup-list-group > .list-group-item').addClass('dragged');
        var startOrder = this.dragStartGroupOrder || [];
        var draggedGid = this.draggedQuestionGroup.gid;
        var targetIndex = startOrder.indexOf(gid);
        if (targetIndex !== -1 && startOrder.indexOf(draggedGid) !== -1) {
          var newOrder = startOrder.filter(function (g) {
            return g !== draggedGid;
          });
          newOrder.splice(targetIndex, 0, draggedGid);
          LS.ld.each(newOrder, function (orderedGid, idx) {
            var group = questiongroups.find(function (g) {
              return g.gid === orderedGid;
            });
            if (group) {
              group.group_order = idx + 1;
            }
          });
          _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].commit('updateQuestiongroups', questiongroups);
          this.orderChanged = newOrder.some(function (g, idx) {
            return g !== startOrder[idx];
          });
          // Don't re-render during drag - wait for dragend
        }
      } else if (this.questionDragging && this.draggedQuestion && questiongroupObject) {
        if (window.SideMenuData.isActive) return;
        this.addActive(questiongroupObject.gid);
      }
    });

    // Question drag start - matching startDraggingQuestion
    $container.on('dragstart.qe', '.question-drag-handle[draggable="true"]', e => {
      var qid = $(e.currentTarget).data('qid');
      var gid = $(e.currentTarget).data('gid');
      var questiongroups = _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].get('questiongroups') || [];
      var group = questiongroups.find(function (g) {
        return g.gid === gid;
      });
      if (group && group.questions) {
        this.draggedQuestion = group.questions.find(function (q) {
          return q.qid === qid;
        });
        this.draggedQuestionsGroup = group;
        this.questionDragging = true;
        this.orderChanged = false; // Reset flag at start of drag
        this.dragStartQuestionOrder = this.orderedGroups(questiongroups).map(g => {
          return {
            gid: g.gid,
            qids: this.orderedQuestions(g).map(function (q) {
              return q.qid;
            })
          };
        });
        this.dragQuestionOrder = this.dragStartQuestionOrder;
        e.originalEvent.dataTransfer.setData('application/node', 'node');
        // Add dragged class directly without re-rendering
        this.$draggedQuestionItem = $(e.currentTarget).closest('.question-question-list-item').addClass('dragged');
      }
    });

    // Question drag end - matching endDraggingQuestion
    $container.on('dragend.qe', '.question-drag-handle', () => {
      if (this.questionDragging) {
        this.questionDragging = false;
        this.draggedQuestion = null;
        this.draggedQuestionsGroup = null;
        this.dragStartQuestionOrder = null;
        this.dragQuestionOrder = null;
        this.$draggedQuestionItem = null;
        // Only trigger order update if order actually changed
        if (this.orderChanged && this.onOrderChange) {
          this.onOrderChange();
        }
        this.orderChanged = false; // Reset flag
        this.renderExplorer();
      }
    });

    // Question dragenter: Keep the group dragenter from treating questions as its drop slots
    $container.on('dragenter.qe', '.question-question-list-item', e => {
      e.preventDefault();
      e.stopPropagation();
    });

    // Question dragover: Move the dragged question next to the hovered question
    $container.on('dragover.qe', '.question-question-list-item', e => {
      var qid = $(e.currentTarget).data('qid');
      if (this.questionDragging && this.draggedQuestion && qid !== this.draggedQuestion.qid) {
        this.dragQuestionOver($container, e, 'q', qid);
      }
    });

    // Group header dragover: Move the dragged question to the end of the previous group or the start of this one
    $container.on('dragover.qe', '.q-group', e => {
      if (this.questionDragging && this.draggedQuestion) {
        this.dragQuestionOver($container, e, 'g', $(e.currentTarget).data('gid'));
      }
    });

    // Allow drop
    $container.on('dragover.qe', '.list-group-item, .question-question-list-item', function (e) {
      e.preventDefault();
    });
  }
}
/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = (QuestionExplorer);

/***/ },

/***/ "./src/components/QuickMenu.js"
/*!*************************************!*\
  !*** ./src/components/QuickMenu.js ***!
  \*************************************/
(__unused_webpack_module, __webpack_exports__, __webpack_require__) {

"use strict";
__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony import */ var _StateManager_js__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! ../StateManager.js */ "./src/StateManager.js");
/* harmony import */ var _UIHelpers_js__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! ../UIHelpers.js */ "./src/UIHelpers.js");
/**
 * QuickMenu - Collapsed menu component (vanilla JS)
 * Replaces _quickmenu.vue
 */


class QuickMenu {
  constructor() {
    this.container = null;
    this.isLoading = true;

    // Bind methods
    this.handleMenuItemClick = this.handleMenuItemClick.bind(this);
  }

  /**
   * Render the quick menu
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
    const collapsedmenus = _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].get('collapsedmenus') || [];

    // Sort menus by ordering
    const sortedMenus = LS.ld.orderBy(collapsedmenus, function (a) {
      return parseInt(a.ordering || 999999);
    }, ['asc']);
    let html = '<div class="ls-flex-column fill">';
    if (this.isLoading) {
      html += _UIHelpers_js__WEBPACK_IMPORTED_MODULE_1__["default"].createLoaderWidget('quickmenuLoadingIcon', 'loader-quickmenu');
    } else {
      sortedMenus.forEach(menu => {
        html += '<div class="ls-space margin top-10" title="' + menu.title + '">';
        html += '<div class="btn-group-vertical ls-space padding right-10">';
        const sortedEntries = this.sortMenuEntries(menu.entries);
        sortedEntries.forEach(menuItem => {
          html += this.renderMenuItem(menuItem);
        });
        html += '</div>';
        html += '</div>';
      });
    }
    html += '</div>';
    this.container.innerHTML = html;
    this.bindEvents();
    _UIHelpers_js__WEBPACK_IMPORTED_MODULE_1__["default"].redoTooltips();
  }

  /**
   * Sort menu entries by ordering
   * @param {Array} entries
   * @returns {Array}
   */
  sortMenuEntries(entries) {
    return LS.ld.orderBy(entries, function (a) {
      return parseInt(a.ordering || 999999);
    }, ['asc']);
  }

  /**
   * Render a single menu item
   * @param {Object} menuItem
   * @returns {string}
   */
  renderMenuItem(menuItem) {
    const classes = this.compileEntryClasses(menuItem);
    const tooltip = _UIHelpers_js__WEBPACK_IMPORTED_MODULE_1__["default"].reConvertHTML(menuItem.menu_description);
    const target = menuItem.link_external ? '_blank' : '_self';
    let html = '<a href="' + _UIHelpers_js__WEBPACK_IMPORTED_MODULE_1__["default"].escapeHtml(menuItem.link) + '"' + ' title="' + tooltip + '"' + ' target="' + target + '"' + ' data-bs-toggle="tooltip"' +
    // Beside the button (Bootstrap mirrors it for RTL), so it does not cover the neighbouring buttons
    ' data-bs-placement="right"' + ' class="btn ' + classes + '"' + ' data-menu-item-id="' + menuItem.id + '">';

    // Render icon based on type
    html += this.renderIcon(menuItem);
    html += '</a>';
    return html;
  }

  /**
   * Render icon based on type
   * @param {Object} menuItem
   * @returns {string}
   */
  renderIcon(menuItem) {
    const iconType = menuItem.menu_icon_type;
    const icon = menuItem.menu_icon;
    switch (iconType) {
      case 'fontawesome':
        return '<i class="quickmenuIcon fa fa-' + _UIHelpers_js__WEBPACK_IMPORTED_MODULE_1__["default"].escapeHtml(icon) + '"></i>';
      case 'image':
        return '<img width="32px" src="' + _UIHelpers_js__WEBPACK_IMPORTED_MODULE_1__["default"].escapeHtml(icon) + '" />';
      case 'iconclass':
      case 'remix':
        return '<i class="quickmenuIcon ' + _UIHelpers_js__WEBPACK_IMPORTED_MODULE_1__["default"].escapeHtml(icon) + '"></i>';
      default:
        return '';
    }
  }

  /**
   * Compile CSS classes for menu entry
   * @param {Object} menuItem
   * @returns {string}
   */
  compileEntryClasses(menuItem) {
    let classes = '';
    if (_StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].get('lastMenuItemOpen') === menuItem.id) {
      classes += ' btn-primary ';
    } else {
      classes += ' btn-outline-secondary ';
    }
    if (!menuItem.link_external) {
      classes += ' pjax ';
    }
    return classes;
  }

  /**
   * Bind event handlers
   */
  bindEvents() {
    if (!this.container) return;

    // Menu item click
    $(this.container).off('click', '.btn').on('click', '.btn', this.handleMenuItemClick);
  }

  /**
   * Handle menu item click
   */
  handleMenuItemClick(e) {
    const $this = $(e.currentTarget);
    const menuItemId = $this.data('menu-item-id');

    // Update state
    _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].commit('lastMenuItemOpen', {
      id: menuItemId,
      menu_id: null
    });

    // Re-render to update selected state
    this.renderMenu();

    // Use PJAX navigation for pjax-enabled links
    if ($this.hasClass('pjax')) {
      e.preventDefault();
      $(document).trigger('pjax:load', {
        url: $this.attr('href')
      });
    }
  }
}
/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = (QuickMenu);

/***/ },

/***/ "./src/components/SideMenu.js"
/*!************************************!*\
  !*** ./src/components/SideMenu.js ***!
  \************************************/
(__unused_webpack_module, __webpack_exports__, __webpack_require__) {

"use strict";
__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony import */ var _StateManager_js__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! ../StateManager.js */ "./src/StateManager.js");
/* harmony import */ var _UIHelpers_js__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! ../UIHelpers.js */ "./src/UIHelpers.js");
/**
 * SideMenu - Side menu component (vanilla JS)
 * Replaces _sidemenu.vue and _submenu.vue
 */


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
    const sidemenus = _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].get('sidemenus') || [];

    // Sort menus by ordering
    const sortedMenus = LS.ld.orderBy(sidemenus, function (a) {
      return parseInt(a.ordering || 999999);
    }, ['asc']);
    let html = '<div class="ls-flex-column menu-pane overflow-enabled ls-space all-0 py-4 bg-white">';
    if (this.isLoading) {
      html += _UIHelpers_js__WEBPACK_IMPORTED_MODULE_1__["default"].createLoaderWidget('sidemenuLoaderWidget', '');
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
    _UIHelpers_js__WEBPACK_IMPORTED_MODULE_1__["default"].redoTooltips();
  }

  /**
   * Render a submenu
   * @param {Object} menu
   * @returns {string}
   */
  renderSubmenu(menu) {
    if (!menu || !menu.entries) return '';
    const sortedEntries = LS.ld.orderBy(menu.entries, function (a) {
      return parseInt(a.ordering || 999999);
    }, ['asc']);
    let html = '<ul class="list-group subpanel col-12 level-' + (menu.level || 0) + '">';
    sortedEntries.forEach(menuItem => {
      const linkClass = this.getLinkClass(menuItem);
      const href = menuItem.disabled ? '#' : menuItem.link;
      const target = menuItem.link_external === true ? '_blank' : '';
      const tooltip = menuItem.disabled ? menuItem.disabled_tooltip : _UIHelpers_js__WEBPACK_IMPORTED_MODULE_1__["default"].reConvertHTML(menuItem.menu_description);
      html += '<a href="' + _UIHelpers_js__WEBPACK_IMPORTED_MODULE_1__["default"].escapeHtml(href) + '"' + (target ? ' target="' + target + '"' : '') + ' id="sidemenu_' + _UIHelpers_js__WEBPACK_IMPORTED_MODULE_1__["default"].escapeHtml(menuItem.name) + '"' + ' class="list-group-item w-100 ' + linkClass + '"' + ' data-menu-item-id="' + _UIHelpers_js__WEBPACK_IMPORTED_MODULE_1__["default"].escapeHtml(menuItem.id) + '"' + ' data-menu-id="' + _UIHelpers_js__WEBPACK_IMPORTED_MODULE_1__["default"].escapeHtml(menuItem.menu_id) + '"' +
      // The entry has a visible label, so its description is a plain browser tooltip:
      // shown after a delay, never covering the neighbouring entries, and read by screen readers
      ' title="' + tooltip + '">';
      html += '<div class="d-flex ' + _UIHelpers_js__WEBPACK_IMPORTED_MODULE_1__["default"].escapeHtml(menuItem.menu_class || '') + '">';
      html += '<div class="ls-space padding all-0 me-auto wrapper">';
      html += _UIHelpers_js__WEBPACK_IMPORTED_MODULE_1__["default"].renderMenuIcon(menuItem.menu_icon_type, menuItem.menu_icon);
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
    classes += _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].get('lastMenuItemOpen') === menuItem.id ? 'selected ' : ' ';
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
    _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].commit('lastMenuItemOpen', {
      id: menuItemId,
      menu_id: menuId
    });

    // Re-render to update selected state
    this.renderMenu();

    // Use PJAX navigation for pjax-enabled links
    if ($this.hasClass('pjax')) {
      e.preventDefault();
      $(document).trigger('pjax:load', {
        url: $this.attr('href')
      });
    }
  }
}
/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = (SideMenu);

/***/ },

/***/ "./src/components/Sidebar.js"
/*!***********************************!*\
  !*** ./src/components/Sidebar.js ***!
  \***********************************/
(__unused_webpack_module, __webpack_exports__, __webpack_require__) {

"use strict";
__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony import */ var _StateManager_js__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! ../StateManager.js */ "./src/StateManager.js");
/* harmony import */ var _Actions_js__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! ../Actions.js */ "./src/Actions.js");
/* harmony import */ var _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__ = __webpack_require__(/*! ../UIHelpers.js */ "./src/UIHelpers.js");
/* harmony import */ var _SideMenu_js__WEBPACK_IMPORTED_MODULE_3__ = __webpack_require__(/*! ./SideMenu.js */ "./src/components/SideMenu.js");
/* harmony import */ var _QuickMenu_js__WEBPACK_IMPORTED_MODULE_4__ = __webpack_require__(/*! ./QuickMenu.js */ "./src/components/QuickMenu.js");
/* harmony import */ var _QuestionExplorer_js__WEBPACK_IMPORTED_MODULE_5__ = __webpack_require__(/*! ./QuestionExplorer.js */ "./src/components/QuestionExplorer.js");
/**
 * Sidebar - Main sidebar component (vanilla JS)
 * Replaces sidebar.vue
 */






class Sidebar {
  constructor() {
    this.container = null;
    this.sideBarWidth = '315';
    this.isMouseDown = false;
    this.smallScreenHidden = false;
    this.showLoader = false;
    this.loading = true;

    // Component instances
    this.sideMenu = new _SideMenu_js__WEBPACK_IMPORTED_MODULE_3__["default"]();
    this.quickMenu = new _QuickMenu_js__WEBPACK_IMPORTED_MODULE_4__["default"]();
    this.questionExplorer = new _QuestionExplorer_js__WEBPACK_IMPORTED_MODULE_5__["default"]();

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
      _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].commit('changeIsCollapsed', false);
    }

    // Set survey active state
    _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].commit('setSurveyActiveState', parseInt(window.SideMenuData.isActive) === 1);

    // Initialize sidebar width (always as a number)
    if (_StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].getComputed('isCollapsed')) {
      this.sideBarWidth = 98;
    } else {
      const savedWidth = _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].get('sidebarwidth');
      this.sideBarWidth = typeof savedWidth === 'string' ? parseInt(savedWidth) : savedWidth;
    }

    // Subscribe to state changes to keep sideBarWidth in sync
    _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].subscribe(this.handleStateChange);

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
    const sidemenus = _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].get('sidemenus');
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
    if (key === 'sidebarwidth' && !_StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].getComputed('isCollapsed')) {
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
        const savedWidth = _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].get('sidebarwidth');
        this.sideBarWidth = typeof savedWidth === 'string' ? parseInt(savedWidth) : savedWidth;
      }
      this.render();
    }
  }

  /**
   * Set base menu position
   */
  setBaseMenuPosition(entries, position) {
    const orderedEntries = LS.ld.orderBy(entries, function (a) {
      return parseInt(a.order || 999999);
    }, ['desc']);
    switch (position) {
      case 'side':
        _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].commit('updateSidemenus', orderedEntries);
        break;
      case 'collapsed':
        _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].commit('updateCollapsedmenus', orderedEntries);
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
    const width = _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].getComputed('isCollapsed') ? 98 : this.sideBarWidth;
    // Ensure we always return a number by parsing if needed
    return typeof width === 'string' ? parseInt(width) : width;
  }

  /**
   * Toggle collapse state
   */
  toggleCollapse() {
    const isCollapsed = _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].get('isCollapsed');
    _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].commit('changeIsCollapsed', !isCollapsed);
    if (_StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].getComputed('isCollapsed')) {
      this.sideBarWidth = 98;
    } else {
      const savedWidth = _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].get('sidebarwidth');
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
    _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].commit('changeCurrentTab', tab);
    const tabs = this.container.querySelectorAll('.sidebar-tab-link');
    if (tabs.length === 0) {
      this.render();
      return;
    }
    this.updateSidebarTabA11y();
    this.renderContent();
    if (options.focusTab !== false) {
      const tabSelector = tab === 'settings' ? '#adminsidepanel__sidebar--selectorSettingsButton' : '#adminsidepanel__sidebar--selectorStructureButton';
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
    if (_UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].useMobileView()) {
      _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].commit('changeIsCollapsed', false);
      this.smallScreenHidden = !this.smallScreenHidden;
      this.render();
      return;
    }
    this.isMouseDown = !_StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].getComputed('isCollapsed');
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
    if (_UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].useMobileView() || _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].getComputed('isCollapsed')) {
      return;
    }
    e.preventDefault();
    const isRTL = _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].getComputed('isRTL');
    const grow = e.key === 'ArrowRight' !== !!isRTL;
    const current = typeof this.sideBarWidth === 'string' ? parseInt(this.sideBarWidth) : this.sideBarWidth;
    if (!grow && current <= 250) {
      // Same as dragging the handle below the minimum width: collapse the side menu
      this.toggleCollapse();
      _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].commit('changeSidebarwidth', 340);
      // The handle is not available while collapsed: continue on the button that expands the side menu again
      $(this.container).find('.expand-sidebar-btn').trigger('focus');
      return;
    }
    // Same limits as dragging: half of the screen, and never wider than the window
    const maxWidth = this.getMaxSidebarWidth();
    // Dragging or a saved width can be above the keyboard maximum: growing then keeps the width
    // instead of jumping back to the maximum, shrinking still works in steps
    const newWidth = grow ? Math.max(current, Math.min(maxWidth, current + 20)) : Math.max(250, current - 20);
    if (newWidth === current) {
      return;
    }
    // handleStateChange stores the new width and applies it to the side menu
    _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].commit('changeSidebarwidth', newWidth);
    this.updateResizeHandleValue(newWidth);
  }

  /**
   * Handle mouse up for resize
   */
  handleMouseUp(e) {
    if (this.isMouseDown) {
      this.isMouseDown = false;
      const widthNum = typeof this.sideBarWidth === 'string' ? parseInt(this.sideBarWidth) : this.sideBarWidth;
      if (widthNum < 250 && !_StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].getComputed('isCollapsed')) {
        this.toggleCollapse();
        _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].commit('changeSidebarwidth', 340);
      } else {
        _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].commit('changeSidebarwidth', widthNum);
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
    const isRTL = _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].getComputed('isRTL');

    // Prevent emitting unwanted value on dragend
    if (e.screenX === 0 && e.screenY === 0) {
      return;
    }
    if (isRTL) {
      if (window.innerWidth - e.clientX > screen.width / 2) {
        _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].commit('maxSideBarWidth', true);
        return;
      }
      this.sideBarWidth = window.innerWidth - e.pageX - 8;
    } else {
      if (e.clientX > screen.width / 2) {
        _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].commit('maxSideBarWidth', true);
        return;
      }
      this.sideBarWidth = e.pageX - 4;
    }
    _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].commit('changeSidebarwidth', this.sideBarWidth);
    _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].commit('maxSideBarWidth', false);

    // Update sidebar width in real-time (sideBarWidth is a number, add px)
    $('#sidebar').css('width', this.sideBarWidth + 'px');
  }

  /**
   * Control active link highlighting
   */
  controlActiveLink() {
    const currentUrl = window.location.href;
    const sidemenus = _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].get('sidemenus') || [];
    const collapsedmenus = _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].get('collapsedmenus') || [];
    const questiongroups = _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].get('questiongroups') || [];

    // Check for corresponding menuItem
    let lastMenuItemObject = false;
    LS.ld.each(sidemenus, function (itm) {
      LS.ld.each(itm.entries, function (itmm) {
        if (LS.ld.endsWith(currentUrl, itmm.link)) {
          lastMenuItemObject = itmm;
        }
      });
    });

    // Check for quickmenu menuLinks
    let lastQuickMenuItemObject = false;
    LS.ld.each(collapsedmenus, function (itm) {
      LS.ld.each(itm.entries, function (itmm) {
        if (LS.ld.endsWith(currentUrl, itmm.link)) {
          lastQuickMenuItemObject = itmm;
        }
      });
    });

    // Check for corresponding question group object
    let lastQuestionGroupObject = false;
    LS.ld.each(questiongroups, function (itm) {
      const regTest = new RegExp('questionGroupsAdministration/view\\?surveyid=\\d*&gid=' + itm.gid + '|questionGroupsAdministration/edit\\?surveyid=\\d*&gid=' + itm.gid + '|questionGroupsAdministration/view/surveyid/\\d*/gid/' + itm.gid + '|questionGroupsAdministration/edit/surveyid/\\d*/gid/' + itm.gid);
      if (regTest.test(currentUrl) || LS.ld.endsWith(currentUrl, itm.link)) {
        lastQuestionGroupObject = itm;
        return false;
      }
    });
    let lastQuestionObject = false;
    LS.ld.each(questiongroups, function (itm) {
      LS.ld.each(itm.questions, function (itmm) {
        const regTest = new RegExp('questionAdministration/edit\\?questionId=' + itmm.qid + '(?![0-9])' + '|questionAdministration/view\\?surveyid=\\d*&gid=\\d*&qid=' + itmm.qid + '(?![0-9])' + '|questionAdministration/edit/questionId/' + itmm.qid + '(?![0-9])' + '|questionAdministration/view/surveyid/\\d*/gid/\\d*/qid/' + itmm.qid + '(?![0-9])');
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
    _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].commit('closeAllMenus');
    if (lastMenuItemObject !== false && !_StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].getComputed('isCollapsed')) {
      _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].commit('lastMenuItemOpen', lastMenuItemObject);
    }
    if (lastQuickMenuItemObject !== false && _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].getComputed('isCollapsed')) {
      _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].commit('lastMenuItemOpen', lastQuickMenuItemObject);
    }
    if (lastQuestionGroupObject !== false) {
      _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].commit('lastQuestionGroupOpen', lastQuestionGroupObject);
      _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].commit('addToQuestionGroupOpenArray', lastQuestionGroupObject);
    }
    if (lastQuestionObject !== false) {
      _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].commit('lastQuestionOpen', lastQuestionObject);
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
    const questiongroups = _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].get('questiongroups');
    const surveyid = _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].get('surveyid');
    return _Actions_js__WEBPACK_IMPORTED_MODULE_1__["default"].updateQuestionGroupOrder(questiongroups, surveyid).then(() => {
      return _Actions_js__WEBPACK_IMPORTED_MODULE_1__["default"].getQuestions();
    }).then(() => {
      this.showLoader = false;
      this.render();
    }).catch(error => {
      console.ls.error('questiongroups updating error!', error);
      return _Actions_js__WEBPACK_IMPORTED_MODULE_1__["default"].getQuestions().catch(retryError => {
        console.ls.error('questiongroups retry error!', retryError);
      }).finally(() => {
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
    Promise.all([_Actions_js__WEBPACK_IMPORTED_MODULE_1__["default"].getQuestions(), _Actions_js__WEBPACK_IMPORTED_MODULE_1__["default"].collectMenus()]).then(() => {
      _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].commit('newToggleKey');
      this.controlActiveLink();
      this.renderContent();
    }).catch(error => {
      console.ls.error(error);
    });
  }

  /**
   * Handle vue-redraw event
   */
  handleVueRedraw() {
    Promise.all([_Actions_js__WEBPACK_IMPORTED_MODULE_1__["default"].getQuestions(), _Actions_js__WEBPACK_IMPORTED_MODULE_1__["default"].collectMenus()]).then(() => {
      this.controlActiveLink();
      this.renderContent();
    }).catch(error => {
      console.ls.error(error);
    });
  }

  /**
   * Handle pjax:send event
   */
  handlePjaxSend() {
    if (_UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].useMobileView() && this.smallScreenHidden) {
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
      promises.push(_Actions_js__WEBPACK_IMPORTED_MODULE_1__["default"].getQuestions());
    }
    if (payload && payload.collectMenus) {
      promises.push(_Actions_js__WEBPACK_IMPORTED_MODULE_1__["default"].collectMenus());
    }
    if (payload && payload.activeMenuIndex) {
      this.controlActiveLink();
    }
    Promise.all(promises).catch(errors => {
      console.ls.error(errors);
    }).finally(() => {
      this.loading = false;
      this.renderContent();
    });
  }

  /**
   * Render the sidebar HTML
   */
  render() {
    if (!this.container) return;
    const isCollapsed = _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].getComputed('isCollapsed');
    const currentTab = _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].get('currentTab');
    const isRTL = _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].getComputed('isRTL');
    const currentSidebarWidth = this.getSideBarWidth();
    let classes = 'd-flex col-lg-4 ls-ba position-relative transition-animate-width';
    if (this.smallScreenHidden) {
      classes += ' toggled';
    }
    const showMainContent = _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].useMobileView() && this.smallScreenHidden || !_UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].useMobileView();
    const showPlaceholder = _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].useMobileView() && this.smallScreenHidden;
    const showResizeOverlay = this.isMouseDown;
    let html = '<div id="sidebar" class="' + classes + '" style="width: ' + currentSidebarWidth + 'px; display: flex;">';
    if (showMainContent) {
      // Loader overlay
      if (this.showLoader) {
        html += '<div class="sidebar_loader" style="width: ' + this.getSideBarWidth() + 'px; height: ' + $('#sidebar').height() + 'px;">' + '<div class="ls-flex ls-flex-column fill align-content-center align-items-center">' + '<i class="ri-loader-2-fill remix-2x remix-spin"></i>' + '</div>' + '</div>';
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
      if (_UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].useMobileView() && !this.smallScreenHidden || !_UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].useMobileView()) {
        html += '<div class="resize-handle ls-flex-column">';
        if (!isCollapsed) {
          // Window splitter pattern: a focusable separator, so screen readers pass the arrow keys on and announce the width
          html += '<div class="btn resize-btn" role="separator" tabindex="0" aria-orientation="vertical" aria-controls="sidebar"' + Object.entries(this.getResizeHandleValues(currentSidebarWidth)).map(([name, value]) => ' ' + name + '="' + value + '"').join('') + ' aria-label="' + _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].escapeHtml(_UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].translate('resizeSidebar')) + '">' + '<svg aria-hidden="true" focusable="false" width="9" height="14" viewBox="0 0 9 14" fill="none" xmlns="http://www.w3.org/2000/svg">' + '<path fill-rule="evenodd" clip-rule="evenodd" d="M0.4646 0.125H3.24762V2.625H0.4646V0.125ZM6.03064 0.125H8.81366V2.625H6.03064V0.125ZM0.4646 5.75H3.24762V8.25H0.4646V5.75ZM6.03064 5.75H8.81366V8.25H6.03064V5.75ZM0.4646 11.375H3.24762V13.875H0.4646V11.375ZM6.03064 11.375H8.81366V13.875H6.03064V11.375Z" fill="currentColor"/>' + '</svg>' + '</div>';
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
    const currentTab = _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].get('currentTab');
    const isCollapsed = _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].getComputed('isCollapsed');
    const tabs = this.container.querySelectorAll('.sidebar-tab-link');
    tabs.forEach(tab => {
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
      html += '<div class="ls-flex-item grow-10 col-12">' + '<ul class="nav nav-tabs" id="adminsidepanel-sidebar-tablist" role="tablist">' + '<li class="nav-item" role="presentation">' + '<a id="adminsidepanel__sidebar--selectorSettingsButton" class="nav-link sidebar-tab-link' + (settingsSelected ? ' active' : '') + '" href="#settings" data-tab="settings" role="tab" aria-controls="sidemenu-container" aria-selected="' + (settingsSelected ? 'true' : 'false') + '" tabindex="' + (settingsSelected ? '0' : '-1') + '">' + _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].translate('settings') + '</a>' + '</li>' + '<li class="nav-item" role="presentation">' + '<a id="adminsidepanel__sidebar--selectorStructureButton" class="nav-link sidebar-tab-link' + (structureSelected ? ' active' : '') + '" href="#structure" data-tab="questiontree" role="tab" aria-controls="questionexplorer-container" aria-selected="' + (structureSelected ? 'true' : 'false') + '" tabindex="' + (structureSelected ? '0' : '-1') + '">' + _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].translate('structure') + '</a>' + '</li>' + '</ul>' + '</div>';
    } else {
      const arrowClass = isRTL ? 'ri-arrow-left-s-line' : 'ri-arrow-right-s-line';
      html += '<button type="button" class="btn btn-outline-secondary ls-space padding left-15 right-15 expand-sidebar-btn" aria-label="' + _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].escapeHtml(_UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].translate('expandSidebar')) + '">' + '<i class="' + arrowClass + '" aria-hidden="true"></i>' + '</button>';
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
    _UIHelpers_js__WEBPACK_IMPORTED_MODULE_2__["default"].redoTooltips();
  }

  /**
   * Bind internal events after render
   */
  bindInternalEvents() {
    // Tab switching
    $(this.container).off('click', '.sidebar-tab-link').on('click', '.sidebar-tab-link', e => {
      e.preventDefault();
      const tab = $(e.currentTarget).data('tab');
      this.changeCurrentTab(tab, {
        focusTab: true
      });
    });
    $(this.container).off('keydown', '.sidebar-tab-link').on('keydown', '.sidebar-tab-link', e => {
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
        this.changeCurrentTab($tabs.eq(nextIndex).data('tab'), {
          focusTab: true
        });
      }
    });

    // Expand button (collapsed state)
    $(this.container).off('click', '.expand-sidebar-btn').on('click', '.expand-sidebar-btn', e => {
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
      promises.push(_Actions_js__WEBPACK_IMPORTED_MODULE_1__["default"].getQuestions());
    }
    if (options.collectMenus) {
      promises.push(_Actions_js__WEBPACK_IMPORTED_MODULE_1__["default"].collectMenus());
    }
    Promise.all(promises).then(() => {
      if (options.activeMenuIndex) {
        this.controlActiveLink();
      }
    }).catch(error => {
      console.ls.error(error);
    }).finally(() => {
      this.loading = false;
      this.renderContent();
    });
  }
}
/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = (Sidebar);

/***/ },

/***/ "./src/stateConfig.js"
/*!****************************!*\
  !*** ./src/stateConfig.js ***!
  \****************************/
(__unused_webpack_module, __webpack_exports__, __webpack_require__) {

"use strict";
__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   createDefaultState: () => (/* binding */ createDefaultState),
/* harmony export */   createGetters: () => (/* binding */ createGetters),
/* harmony export */   createMutations: () => (/* binding */ createMutations)
/* harmony export */ });
/**
 * State configuration for adminsidepanel
 * Defines default state, mutations, and getters
 */

/**
 * Create default state
 * @param {string|number} userid
 * @param {string|number} surveyid
 * @returns {Object}
 */
function createDefaultState(userid, surveyid) {
  // Calculate default sidebar width
  const container = $('#vue-apps-main-container');
  const containerWidth = container.length ? container.width() : 1200;
  let sidebarWidth = containerWidth * 0.33;
  if (containerWidth > 1400) {
    sidebarWidth = containerWidth * 0.25;
  }
  return {
    surveyid: surveyid,
    language: '',
    maxHeight: 0,
    inSurveyViewHeight: 1000,
    sideBodyHeight: '100%',
    currentUser: userid,
    currentTab: 'settings',
    sidebarwidth: sidebarWidth,
    maximalSidebar: false,
    isCollapsed: false,
    pjax: null,
    pjaxLoading: false,
    lastMenuOpen: false,
    lastMenuItemOpen: false,
    lastQuestionOpen: false,
    lastQuestionGroupOpen: false,
    questionGroupOpenArray: [],
    questiongroups: [],
    collapsedmenus: null,
    sidemenus: null,
    topmenus: null,
    bottommenus: null,
    surveyActiveState: false,
    toggleKey: Math.floor(Math.random() * 10000) + '--key',
    allowOrganizer: true
  };
}

/**
 * Create mutations for StateManager
 * @param {Object} StateManager - StateManager instance
 * @returns {Object}
 */
function createMutations(StateManager) {
  return {
    updateSurveyId: function (newSurveyId) {
      StateManager.set('surveyid', newSurveyId);
    },
    changeLanguage: function (language) {
      StateManager.set('language', language);
    },
    changeCurrentTab: function (value) {
      StateManager.set('currentTab', value);
    },
    changeSidebarwidth: function (value) {
      StateManager.set('sidebarwidth', value);
    },
    maxSideBarWidth: function (value) {
      StateManager.set('maximalSidebar', value);
    },
    changeIsCollapsed: function (value) {
      StateManager.set('isCollapsed', value);
      $(document).trigger('vue-sidemenu-update-link');
    },
    changeMaxHeight: function (newHeight) {
      StateManager.set('maxHeight', newHeight);
    },
    changeInSurveyViewHeight: function (newHeight) {
      StateManager.set('inSurveyViewHeight', newHeight);
    },
    changeSideBodyHeight: function (newHeight) {
      StateManager.set('sideBodyHeight', newHeight ? newHeight + 'px' : '100%');
    },
    changeCurrentUser: function (newUser) {
      StateManager.set('currentUser', newUser);
    },
    closeAllMenus: function () {
      StateManager.set('lastMenuOpen', false);
      StateManager.set('lastMenuItemOpen', false);
      StateManager.set('lastQuestionGroupOpen', false);
      StateManager.set('lastQuestionOpen', false);
    },
    lastMenuItemOpen: function (menuItem) {
      StateManager.set('lastMenuOpen', menuItem.menu_id);
      StateManager.set('lastMenuItemOpen', menuItem.id);
      StateManager.set('lastQuestionGroupOpen', false);
      StateManager.set('lastQuestionOpen', false);
    },
    lastMenuOpen: function (menuObject) {
      StateManager.set('lastMenuOpen', menuObject.id);
      StateManager.set('lastQuestionOpen', false);
      StateManager.set('lastMenuItemOpen', false);
    },
    lastQuestionOpen: function (questionObject) {
      StateManager.set('lastQuestionGroupOpen', questionObject.gid);
      StateManager.set('lastQuestionOpen', questionObject.qid);
      StateManager.set('lastMenuItemOpen', false);
    },
    lastQuestionGroupOpen: function (questionGroupObject) {
      StateManager.set('lastQuestionGroupOpen', questionGroupObject.gid);
      StateManager.set('lastQuestionOpen', false);
    },
    questionGroupOpenArray: function (questionGroupOpenArray) {
      StateManager.set('questionGroupOpenArray', questionGroupOpenArray);
    },
    updateQuestiongroups: function (questiongroups) {
      StateManager.set('questiongroups', questiongroups);
    },
    addToQuestionGroupOpenArray: function (questiongroupToAdd) {
      const state = StateManager.get();
      const tmpArray = state.questionGroupOpenArray.slice();
      tmpArray.push(questiongroupToAdd.gid);
      StateManager.set('questionGroupOpenArray', tmpArray);
    },
    updateSidemenus: function (sidemenus) {
      StateManager.set('sidemenus', sidemenus);
    },
    updateCollapsedmenus: function (collapsedmenus) {
      StateManager.set('collapsedmenus', collapsedmenus);
    },
    updateTopmenus: function (topmenus) {
      StateManager.set('topmenus', topmenus);
    },
    updateBottommenus: function (bottommenus) {
      StateManager.set('bottommenus', bottommenus);
    },
    setSurveyActiveState: function (surveyState) {
      StateManager.set('surveyActiveState', !!surveyState);
    },
    newToggleKey: function () {
      StateManager.set('toggleKey', Math.floor(Math.random() * 10000) + '--key');
    },
    setAllowOrganizer: function (newVal) {
      StateManager.set('allowOrganizer', newVal);
    }
  };
}

/**
 * Create getters for StateManager
 * @param {Object} StateManager - StateManager instance
 * @returns {Object}
 */
function createGetters(StateManager) {
  return {
    substractContainer: function () {
      const state = StateManager.get();
      const container = $('#vue-apps-main-container');
      const containerWidth = Math.max(1, container.length ? container.width() : window.innerWidth);
      const sidebarwidth = parseInt(state.sidebarwidth) || 0;
      const bodyWidth = (1 - sidebarwidth / containerWidth) * 100;
      const collapsedBodyWidth = (1 - 98 / containerWidth) * 100;
      return Math.floor(state.isCollapsed ? collapsedBodyWidth : bodyWidth) + '%';
    },
    sideBarSize: function () {
      const state = StateManager.get();
      const container = $('#vue-apps-main-container');
      const containerWidth = Math.max(1, container.length ? container.width() : window.innerWidth);
      const sidebarwidth = parseInt(state.sidebarwidth) || 0;
      const sidebarWidth = sidebarwidth / containerWidth * 100;
      const collapsedSidebarWidth = 98 / containerWidth * 100;
      return Math.ceil(state.isCollapsed ? collapsedSidebarWidth : sidebarWidth) + '%';
    },
    isRTL: function () {
      return document.getElementsByTagName('html')[0].getAttribute('dir') === 'rtl';
    },
    isCollapsed: function () {
      if (window.innerWidth < 768) {
        return false;
      }
      const state = StateManager.get();
      return state.isCollapsed;
    }
  };
}

/***/ }

/******/ 	});
/************************************************************************/
/******/ 	// The module cache
/******/ 	const __webpack_module_cache__ = {};
/******/ 	
/******/ 	// The require function
/******/ 	function __webpack_require__(moduleId) {
/******/ 		// Check if module is in cache
/******/ 		const cachedModule = __webpack_module_cache__[moduleId];
/******/ 		if (cachedModule !== undefined) {
/******/ 			return cachedModule.exports;
/******/ 		}
/******/ 		// Create a new module (and put it into the cache)
/******/ 		const module = __webpack_module_cache__[moduleId] = {
/******/ 			// no module.id needed
/******/ 			// no module.loaded needed
/******/ 			exports: {}
/******/ 		};
/******/ 	
/******/ 		// Execute the module function
/******/ 		if (!(moduleId in __webpack_modules__)) {
/******/ 			delete __webpack_module_cache__[moduleId];
/******/ 			const e = new Error("Cannot find module '" + moduleId + "'");
/******/ 			e.code = 'MODULE_NOT_FOUND';
/******/ 			throw e;
/******/ 		}
/******/ 		__webpack_modules__[moduleId](module, module.exports, __webpack_require__);
/******/ 	
/******/ 		// Return the exports of the module
/******/ 		return module.exports;
/******/ 	}
/******/ 	
/************************************************************************/
/******/ 	/* webpack/runtime/define property getters */
/******/ 	// define getter/value functions for harmony exports
/******/ 	__webpack_require__.d = (exports, definition) => {
/******/ 		for(var key in definition) {
/******/ 			if(__webpack_require__.o(definition, key) && !__webpack_require__.o(exports, key)) {
/******/ 				Object.defineProperty(exports, key, { enumerable: true, get: definition[key] });
/******/ 			}
/******/ 		}
/******/ 	};
/******/ 	
/******/ 	/* webpack/runtime/hasOwnProperty shorthand */
/******/ 	__webpack_require__.o = (obj, prop) => (Object.prototype.hasOwnProperty.call(obj, prop));
/******/ 	
/******/ 	/* webpack/runtime/make namespace object */
/******/ 	// define __esModule on exports
/******/ 	__webpack_require__.r = (exports) => {
/******/ 		Object.defineProperty(exports, Symbol.toStringTag, { value: 'Module' });
/******/ 		Object.defineProperty(exports, '__esModule', { value: true });
/******/ 	};
/******/ 	
/************************************************************************/
let __webpack_exports__ = {};
// This entry needs to be wrapped in an IIFE because it needs to be isolated against other entry modules.
(() => {
/*!*******************************!*\
  !*** ./lib/surveysettings.js ***!
  \*******************************/
$('#copysurveyform').submit(copysurvey);
function setAdministratorFieldsVisibility(form) {
  var option = form.find("[name=administrator]:checked").val();
  var fieldsContainer = $("#conditional-administrator-fields");
  if (option == "custom") {
    fieldsContainer.show(200);
  } else {
    fieldsContainer.hide(200);
  }
}
$(document).on('click', '[data-copy] :submit', function () {
  $('form :input[value=\'' + $(this).val() + '\']').click();
});
// $(document).on('submit',"#addnewsurvey",function(){
//     $('#addnewsurvey').attr('action',$('#addnewsurvey').attr('action')+location.hash);// Maybe validate before ?
// });
$(document).on('ready  pjax:scriptcomplete', function () {
  $('#template').on('change keyup', function (event) {
    console.ls.log('TEMPLATECHANGE', event);
    templatechange($(this));
  });
  $('[data-copy]').each(function () {
    $(this).html($('#' + $(this).data('copy')).html());
  });
  var jsonUrl = jsonUrl || null;
  $('#tabs').on('tabsactivate', function (event, ui) {
    if (ui.newTab.index() > 4)
      // Hide on import and copy tab, otherwise show
      {
        $('#btnSave').hide();
      } else {
      $('#btnSave').show();
    }
  });

  // If on "Create survey" form
  if ($('#addnewsurvey')) {
    var form = $('#addnewsurvey');

    // Set initial visibility
    setAdministratorFieldsVisibility(form);

    // Update visibility when 'administrator' option changes
    form.find("[name=administrator]").on('change', function () {
      setAdministratorFieldsVisibility(form);
    });
  }
});
function templatechange($element) {
  $('#preview-image-container').html('<div style="height:200px;" class="ls-flex ls-flex-column align-content-center align-items-center"><i class="ri-loader-2-fill remix-spin remix-3x"></i></div>');
  let templateName = $element.val();
  if (templateName === 'inherit') {
    templateName = $element.data('inherit-template-name');
  }
  $.ajax({
    url: $element.data('updateurl'),
    data: {
      templatename: templateName
    },
    method: 'POST',
    dataType: 'json',
    success: function (data) {
      $('#preview-image-container').html(data.image);
    },
    error: console.ls.error
  });
}
function copysurvey() {
  let sMessage = '';
  if ($('#copysurveylist').val() == '') {
    sMessage = sMessage + sSelectASurveyMessage;
  }
  if ($('#copysurveyname').val() == '') {
    sMessage = sMessage + '\n\r' + sSelectASurveyName;
  }
  if (sMessage != '') {
    alert(sMessage);
    return false;
  }
}
function in_array(needle, haystack, argStrict) {
  var key = '',
    strict = !!argStrict;
  if (strict) {
    for (key in haystack) {
      if (haystack[key] === needle) {
        return true;
      }
    }
  } else {
    for (key in haystack) {
      if (haystack[key] == needle) {
        return true;
      }
    }
  }
  return false;
}

/**
 * Generate a GUID-like identifier string.
 * @returns {string} A lowercase hexadecimal identifier in the form `xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx` (groups of 8-4-4-4-12 hex digits).
 */
function guidGenerator() {
  var S4 = function () {
    return ((1 + Math.random()) * 0x10000 | 0).toString(16).substring(1);
  };
  return S4() + S4() + '-' + S4() + '-' + S4() + '-' + S4() + '-' + S4() + S4() + S4();
}
$(document).on('change', '#importsurvey #surveysgroup', function () {
  if ($(this).val() == 'from_survey') {
    $('#survey_group_import_warning').removeClass('d-none');
  } else {
    $('#survey_group_import_warning').addClass('d-none');
  }
});
})();

// This entry needs to be wrapped in an IIFE because it needs to be in strict mode.
(() => {
"use strict";
let __webpack_exports__ = {};
/*!***********************************!*\
  !*** ./src/adminsidepanelmain.js ***!
  \***********************************/
__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony import */ var _StateManager_js__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! ./StateManager.js */ "./src/StateManager.js");
/* harmony import */ var _stateConfig_js__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! ./stateConfig.js */ "./src/stateConfig.js");
/* harmony import */ var _Actions_js__WEBPACK_IMPORTED_MODULE_2__ = __webpack_require__(/*! ./Actions.js */ "./src/Actions.js");
/* harmony import */ var _components_Sidebar_js__WEBPACK_IMPORTED_MODULE_3__ = __webpack_require__(/*! ./components/Sidebar.js */ "./src/components/Sidebar.js");
/**
 * AdminSidePanel - Main entry point (vanilla JS)
 * Replaces Vue-based adminsidepanelmain.js
 */





/**
 * Main AdminSidePanel factory function
 * @param {string|number} userid
 * @param {string|number} surveyid
 * @returns {Function}
 */
const Lsadminsidepanel = function (userid, surveyid) {
  'use strict';

  const panelNameSpace = {};

  /**
   * Apply survey ID to state
   */
  function applySurveyId() {
    if (surveyid !== 0 && surveyid !== '0' && surveyid !== 'newSurvey') {
      _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].commit('updateSurveyId', surveyid);
    }
  }

  /**
   * Control window size and adjust layout
   */
  function controlWindowSize() {
    const adminmenuHeight = $('body').find('nav').first().height() || 0;
    const footerHeight = $('body').find('footer').last().height() || 0;
    const menuHeight = $('.menubar').outerHeight() || 0;
    const inSurveyOffset = adminmenuHeight + footerHeight + menuHeight + 25;
    const windowHeight = window.innerHeight;
    const inSurveyViewHeight = windowHeight - inSurveyOffset;
    const sidebarWidth = $('#sidebar').width() || 0;
    const containerWidth = $('#vue-apps-main-container').width() || 1;
    const bodyWidth = (1 - parseInt(sidebarWidth) / containerWidth) * 100;
    const collapsedBodyWidth = (1 - parseInt('98px') / containerWidth) * 100;
    const inSurveyViewWidth = Math.floor($('#sidebar').data('collapsed') ? bodyWidth : collapsedBodyWidth) + '%';
    panelNameSpace.surveyViewHeight = inSurveyViewHeight;
    panelNameSpace.surveyViewWidth = inSurveyViewWidth;
    $('#fullbody-container').css({
      'max-width': inSurveyViewWidth,
      'overflow-x': 'auto'
    });
  }

  /**
   * Create the side menu
   */
  function createSideMenu() {
    const containerEl = document.getElementById('vue-sidebar-container');
    if (!containerEl) return null;

    // Initialize state manager with unified API
    _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].init({
      storagePrefix: 'limesurveyadminsidepanel',
      userid: userid,
      surveyid: surveyid,
      defaultState: (0,_stateConfig_js__WEBPACK_IMPORTED_MODULE_1__.createDefaultState)(userid, surveyid),
      mutations: (0,_stateConfig_js__WEBPACK_IMPORTED_MODULE_1__.createMutations)(_StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"]),
      getters: (0,_stateConfig_js__WEBPACK_IMPORTED_MODULE_1__.createGetters)(_StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"]),
      persistKeys: ['currentTab', 'isCollapsed', 'sidebarwidth', 'questionGroupOpenArray', 'lastMenuOpen', 'lastMenuItemOpen', 'lastQuestionOpen', 'lastQuestionGroupOpen', 'allowOrganizer']
    });

    // Apply survey ID
    applySurveyId();

    // Set max height
    const maxHeight = $('#in_survey_common').height() - 35 || 400;
    _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].commit('changeMaxHeight', maxHeight);

    // Set allow organizer - default to unlocked (1) unless explicitly locked
    if (window.SideMenuData && window.SideMenuData.allowOrganizer !== undefined) {
      // Only lock if explicitly set to 0, otherwise keep unlocked
      _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].commit('setAllowOrganizer', window.SideMenuData.allowOrganizer === 0 ? 0 : 1);
    } else {
      // No server value, default to unlocked
      _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].commit('setAllowOrganizer', 1);
    }

    // Initialize sidebar component (now as a class)
    const sidebar = new _components_Sidebar_js__WEBPACK_IMPORTED_MODULE_3__["default"]();
    sidebar.init(containerEl);

    // Bind Vue-style events
    $(document).on('vue-redraw', function () {
      _StateManager_js__WEBPACK_IMPORTED_MODULE_0__["default"].commit('newToggleKey');
    });
    $(document).trigger('vue-reload-remote');
    return sidebar;
  }

  /**
   * Apply Pjax methods for AJAX navigation
   */
  function applyPjaxMethods() {
    panelNameSpace.reloadcounter = 5;
    $(document).off('pjax:send.panelloading').on('pjax:send.panelloading', function () {
      // Dispose Bootstrap tooltips and popovers before PJAX replaces the DOM
      document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function (el) {
        var instance = bootstrap.Tooltip.getInstance(el);
        if (instance) {
          try {
            instance.dispose();
          } catch (e) {}
        }
      });
      document.querySelectorAll('[data-bs-toggle="popover"]').forEach(function (el) {
        var instance = bootstrap.Popover.getInstance(el);
        if (instance) {
          try {
            instance.dispose();
          } catch (e) {}
        }
      });
      // Remove any orphaned tooltip/popover popups
      document.querySelectorAll('.tooltip.show, .popover.show').forEach(function (el) {
        el.remove();
      });
      $('<div id="pjaxClickInhibitor"></div>').appendTo('body');
      $('.ui-dialog.ui-corner-all.ui-widget.ui-widget-content.ui-front.ui-draggable.ui-resizable').remove();
      $('#pjax-file-load-container').find('div').css({
        width: '20%',
        display: 'block'
      });
      LS.adminsidepanel.reloadcounter--;
    });
    $(document).off('pjax:error.panelloading').on('pjax:error.panelloading', function (event) {
      if (console.ls && console.ls.log) {
        console.ls.log(event);
      }
    });
    $(document).off('pjax:complete.panelloading').on('pjax:complete.panelloading', function () {
      if (LS.adminsidepanel.reloadcounter === 0) {
        location.reload();
      }
    });
    $(document).off('pjax:scriptcomplete.panelloading').on('pjax:scriptcomplete.panelloading', function () {
      $('#pjax-file-load-container').find('div').css('width', '100%');
      $('#pjaxClickInhibitor').fadeOut(400, function () {
        $(this).remove();
      });
      $(document).trigger('vue-resize-height');
      $(document).trigger('vue-reload-remote');
      setTimeout(function () {
        $('#pjax-file-load-container').find('div').css({
          width: '0%',
          display: 'none'
        });
      }, 2200);
    });
  }

  /**
   * Create panel appliance
   */
  function createPanelAppliance() {
    // Initialize singleton Pjax
    if (window.singletonPjax) {
      window.singletonPjax();
    }

    // Create side menu
    if (document.getElementById('vue-sidebar-container')) {
      panelNameSpace.sidemenu = createSideMenu();
    }

    // Pagination click handler
    $(document).on('click', 'ul.pagination>li>a', function () {
      $(document).trigger('pjax:refresh');
    });

    // Window resize handling
    controlWindowSize();
    window.addEventListener('resize', LS.ld.debounce(controlWindowSize, 300));
    $(document).on('vue-resize-height', LS.ld.debounce(controlWindowSize, 300));

    // Apply Pjax methods
    applyPjaxMethods();
  }

  // Add to LS admin namespace
  if (LS && LS.adminCore && LS.adminCore.addToNamespace) {
    LS.adminCore.addToNamespace(panelNameSpace, 'adminsidepanel');
  }
  return createPanelAppliance;
};

// Document ready handler
$(document).ready(function () {
  let surveyid = 'newSurvey';
  if (window.LS !== undefined) {
    surveyid = window.LS.parameters.$GET.surveyid || window.LS.parameters.keyValuePairs.surveyid;
  }
  if (window.SideMenuData) {
    surveyid = window.SideMenuData.surveyid;
  }
  const userid = window.LS && window.LS.globalUserId ? window.LS.globalUserId : null;
  window.adminsidepanel = window.adminsidepanel || Lsadminsidepanel(userid, surveyid);
  window.adminsidepanel();
});
/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = (Lsadminsidepanel);
})();

// This entry needs to be wrapped in an IIFE because it needs to be in strict mode.
(() => {
"use strict";
/*!**************************************!*\
  !*** ./scss/adminsidepanelmain.scss ***!
  \**************************************/
__webpack_require__.r(__webpack_exports__);
// extracted by mini-css-extract-plugin

})();

/******/ })()
;
//# sourceMappingURL=adminsidepanel.js.map