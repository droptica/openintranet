/**
 * @file
 * Events listing (upcoming, archived): countdowns and the month overview.
 *
 * - [data-event-countdown] holds an event's start (ISO 8601). It gets the
 *   distance in calendar days ("in 3 days", "tomorrow") in the page's
 *   language. Counted here rather than on the server, so a cached page still
 *   counts from today.
 * - [data-events-minical] is filled with a month grid. Days with a listed
 *   event ([data-event-date] on the cards) link to that day's heading
 *   (#events-day-YYYY-MM-DD); the buttons change the month. The look decides
 *   whether the overview shows (src/areas/header.css).
 */
import { ComponentType, ComponentInstance } from "./component.js";

const DAY = 86400000;

class EventsListing extends ComponentInstance {
  init() {
    this.lang = document.documentElement.lang || undefined;
    this.showCountdowns();
    this.calendar = this.el.querySelector("[data-events-minical]");
    if (!this.calendar) {
      return;
    }
    // Day keys (YYYY-MM-DD, as the server printed them) of the listed events.
    const keys = Array.from(this.el.querySelectorAll("[data-event-date]"), (card) => card.getAttribute("data-event-date").slice(0, 10));
    this.days = new Set(keys);
    // The next event's day stands out on the upcoming listing.
    this.next = this.el.getAttribute("data-events-listing") === "upcoming" ? keys[0] : undefined;
    const start = keys.length ? parseDay(keys[0]) : new Date();
    this.month = new Date(start.getFullYear(), start.getMonth(), 1);
    this.renderMonth();
  }

  showCountdowns() {
    const today = new Date();
    today.setHours(0, 0, 0, 0);
    const relative = intl(Intl.RelativeTimeFormat, this.lang, { numeric: "auto" });
    this.el.querySelectorAll("[data-event-countdown]").forEach((target) => {
      const start = parseDay(target.getAttribute("data-event-countdown").slice(0, 10));
      const days = Math.round((start - today) / DAY);
      if (days >= 0) {
        target.textContent = relative.format(days, "day");
      }
    });
  }

  renderMonth() {
    const year = this.month.getFullYear();
    const month = this.month.getMonth();
    const labels = this.calendar.dataset;

    const title = element("p", "events-minical__title", this.format({ month: "long", year: "numeric" }, this.month));
    title.setAttribute("aria-live", "polite");
    const nav = element("div", "events-minical__nav");
    nav.append(this.monthButton("previous", labels.labelPrevious, -1), this.monthButton("next", labels.labelNext, 1));
    const head = element("div", "events-minical__head");
    head.append(title, nav);

    const grid = element("div", "events-minical__grid");
    // Weeks start on Monday; 1 January 2024 was one.
    for (let i = 0; i < 7; i++) {
      const weekday = element("span", "events-minical__weekday", this.format({ weekday: "short" }, new Date(2024, 0, 1 + i)));
      weekday.setAttribute("aria-hidden", "true");
      grid.append(weekday);
    }
    // Whole weeks: the days before the 1st and after the last fill the rows.
    const lead = (new Date(year, month, 1).getDay() + 6) % 7;
    const cells = Math.ceil((lead + new Date(year, month + 1, 0).getDate()) / 7) * 7;
    const today = dayKey(new Date());
    for (let i = 0; i < cells; i++) {
      const date = new Date(year, month, 1 - lead + i);
      const key = dayKey(date);
      const hasEvents = this.days.has(key);
      const day = element(hasEvents ? "a" : "span", "events-minical__day", String(date.getDate()));
      if (hasEvents) {
        day.href = `#events-day-${key}`;
        day.setAttribute("aria-label", this.format({ weekday: "long", day: "numeric", month: "long", year: "numeric" }, date));
      } else {
        day.setAttribute("aria-hidden", "true");
      }
      day.classList.toggle("has-events", hasEvents);
      day.classList.toggle("is-outside", date.getMonth() !== month);
      day.classList.toggle("is-next", key === this.next);
      day.classList.toggle("is-today", key === today);
      grid.append(day);
    }

    this.calendar.replaceChildren(head, grid, element("p", "events-minical__legend", labels.labelLegend));
  }

  monthButton(direction, label, step) {
    const button = element("button", `events-minical__button events-minical__button--${direction}`);
    button.type = "button";
    button.setAttribute("aria-label", label);
    button.addEventListener("click", () => {
      this.month = new Date(this.month.getFullYear(), this.month.getMonth() + step, 1);
      this.renderMonth();
      // The grid was rebuilt: keep the focus on the same button.
      this.calendar.querySelector(`.events-minical__button--${direction}`).focus();
    });
    return button;
  }

  format(options, date) {
    return intl(Intl.DateTimeFormat, this.lang, options).format(date);
  }
}

/** An Intl formatter in the page's language, or the browser's if it is unknown. */
function intl(Formatter, lang, options) {
  try {
    return new Formatter(lang, options);
  } catch {
    return new Formatter(undefined, options);
  }
}

function element(tag, className, text) {
  const el = document.createElement(tag);
  el.className = className;
  if (text !== undefined) {
    el.textContent = text;
  }
  return el;
}

/** "2027-06-15" as a local date (an invalid key gives an invalid date). */
function parseDay(key) {
  const [year, month, day] = key.split("-").map(Number);
  return new Date(year, month - 1, day);
}

function dayKey(date) {
  const pad = (number) => String(number).padStart(2, "0");
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

new ComponentType(EventsListing, "openintranetMercuryEventsListing", "[data-events-listing]");
