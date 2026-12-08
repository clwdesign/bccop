/**
 * @file
 * Re-initialises Flowbite components after Drupal AJAX updates.
 *
 * Flowbite initialises itself on window load. Content added later by Drupal
 * AJAX (e.g. webform pages, autosave) needs its components initialised again.
 * Re-running is safe: Flowbite replaces existing instances with the same ID.
 */
((Drupal) => {
  Drupal.behaviors.bccopFlowbite = {
    attach(context) {
      if (context === document || typeof window.initFlowbite !== 'function') {
        return;
      }
      window.initFlowbite();
    },
  };
})(Drupal);
