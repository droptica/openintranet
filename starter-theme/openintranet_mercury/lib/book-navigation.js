/**
 * @file
 * Knowledge Base outline: section disclosure buttons and the page filter.
 *
 * Markup: templates/navigation/book-tree.html.twig and
 * book-all-books-block.html.twig. Without JavaScript the outline is fully
 * expanded and the filter stays hidden.
 */

((Drupal, once) => {
  /**
   * Opens or closes one section.
   *
   * @param {HTMLButtonElement} toggle
   *   The disclosure button.
   * @param {boolean} open
   *   Whether the section should be open.
   */
  const setOpen = (toggle, open) => {
    const list = document.getElementById(toggle.getAttribute("aria-controls"));
    toggle.setAttribute("aria-expanded", open ? "true" : "false");
    if (list) {
      list.dataset.open = open ? "true" : "false";
    }
  };

  /**
   * Returns the disclosure button that belongs to an item, if any.
   *
   * @param {HTMLElement} item
   *   The list item.
   *
   * @return {HTMLButtonElement|null}
   *   The button.
   */
  const itemToggle = (item) =>
    item.querySelector(":scope > .book-nav__row > [data-book-toggle]");

  /**
   * Wires up the filter field of one outline.
   *
   * @param {HTMLElement} nav
   *   The navigation block.
   */
  const initFilter = (nav) => {
    const wrapper = nav.querySelector("[data-book-search]");
    const input = nav.querySelector("[data-book-search-input]");
    const status = nav.querySelector("[data-book-search-status]");
    const empty = nav.querySelector("[data-book-search-empty]");
    // A template override without the filter markup: no filter.
    if (!wrapper || !input || !status || !empty) {
      return;
    }
    const items = Array.from(nav.querySelectorAll("[data-book-item]"));
    const toggles = Array.from(nav.querySelectorAll("[data-book-toggle]"));
    // Remember the server-rendered state (active trail open) to restore it.
    const initial = new Map(
      toggles.map((toggle) => [
        toggle,
        toggle.getAttribute("aria-expanded") === "true",
      ]),
    );

    const reset = () => {
      items.forEach((item) => {
        item.hidden = false;
      });
      initial.forEach((open, toggle) => setOpen(toggle, open));
      empty.hidden = true;
      status.textContent = "";
    };

    const filter = () => {
      const query = input.value.trim().toLocaleLowerCase();
      if (query === "") {
        reset();
        return;
      }
      let matches = 0;
      // Children come after their parent in document order: walk backwards
      // so a parent knows whether any descendant is visible.
      items
        .slice()
        .reverse()
        .forEach((item) => {
          const link = item.querySelector(":scope > .book-nav__row > [data-book-link]");
          const isMatch = link
            ? link.textContent.toLocaleLowerCase().includes(query)
            : false;
          const childVisible = Array.from(
            item.querySelectorAll(":scope > ul > [data-book-item]"),
          ).some((child) => !child.hidden);
          item.hidden = !isMatch && !childVisible;
          const toggle = itemToggle(item);
          if (toggle) {
            setOpen(toggle, childVisible);
          }
          if (isMatch) {
            matches += 1;
          }
        });
      empty.hidden = matches > 0;
      status.textContent =
        matches > 0
          ? Drupal.formatPlural(matches, "1 page found", "@count pages found")
          : Drupal.t("No pages match your filter.");
    };

    let timer;
    input.addEventListener("input", () => {
      clearTimeout(timer);
      timer = setTimeout(filter, 150);
    });
    input.addEventListener("keydown", (event) => {
      if (event.key === "Escape" && input.value !== "") {
        event.preventDefault();
        input.value = "";
        reset();
      }
    });
    wrapper.hidden = false;
  };

  /**
   * Knowledge Base outline behaviors.
   *
   * @type {Drupal~behavior}
   *
   * @prop {Drupal~behaviorAttach} attach
   *   Attaches the disclosure buttons and the filter.
   */
  Drupal.behaviors.openintranetBookNavigation = {
    attach(context) {
      once("book-navigation", "[data-book-nav]", context).forEach((nav) => {
        nav.addEventListener("click", (event) => {
          const toggle = event.target.closest("[data-book-toggle]");
          if (toggle && nav.contains(toggle)) {
            setOpen(toggle, toggle.getAttribute("aria-expanded") !== "true");
          }
        });
        initFilter(nav);
      });
    },
  };
})(Drupal, once);
