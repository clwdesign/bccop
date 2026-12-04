/**
 * @file
 * Counts submit listeners added to the document, for Webform Autosave tests.
 */

(() => {
  window.webformautosaveTestSubmitListeners = 0;
  const { addEventListener } = document;
  document.addEventListener = function countListeners(type, ...args) {
    if (type === 'submit') {
      window.webformautosaveTestSubmitListeners += 1;
    }
    return addEventListener.call(this, type, ...args);
  };
})();
