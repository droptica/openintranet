/**
 * @file
 * Theme settings form: keeps the colour picker and the hex field in sync.
 */
((Drupal, once) => {
  Drupal.behaviors.openintranetMercuryColorSchemeForm = {
    attach(context) {
      once('oi-color-picker', '[data-oi-color-picker]', context).forEach(
        (picker) => {
          const form = picker.closest('form');
          const hex = form && form.querySelector('[data-oi-color-hex]');
          if (!hex) {
            return;
          }
          picker.addEventListener('input', () => {
            hex.value = picker.value;
          });
          hex.addEventListener('input', () => {
            const value = hex.value.trim().toLowerCase();
            const match = value.match(/^#?([0-9a-f]{6})$/);
            if (match) {
              picker.value = `#${match[1]}`;
            }
          });
        },
      );
    },
  };
})(Drupal, once);
