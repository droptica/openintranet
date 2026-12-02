import { animate, inView } from "motion";

const animatableElements = document.querySelectorAll("[data-animation]");

// The group starts hidden only under motion-safe (components/group); WAAPI
// animations ignore the CSS reduced-motion reset, so they are skipped here.
const reduceMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;

// Define animation transforms for each type
const animationTransforms = {
  fade_up: ["translateY(100px)", "translateY(0px)"],
  fade_down: ["translateY(-100px)", "translateY(0px)"],
  fade_left: ["translateX(100px)", "translateX(0px)"],
  fade_right: ["translateX(-100px)", "translateX(0px)"],
};

if (!reduceMotion) {
  inView(
    animatableElements,
    (element) => {
      const animationType = element.dataset.animation || "fade_up";
      const transform = animationTransforms[animationType] || animationTransforms.fade_up;

      // Get delay and duration from data attributes (in milliseconds), convert to seconds
      const delay = (parseFloat(element.dataset.delay) || 0) / 1000;
      const duration = (parseFloat(element.dataset.duration) || 300) / 1000;

      animate(
        element,
        {
          opacity: 1,
          transform: transform,
        },
        {
          delay: delay,
          duration: duration,
          ease: "easeOut",
        },
      );
    },
    // "some": a group taller than the viewport is never fully in view.
    { amount: "some" },
  );
}
