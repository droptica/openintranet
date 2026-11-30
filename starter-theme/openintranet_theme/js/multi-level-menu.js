/**
 * @file
 * Behaviors for the multi-level menu.
 */
(function ($, Drupal, once) {
  'use strict';

  const isMobile = () => window.innerWidth < 992;

  Drupal.behaviors.multiLevelMenu = {
    attach: function (context, settings) {
      // Handle column heights for desktop menu
      once('multiLevelMenuFix', '.mega-menu-wrapper.d-none.d-lg-block', context).forEach(function (wrapper) {
        const columns = wrapper.querySelectorAll('.mega-menu-column');

        function updateColumnHeights() {
          columns.forEach(column => column.style.height = 'auto');

          let maxHeight = 0;
          columns.forEach(column => {
            maxHeight = Math.max(maxHeight, column.scrollHeight);
          });

          columns.forEach(column => {
            column.style.minHeight = `${maxHeight}px`;
          });
        }

        updateColumnHeights();

        let resizeTimer;
        window.addEventListener('resize', function() {
          clearTimeout(resizeTimer);
          resizeTimer = setTimeout(updateColumnHeights, 100);
        });
      });

      once('multiLevelMenu', '.navbar-nav', context).forEach(function (nav) {
        const subLevelItems = (scope) => scope.querySelectorAll('.dropdown-item.menu-item--expanded');

        function setSubLevel(item, open) {
          const subLevel = item.querySelector(':scope > .level-3');
          if (!subLevel) {
            return;
          }
          item.classList.toggle('show-level3', open);
          subLevel.style.display = open ? 'block' : 'none';
          const toggleBtn = item.querySelector(':scope > .menu-item-wrapper > .dropdown-toggle-btn');
          if (toggleBtn) {
            toggleBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
          }
          if (!open) {
            subLevelItems(item).forEach(child => setSubLevel(child, false));
          }
        }

        function resetToActiveTrail(scope) {
          subLevelItems(scope).forEach(item => {
            setSubLevel(item, item.classList.contains('active'));
          });
        }

        function toggleMobileSubmenu(navItem, show) {
          const submenu = navItem.querySelector('.dropdown-menu, .mega-menu-wrapper');
          if (!submenu) {
            return;
          }
          submenu.classList.toggle('show', show);
          submenu.style.display = show ? 'block' : 'none';
          navItem.classList.toggle('show', show);
          navItem.querySelector(':scope > a').setAttribute('aria-expanded', show ? 'true' : 'false');
          if (show) {
            resetToActiveTrail(navItem);
          }
          else {
            subLevelItems(navItem).forEach(item => setSubLevel(item, false));
          }
        }

        function closeAllDropdowns() {
          if (!isMobile()) {
            return;
          }
          nav.querySelectorAll(':scope > .nav-item').forEach(navItem => {
            toggleMobileSubmenu(navItem, false);
          });
        }

        function clearMobileState() {
          nav.querySelectorAll(':scope > .nav-item').forEach(navItem => {
            navItem.classList.remove('show');
            navItem.querySelector(':scope > a').removeAttribute('aria-expanded');
            const submenu = navItem.querySelector('.dropdown-menu, .mega-menu-wrapper');
            if (submenu) {
              submenu.classList.remove('show');
              submenu.style.display = '';
            }
          });
        }

        nav.querySelectorAll('.dropdown-item.menu-item--expanded > .menu-item-wrapper > .dropdown-toggle-btn').forEach(btn => {
          btn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();

            const item = this.closest('.menu-item--expanded');
            const open = !item.classList.contains('show-level3');

            if (open) {
              const panel = item.closest('.mega-menu-wrapper') || nav;
              subLevelItems(panel).forEach(other => {
                if (other !== item && !other.contains(item) && other.classList.contains('show-level3')) {
                  setSubLevel(other, false);
                }
              });
            }
            setSubLevel(item, open);
          });
        });

        nav.querySelectorAll(':scope > .nav-item').forEach(navItem => {
          navItem.addEventListener('mouseenter', function () {
            const focused = document.activeElement;
            if (!isMobile() && nav.contains(focused) && !navItem.contains(focused)) {
              focused.blur();
            }
          });
          navItem.addEventListener('mouseleave', function () {
            if (isMobile()) {
              return;
            }
            const focused = document.activeElement;
            if (navItem.contains(focused)) {
              if (focused.matches(':focus-visible')) {
                return;
              }
              focused.blur();
            }
            resetToActiveTrail(navItem);
          });
          navItem.addEventListener('focusout', function (e) {
            if (!isMobile() && !navItem.contains(e.relatedTarget) && !navItem.matches(':hover')) {
              resetToActiveTrail(navItem);
            }
          });
        });

        nav.querySelectorAll(':scope > .nav-item.menu-item--expanded > a').forEach(link => {
          link.addEventListener('click', function (e) {
            if (!isMobile()) {
              return;
            }
            e.preventDefault();
            e.stopPropagation();

            const navItem = this.parentElement;
            toggleMobileSubmenu(navItem, !navItem.classList.contains('show'));
          });
        });

        document.addEventListener('click', function (e) {
          if (nav.contains(e.target)) {
            return;
          }
          if (isMobile()) {
            closeAllDropdowns();
          }
          else {
            resetToActiveTrail(nav);
          }
        });

        window.matchMedia('(min-width: 992px)').addEventListener('change', function (e) {
          if (e.matches) {
            clearMobileState();
            resetToActiveTrail(nav);
          }
          else {
            closeAllDropdowns();
          }
        });

        resetToActiveTrail(nav);
        closeAllDropdowns();
      });
    }
  };
})(jQuery, Drupal, once);
