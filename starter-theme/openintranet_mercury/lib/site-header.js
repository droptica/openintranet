/**
 * @file
 * Site header: mobile navigation toggle, disclosure menus, sticky offset.
 *
 * Every toggle is a disclosure button (aria-expanded + aria-controls):
 * - [data-site-nav-toggle] opens the mobile navigation panel;
 * - [data-disclosure="menu"] opens a main menu panel (mega menu on desktop,
 *   nested list in the mobile panel);
 * - [data-disclosure="dropdown"] opens the account or language dropdown.
 * Escape closes the innermost open one and returns focus to its button.
 * Without JS the panels show on hover/focus (desktop) or stay open (mobile):
 * the hide rules are scoped to `html.js`.
 */
import { ComponentType, ComponentInstance } from "./component.js";

class SiteHeader extends ComponentInstance {
  init() {
    rememberLookPreview();
    showToday();
    this.toggle = this.el.querySelector("[data-site-nav-toggle]");
    // The sidebar look's fold button; its state is kept per browser.
    this.collapse = this.el.querySelector("[data-sidebar-collapse]");
    if (this.collapse) {
      this.setCollapsed(readCollapsed(), false);
      // Animate the fold only once the page stands (src/areas/header.css).
      window.requestAnimationFrame(() => window.requestAnimationFrame(() => document.documentElement.setAttribute("data-sidebar-animate", "")));
      this.onCollapse = () => this.setCollapsed(this.collapse.getAttribute("aria-pressed") !== "true", true);
      this.collapse.addEventListener("click", this.onCollapse);
    }
    this.panel = this.el.querySelector("[data-site-nav]");
    // Desktop navigation = the "Menu" toggle is hidden. The CSS decides by
    // the header width (container query), so the Navigation sidebar counts.
    this.wasDesktop = this.isDesktop();
    this.disclosures = Array.from(this.el.querySelectorAll("[data-disclosure]")).filter((button) =>
      document.getElementById(button.getAttribute("aria-controls")),
    );

    this.onToggle = () => this.setOpen(this.toggle.getAttribute("aria-expanded") !== "true");
    this.onDisclosureClick = (event) => {
      const button = event.currentTarget;
      // A folded accordion shows icons only: opening a section unfolds it.
      // (Sections that open as cards next to the sidebar open in place.)
      if (button.dataset.disclosure === "menu" && this.isCollapsed() && this.isAccordion()) {
        this.setCollapsed(false, true);
        this.setDisclosure(button, true);
        return;
      }
      this.setDisclosure(button, button.getAttribute("aria-expanded") !== "true");
    };
    this.onKeydown = (event) => this.handleEscape(event);
    this.onDocumentClick = (event) => {
      this.openDisclosures().forEach((button) => {
        if (this.closesOnLeave(button) && !this.scopeOf(button).contains(event.target)) {
          this.setDisclosure(button, false);
        }
      });
    };
    this.onFocusOut = (event) => {
      // relatedTarget is null when focus leaves the document (e.g. a click on
      // a non-focusable area); the document click handler covers that case.
      if (!event.relatedTarget) {
        return;
      }
      this.openDisclosures().forEach((button) => {
        if (this.closesOnLeave(button) && !this.scopeOf(button).contains(event.relatedTarget)) {
          this.setDisclosure(button, false);
        }
      });
    };
    this.onBreakpoint = (desktop) => {
      this.closeDisclosures();
      if (desktop && this.toggle && this.panel) {
        this.setOpen(false);
      }
      this.openActiveTrail();
    };

    if (this.toggle && this.panel) {
      this.toggle.addEventListener("click", this.onToggle);
    }
    this.disclosures.forEach((button) => button.addEventListener("click", this.onDisclosureClick));
    this.el.addEventListener("keydown", this.onKeydown);
    this.el.addEventListener("focusout", this.onFocusOut);
    document.addEventListener("click", this.onDocumentClick);
    // Exposes the header height for scroll-padding-top (sticky on desktop).
    // It also notices the navigation mode switch (header width).
    this.resizeObserver = new ResizeObserver(() => {
      document.documentElement.style.setProperty("--site-header-height", `${this.el.offsetHeight}px`);
      const desktop = this.isDesktop();
      if (desktop !== this.wasDesktop) {
        this.wasDesktop = desktop;
        this.onBreakpoint(desktop);
      }
    });
    this.resizeObserver.observe(this.el);
    this.openActiveTrail();
  }

  /**
   * The sidebar look shows the main menu as an accordion on desktop too: its
   * panels stay open until toggled. src/areas/header.css says so with
   * --site-nav-accordion: 1 on the header.
   */
  isAccordion() {
    return window.getComputedStyle(this.el).getPropertyValue("--site-nav-accordion").trim() === "1";
  }

  /**
   * Folded = the sidebar look shows icons only (src/areas/header.css reads
   * data-sidebar-collapsed on <html> and says the sidebar can fold with
   * --site-nav-fold: 1).
   */
  isCollapsed() {
    return (
      window.getComputedStyle(this.el).getPropertyValue("--site-nav-fold").trim() === "1" &&
      document.documentElement.hasAttribute("data-sidebar-collapsed")
    );
  }

  setCollapsed(collapsed, remember) {
    this.collapse.setAttribute("aria-pressed", collapsed ? "true" : "false");
    document.documentElement.toggleAttribute("data-sidebar-collapsed", collapsed);
    if (remember) {
      try {
        window.localStorage.setItem(COLLAPSED_KEY, collapsed ? "1" : "0");
      } catch {
        // Storage may be unavailable (privacy mode): the fold still works.
      }
    }
  }

  /**
   * In an accordion the section of the current page starts open.
   */
  openActiveTrail() {
    if (!this.isAccordion()) {
      return;
    }
    this.disclosures
      .filter((button) => button.dataset.disclosure === "menu")
      .filter((button) => this.scopeOf(button).querySelector('[aria-current="true"], [aria-current="page"]'))
      .forEach((button) => this.setDisclosure(button, true));
  }

  isDesktop() {
    return !this.toggle || window.getComputedStyle(this.toggle).display === "none";
  }

  isOpen() {
    return this.toggle.getAttribute("aria-expanded") === "true";
  }

  setOpen(open) {
    this.toggle.setAttribute("aria-expanded", open ? "true" : "false");
    this.panel.toggleAttribute("data-open", open);
    if (!open) {
      this.closeDisclosures();
    }
  }

  /**
   * The element a disclosure stays open in: its menu item or dropdown wrapper.
   */
  scopeOf(button) {
    return button.closest("[data-disclosure-scope], .main-menu__item") || button.parentElement;
  }

  /**
   * Dropdowns close when focus or a click leaves them; main menu panels only
   * on desktop (in the mobile panel they are an accordion).
   */
  closesOnLeave(button) {
    return button.dataset.disclosure !== "menu" || (this.isDesktop() && !this.isAccordion());
  }

  openDisclosures() {
    return this.disclosures.filter((button) => button.getAttribute("aria-expanded") === "true");
  }

  setDisclosure(button, open) {
    if (open) {
      // One panel at a time; an accordion keeps its open sections.
      const keepMenus = this.isAccordion();
      this.openDisclosures()
        .filter((other) => other !== button && !(keepMenus && other.dataset.disclosure === "menu"))
        .forEach((other) => this.setDisclosure(other, false));
    }
    button.setAttribute("aria-expanded", open ? "true" : "false");
    document.getElementById(button.getAttribute("aria-controls"))?.toggleAttribute("data-open", open);
  }

  closeDisclosures() {
    this.openDisclosures().forEach((button) => this.setDisclosure(button, false));
  }

  handleEscape(event) {
    if (event.key !== "Escape") {
      return;
    }
    // The notification bell's own script closes it; return focus to its toggle.
    const bell = event.target.closest?.(".notification-bell.is-open");
    if (bell) {
      bell.querySelector(".notification-bell__toggle")?.focus();
      return;
    }
    const open = this.openDisclosures();
    if (open.length) {
      const button = open.find((item) => this.scopeOf(item).contains(event.target)) || open[0];
      this.setDisclosure(button, false);
      button.focus();
      event.stopPropagation();
      return;
    }
    if (this.toggle && this.panel && this.isOpen()) {
      this.setOpen(false);
      this.toggle.focus();
      // Handled: the Navigation sidebar must not collapse on the same key.
      event.stopPropagation();
    }
  }

  remove() {
    this.toggle?.removeEventListener("click", this.onToggle);
    this.collapse?.removeEventListener("click", this.onCollapse);
    this.disclosures.forEach((button) => button.removeEventListener("click", this.onDisclosureClick));
    this.el.removeEventListener("keydown", this.onKeydown);
    this.el.removeEventListener("focusout", this.onFocusOut);
    document.removeEventListener("click", this.onDocumentClick);
    this.resizeObserver.disconnect();
  }
}

const COLLAPSED_KEY = "openintranetMercury.sidebarCollapsed";

function readCollapsed() {
  try {
    return window.localStorage.getItem(COLLAPSED_KEY) === "1";
  } catch {
    return false;
  }
}

/**
 * The date beside the front page welcome line, in the page's language. Set
 * here rather than on the server, so a cached page still shows today.
 */
function showToday() {
  const targets = document.querySelectorAll("[data-today]");
  if (!targets.length) {
    return;
  }
  const options = { weekday: "long", day: "numeric", month: "long" };
  let format;
  try {
    format = new Intl.DateTimeFormat(document.documentElement.lang || undefined, options);
  } catch {
    format = new Intl.DateTimeFormat(undefined, options);
  }
  const today = format.format(new Date());
  targets.forEach((target) => {
    target.textContent = today;
  });
}

/**
 * ?look=<style> previews a look (ThemeHooks::layoutStyle()). For signed-in
 * users the server also reads this cookie, so the preview stays while they
 * browse; ?look=reset forgets it. The server ignores unknown values.
 */
function rememberLookPreview() {
  const look = new URLSearchParams(window.location.search).get("look");
  if (!look || !/^[a-z]+$/.test(look)) {
    return;
  }
  document.cookie = look === "reset" ? "oi_look=; path=/; max-age=0; SameSite=Lax" : `oi_look=${look}; path=/; max-age=2592000; SameSite=Lax`;
}

new ComponentType(SiteHeader, "openintranetMercurySiteHeader", "[data-site-header]");
