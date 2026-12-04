/**
 * @file
 * Webform Autosave behaviors.
 */

// eslint-disable-next-line func-names
(function ($, Drupal, drupalSettings) {
  // Set our primary store.
  const store = {
    csrfToken: null,
    activeClass: 'active',
    focusedElement: null,
    webform: null,
    submit: null,
    // The handle of the scheduled autosave, if any.
    timer: null,
    // The delay used for the scheduled autosave.
    autosaveTime: null,
    // The autosave trigger element of the request in flight, if any.
    saving: null,
    // Whether the form changed while an autosave was in flight.
    dirty: false,
    // A submit that was held back while an autosave was in flight.
    deferredSubmit: null,
    // Whether the form is being submitted normally.
    submitting: false,
    ...drupalSettings.webformautosave,
  };

  const submitSelector =
    'input[type="submit"], input[type="image"], button[type="submit"], button:not([type])';

  /**
   * Checks if a Drupal Ajax request is in progress.
   *
   * @param {Function} callback
   *   Receives each Ajax element and returns true if it should be considered.
   *
   * @return {Boolean}
   *   True if a matching Ajax request is in progress.
   */
  function ajaxInProgress(callback) {
    return Drupal.ajax.instances.some(
      (instance) =>
        instance &&
        instance.ajaxing &&
        instance.element &&
        callback(instance.element),
    );
  }

  /**
   * Cancels the scheduled autosave, if any.
   */
  function cancelAutosave() {
    if (store.timer) {
      clearTimeout(store.timer);
      store.timer = null;
      $(store.submit).removeClass(store.activeClass);
    }
  }

  /**
   * Submits a draft using the hidden autosave trigger.
   */
  function triggerAutosave() {
    store.timer = null;
    store.submit = $(store.webform).find('[data-autosave-trigger="submit"]');
    const trigger = $(store.submit).get(0);
    // Don't save once the form is being submitted.
    if (!trigger || store.submitting) {
      $(store.submit).removeClass(store.activeClass);
      return;
    }
    // Wait for any other Ajax request on the form, so the draft is not saved
    // alongside it.
    if (ajaxInProgress((element) => element.form === trigger.form)) {
      store.timer = setTimeout(triggerAutosave, store.autosaveTime);
      return;
    }
    // Submit our draft.
    store.saving = trigger;
    store.dirty = false;
    $(store.submit).click();
    // The request may not have started, e.g. if it was cancelled before
    // serializing the form.
    if (!ajaxInProgress((element) => element === trigger)) {
      store.saving = null;
      $(store.submit).removeClass(store.activeClass);
    }
    // Ensure our focus doesn't change.
    $(store.focusedElement).focus();
  }

  /**
   * Schedules an autosave of the form.
   */
  function scheduleAutosave() {
    const webformId = store.webform.data('webform-id');
    const formStore = store.forms[webformId];
    store.submit = $(store.webform).find('[data-autosave-trigger="submit"]');
    // Fire off the draft submission.
    if (formStore) {
      // Prevent propagation by adding the active class.
      $(store.submit).addClass(store.activeClass);
      // Submit our draft after the timeout.
      store.autosaveTime = formStore.autosaveTime;
      store.timer = setTimeout(triggerAutosave, store.autosaveTime);
    }
  }

  /**
   * The handler that triggers after ajax is complete.
   *
   * @return {boolean|undefined}
   *   True if the completed request was not the autosave, otherwise nothing.
   */
  function ajaxCompleteHandler() {
    // Get outta here if our autosave is not what completed or failed.
    if (
      !store.saving ||
      ajaxInProgress((element) => element === store.saving)
    ) {
      return true;
    }
    store.saving = null;
    // Remove the active class.
    $(store.submit).removeClass(store.activeClass);
    // Continue a submit that was held back while the autosave was running.
    if (store.deferredSubmit) {
      const submitter = store.deferredSubmit;
      store.deferredSubmit = null;
      store.dirty = false;
      if (submitter.tagName === 'FORM') {
        submitter.requestSubmit();
      } else {
        submitter.click();
      }
      return;
    }
    // Save again if the form changed while the autosave was running.
    if (store.dirty) {
      store.dirty = false;
      scheduleAutosave();
    }
    // Ensure our focus doesn't change.
    $(store.focusedElement).focus();
  }

  /**
   * Holds back submits of the form while an autosave is in flight.
   *
   * Bound in the capture phase, so it runs before any other click or submit
   * handlers, including Drupal Ajax.
   *
   * @param {Event} event
   *   The click or submit event.
   */
  function submitHandler(event) {
    const submitter =
      event.type === 'click'
        ? event.target.closest(submitSelector)
        : event.submitter || event.currentTarget;
    if (
      !submitter ||
      (submitter.matches && submitter.matches('[data-autosave-trigger]'))
    ) {
      return;
    }
    // A scheduled autosave is left alone, since the click may not save the
    // form. It is cancelled once a submit actually goes out.
    if (store.saving) {
      event.preventDefault();
      event.stopImmediatePropagation();
      store.deferredSubmit = submitter;
    }
  }

  /**
   * The handler bound to inputs on the form.
   *
   * @return {boolean|undefined}
   *   True if an autosave is already pending, otherwise nothing.
   */
  function inputHandler() {
    store.submit = $(store.webform).find('[data-autosave-trigger="submit"]');
    // Get out of here if the form is being submitted.
    if (store.submitting) {
      return true;
    }
    // Get out of here if the submit is already happening, but save again
    // once it finishes.
    if ($(store.submit).hasClass(store.activeClass)) {
      if (store.saving) {
        store.dirty = true;
      }
      return true;
    }
    scheduleAutosave();
  }

  /**
   * Bind event handlers to input fields.
   *
   * @param {HTMLFormElement} form
   *   The form element.
   * @param {HTMLDocument | HTMLElement} context
   *   The current document.
   */
  function bindAutosaveHandlers(form, context) {
    store.webform = $('form.webform-submission-form');
    store.submit = $(form).find('[data-autosave-trigger="submit"]');

    // Hold back submits while an autosave is in flight.
    form.addEventListener('click', submitHandler, true);
    form.addEventListener('submit', submitHandler, true);

    // Add input, change and focus event listeners to each input.
    $(once('webformAutosaveBehaviorFiles', 'body', context))
      // Add an input listener to most inputs.
      .on(
        'input',
        'input:not([data-autosave-trigger="submit"]):not([type="file"]), select:not([data-autosave-trigger="submit"]), textarea:not([data-autosave-trigger="submit"])',
        inputHandler,
      )
      // Add a change listener to file inputs.
      .on(
        'change',
        'input[type="file"], select:not([data-autosave-trigger="submit"])',
        inputHandler,
      )
      .on('keydown keyup paste blur', '.ck-editor__editable', inputHandler)
      .on(
        'focus',
        'input:not([data-autosave-trigger="submit"]), select:not([data-autosave-trigger="submit"]), textarea:not([data-autosave-trigger="submit"])',
        // eslint-disable-next-line func-names
        function () {
          store.focusedElement = $(this);
        },
      );
  }

  // Remove the active class and perform other actions when ajax is complete.
  // A failed request is handled on ajaxError, because Drupal.Ajax throws from
  // its complete callback and ajaxComplete is never triggered.
  // eslint-disable-next-line no-jquery/no-ajax-events
  $(document).on('ajaxComplete ajaxError', ajaxCompleteHandler);

  // Stop autosaving once a submit has passed every other handler.
  document.addEventListener('submit', (event) => {
    if (
      event.target.matches('form.webform-submission-form') &&
      !event.defaultPrevented
    ) {
      cancelAutosave();
      store.submitting = true;
    }
  });

  // Resume autosaving if the page is restored from the back/forward cache.
  window.addEventListener('pageshow', (event) => {
    if (event.persisted) {
      store.submitting = false;
    }
  });

  /**
   * Setup our default behaviors for the webformautosave module.
   *
   * @type {Drupal~behavior}
   *
   * @prop {Drupal~behaviorAttach} attach
   *   Specific description of this attach function goes here.
   */
  Drupal.behaviors.webformautosave = {
    attach(context, settings) {
      $(document, context).find('form.webform-submission-form');
      // This runs every time we attach (on backend ajax callback).
      store.forms = settings.webformautosave.forms;
      const webformForm = $('form.webform-submission-form');
      // Let's bind an input event to our inputs once.
      if ($(webformForm).length) {
        // eslint-disable-next-line func-names
        $(once('webformAutosaveBindHandler', webformForm)).each(
          function bindHandlers(index, form) {
            bindAutosaveHandlers(form, context);
          },
        );
      }
      // Ensure the wrapper for our draft submit is hidden.
      // eslint-disable-next-line func-names
      $(once('webformAutosaveHideWrapper', webformForm)).each(
        function hideDraftSubmit() {
          // Ensure the wrapper is hidden.
          $(webformForm).find('.webformautosave-trigger--wrapper').hide();
        },
      );
    },
  };
})(jQuery, Drupal, drupalSettings);
