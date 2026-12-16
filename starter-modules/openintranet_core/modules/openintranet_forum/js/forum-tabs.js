(function (Drupal, once) {
  'use strict';

  Drupal.behaviors.openintranetForumTabs = {
    attach(context) {
      once('forum-tabs', '.forum-page__posts-shell > nav.tabs', context).forEach(function (nav) {
        const active = nav.querySelector('.nav-link.active');
        if (!active) {
          return;
        }
        const navRect = nav.getBoundingClientRect();
        const tabRect = active.getBoundingClientRect();
        if (tabRect.left < navRect.left || tabRect.right > navRect.right) {
          nav.scrollLeft += tabRect.left - navRect.left - (navRect.width - tabRect.width) / 2;
        }
      });
    },
  };

})(Drupal, once);
