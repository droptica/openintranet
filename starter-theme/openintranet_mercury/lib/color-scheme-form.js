/**
 * @file
 * Theme settings form: keeps the colour picker and the hex field in sync and
 * asks the server for a live preview of the colour being picked.
 *
 * The preview is computed by ColorTokens on the server (Ajax on the hidden
 * "Preview colours" button, event "oi-color-preview"), so there is no copy of
 * the algorithm here.
 */
((Drupal, once) => {
  const DELAY = 350;

  /**
   * Returns the Drupal.ajax instance bound to an element, if any.
   */
  const ajaxFor = (element) => (Drupal.ajax.instances || []).find((instance) => instance && instance.element === element);

  Drupal.behaviors.openintranetMercuryColorSchemeForm = {
    attach(context) {
      once("oi-color-preview", "[data-oi-color-preview-update]", context).forEach((button) => {
        const form = button.closest("form");
        if (!form) {
          return;
        }
        const picker = form.querySelector("[data-oi-color-picker]");
        const hex = form.querySelector("[data-oi-color-hex]");
        let timer = 0;

        // One request at a time: Drupal ignores the event while a request
        // is running, so retry until the previous one is done.
        const request = (delay = DELAY) => {
          window.clearTimeout(timer);
          timer = window.setTimeout(() => {
            const ajax = ajaxFor(button);
            if (ajax && ajax.ajaxing) {
              request(100);
              return;
            }
            button.dispatchEvent(new Event("oi-color-preview"));
          }, delay);
        };

        form.querySelectorAll('input[name="color_scheme"]').forEach((radio) => {
          radio.addEventListener("change", () => request(0));
        });

        if (picker && hex) {
          picker.addEventListener("input", () => {
            hex.value = picker.value;
            request();
          });
          picker.addEventListener("change", () => request(0));
          hex.addEventListener("input", () => {
            const value = hex.value.trim().toLowerCase();
            const match = value.match(/^#?([0-9a-f]{6})$/);
            if (match) {
              picker.value = `#${match[1]}`;
            }
            request();
          });
          // Enter previews the typed colour instead of saving the form.
          hex.addEventListener("keydown", (event) => {
            if (event.key === "Enter") {
              event.preventDefault();
              request(0);
            }
          });
        }
      });
    },
  };
})(Drupal, once);
