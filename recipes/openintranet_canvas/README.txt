Open Intranet: Canvas (proof of concept)
=======================================

Canvas (drupal/canvas) is a visual page builder. The openintranet_mercury
theme's single-directory components (banner, person-card, card, ...) are
Canvas compatible, so Canvas can place them on pages. The Open Intranet
installer applies this recipe as its last step, after the demo content (see
3 below); the theme works without Canvas.

Apply on an existing site (with openintranet_mercury installed):

  ddev drush recipe ../recipes/openintranet_canvas
  ddev drush cr

Known issues (Canvas 1.13), check them before using it on a real intranet:

1. Private files. Canvas replaces the field class of every file entity's
   `uri` (FileUriItemOverride) with one that allows only the public://
   scheme and a valid URI. Every upload into a private file field (documents,
   webform uploads, ideas, consultations, courses, inventory) and every file
   name with a space (file.settings replace_whitespace is off) then fails
   validation. Optional recipes with private:// default content
   (openintranet_courses, openintranet_inventory) can no longer be applied.
   Upstream: the @todo "should respect the uri_scheme" in
   canvas/src/Plugin/Field/FieldTypeOverride/FileUriItemOverride.php.

2. Page Manager. Canvas and page_manager both define the `page_variant`
   config entity type. With page_manager installed the Canvas editor fails
   with "class does not correspond to an entity type". New installations no
   longer get page_manager (Open Intranet ships no page_manager pages and no
   recipe installs it), but sites installed earlier still have it: uninstall
   page_manager_ui and page_manager first, if the site has no page_manager
   pages of its own.

3. Demo content. Demo file names contain spaces, so importing the demo
   content with Canvas enabled fails (see 1). The installer therefore
   applies this recipe after the demo content; never apply it before.

Remove again (Canvas also installs its canvas_stark theme):

  ddev drush pm:uninstall canvas
  ddev drush theme:uninstall canvas_stark
