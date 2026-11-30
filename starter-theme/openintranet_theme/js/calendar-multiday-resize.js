(function (Drupal, once) {

  const hashAttribute = 'data-calendar-view-hash';
  const barsQuery = window.matchMedia('(min-width: 48rem)');

  function realign() {
    const all = document.querySelectorAll('[' + hashAttribute + ']');
    if (!all.length) {
      return;
    }

    all.forEach(function (el) {
      el.style.height = '';
      el.style.marginTop = '';
    });

    if (!barsQuery.matches) {
      return;
    }

    const groups = {};
    all.forEach(function (el) {
      const hash = el.getAttribute(hashAttribute);
      (groups[hash] = groups[hash] || []).push(el);
    });

    Object.values(groups).forEach(function (list) {
      if (list.length < 2) {
        return;
      }
      const first = list[0];
      list.forEach(function (el) {
        if (el !== first && el.offsetTop < first.offsetTop) {
          el.style.marginTop = (first.offsetTop - el.offsetTop) + 'px';
        }
      });
    });
  }

  Drupal.behaviors.openintranetCalendarMultidayResize = {
    attach(context) {
      once('oi-calendar-multiday-resize', 'body', context).forEach(function () {
        let timer;
        const queue = function () {
          clearTimeout(timer);
          timer = setTimeout(realign, 150);
        };
        window.addEventListener('resize', queue);
        if (document.fonts && document.fonts.ready) {
          document.fonts.ready.then(queue);
        }
      });
    },
  };

})(Drupal, once);
