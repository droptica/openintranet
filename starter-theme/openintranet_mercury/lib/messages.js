/**
 * @file
 * Customization of messages.
 */

((Drupal, once) => {
  /**
   * Adds a close button to the message.
   *
   * @param {HTMLElement} message
   *   The message element.
   */
  const closeMessage = (message) => {
    const closeBtn = message.querySelector("[data-message-close]");
    if (closeBtn) {
      closeBtn.addEventListener("click", () => {
        // The focused button disappears: move focus to the next message's
        // close button, else to <main>, so it does not fall back to <body>.
        const next = [...document.querySelectorAll("[data-message-item]")].find((item) => item !== message && !item.classList.contains("hidden"));
        const focusTarget = next?.querySelector("[data-message-close]") || document.getElementById("main-content");

        const hide = () => {
          message.classList.add("hidden");
          focusTarget?.focus({ preventScroll: true });
        };

        // Add animation classes for fade out and slide up.
        message.classList.add("opacity-0", "-translate-y-2");
        if (window.matchMedia("(prefers-reduced-motion: reduce)").matches) {
          hide();
          return;
        }

        // Wait for the message's own transition (children's bubble up too).
        const onEnd = (event) => {
          if (event.target !== message) {
            return;
          }
          message.removeEventListener("transitionend", onEnd);
          hide();
        };
        message.addEventListener("transitionend", onEnd);
      });
    }
  };

  /**
   * Get messages from context.
   *
   * @type {Drupal~behavior}
   *
   * @prop {Drupal~behaviorAttach} attach
   *   Attaches the close button behavior for messages.
   */
  Drupal.behaviors.byteThemeMessages = {
    attach(context) {
      once("byte-theme-messages", "[data-message-item]", context).forEach(closeMessage);
    },
  };
})(Drupal, once);
