/**
 * @file
 * Applies the Frontend Editing toggle state to the page.
 */
((Drupal, once) => {
  const hiddenClass = 'frontend-editing--hidden';
  const toggleLinkId = 'frontend-editing-toggle-link';

  Drupal.behaviors.openintranetFrontendEditingToggle = {
    attach(context) {
      once('oi-frontend-editing-toggle', `#${toggleLinkId}`, context).forEach((link) => {
        document.body.classList.toggle(hiddenClass, !link.classList.contains('frontend-editing--enabled'));
      });
    },
  };

  window.addEventListener('load', () => {
    if (!document.getElementById(toggleLinkId)) {
      document.body.classList.remove(hiddenClass);
    }
  });
})(Drupal, once);
