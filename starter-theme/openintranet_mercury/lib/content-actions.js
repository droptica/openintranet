/**
 * @file
 * Keeps keyboard focus on flag toggles and reaction buttons after AJAX.
 *
 * Flag replaces the whole .js-flag-* wrapper and votingapi_reaction replaces
 * its form (with new ids), so the focused control disappears and focus falls
 * back to <body>. The re-rendered control gets focus back; its new accessible
 * name ("Remove from Bookmarks", new reaction count) is then announced.
 */
((Drupal, once) => {
  let pending = null;

  // A response that never re-renders the control must not let a later,
  // unrelated AJAX attach take the focus: the request expires.
  const PENDING_MS = 10000;

  const remember = (key, selector) => {
    pending = { key, selector, at: Date.now() };
  };

  Drupal.behaviors.oiContentActionsFocus = {
    attach(context) {
      once("oi-flag-focus", "[data-oi-flag] a", context).forEach((link) => {
        const key = link.closest("[data-oi-flag]").dataset.oiFlag;
        link.addEventListener("click", () => remember(key, `[data-oi-flag="${CSS.escape(key)}"] a`));
      });

      // The reaction form's first class names the entity and field, and
      // survives the AJAX rebuild.
      once("oi-reaction-focus", '.votingapi-reaction-form input[type="radio"]', context).forEach((radio) => {
        const form = radio.form;
        const formClass = form ? form.classList[0] : "";
        if (!formClass) {
          return;
        }
        radio.addEventListener("click", () =>
          remember(formClass, `form.${CSS.escape(formClass)} input[type="radio"][value="${CSS.escape(radio.value)}"]`),
        );
        // A mouse click on the checked reaction removes it; Space on a
        // checked radio fires no click, and Enter would submit the form.
        radio.addEventListener("keydown", (event) => {
          if (event.key === "Enter" || (event.key === " " && radio.checked)) {
            event.preventDefault();
            radio.click();
          }
        });
      });

      if (!pending || !(context instanceof Element)) {
        return;
      }
      if (Date.now() - pending.at > PENDING_MS) {
        pending = null;
        return;
      }
      const target = context.matches(pending.selector) ? context : context.querySelector(pending.selector);
      if (target) {
        pending = null;
        if (!document.activeElement || document.activeElement === document.body) {
          target.focus();
        }
      }
    },
  };
})(Drupal, once);
